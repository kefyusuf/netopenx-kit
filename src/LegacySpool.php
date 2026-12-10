<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

use Closure;
use DirectoryIterator;
use JsonException;
use RuntimeException;

/** Local, tenant-bound demo spool. Directory access is an OS trust boundary. */
final readonly class LegacySpool
{
    private const MAX_BYTES = 4096;
    private const MAX_BATCH = 50;

    private string $root;

    public function __construct(
        string $root,
        private string $binding,
        private Closure $dispatch,
    ) {
        $this->root = realpath($root) ?: throw new RuntimeException('invalid_spool');
        if (!is_dir($this->root) || is_link(rtrim($root, '/\\'))) {
            throw new RuntimeException('invalid_spool');
        }
        $device = stat($this->root)['dev'];
        foreach (['inbox','processing','results','rejected'] as $folder) {
            $path = $this->root.'/'.$folder;
            if (!is_dir($path) || is_link($path) || stat($path)['dev'] !== $device) {
                throw new RuntimeException('invalid_spool');
            }
        }
    }

    public function drain(): array
    {
        return $this->underLock(function (): array {
            $processed = 0;
            $duplicates = 0;
            foreach (new DirectoryIterator($this->root.'/inbox') as $file) {
                if ($processed + $duplicates === self::MAX_BATCH) { break; }
                if (!preg_match('/\A([A-Z0-9][A-Z0-9_-]{0,63})\.json\z/', $file->getFilename(), $match)) {
                    continue; // Partial files and unrelated names are never candidates.
                }
                if (!$file->isFile() && !$file->isLink()) { continue; }
                $reference = $match[1];
                $claimed = $this->path('processing', $reference);
                if (self::exists($claimed) || self::exists($this->path('results', $reference))) {
                    $this->move($file->getPathname(), $this->root.'/rejected/'.$reference.'.'.bin2hex(random_bytes(8)).'.json');
                    $duplicates++;
                    continue;
                }
                $this->move($file->getPathname(), $claimed);
                $read = $this->readJob($claimed, $reference);
                $result = $read === null ? ['status'=>'invalid_job','reason'=>'invalid_job_schema']
                    : ($this->dispatch)('order:submit', [$reference,$read['sku'],(string)$read['quantity'],$read['warehouse']]);
                $this->publish($this->path('results', $reference), $this->envelope($reference, $result));
                $processed++;
            }

            return ['status'=>'ok','processed'=>$processed,'duplicates'=>$duplicates];
        });
    }

    public function reconcile(string $reference): array
    {
        if (!self::key($reference)) {
            throw new RuntimeException('invalid_reference');
        }

        return $this->underLock(function () use ($reference): array {
            $claimed = $this->path('processing', $reference);
            if (!self::exists($claimed)) {
                return $this->envelope($reference, ['status'=>'no_local_record']);
            }
            $original = $this->readResult($this->path('results', $reference), $reference);
            $resolvedPath = $this->path('results', $reference.'.reconciled');
            $resolved = $this->readResult($resolvedPath, $reference);
            if ($resolved !== null) {
                return $resolved;
            }
            if ($original !== null && in_array($original['result']['status'],
                ['accepted','denied','review_required','conflict','invalid_job'], true)) {
                return $original;
            }
            // Never let recovery send a POST, including a crash after claim but before submit.
            if ($this->readJob($claimed, $reference) === null) {
                $result = ['status'=>'invalid_job','reason'=>'invalid_job_schema'];
            } else {
                $result = ($this->dispatch)('order:reconcile', [$reference]);
                if (!in_array($result['status'], ['accepted','denied','review_required','conflict'], true)) {
                    return $this->envelope($reference, ['status'=>'unknown','reason'=>'reconcile_required']);
                }
            }
            $view = $this->envelope($reference, $result);
            $this->publish($resolvedPath, $view);

            return $view;
        });
    }

    private function underLock(Closure $action): array
    {
        $lock = $this->root.'/.worker.lock';
        if (is_link($lock)) {
            throw new RuntimeException('invalid_spool');
        }
        $handle = @fopen($lock, 'c');
        if ($handle === false) {
            throw new RuntimeException('spool_io_error');
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                return ['status'=>'busy'];
            }
            $path = $this->root.'/.binding.json';
            if (!self::exists($path)) {
                $this->publish($path, ['binding'=>$this->binding]);
            }
            $data = $this->readJson($path);
            if (($data['binding'] ?? null) !== $this->binding) {
                throw new RuntimeException('spool_binding_mismatch');
            }

            return $action();
        } finally {
            fclose($handle);
        }
    }

    private function envelope(string $reference, array $result): array
    {
        return ['schema_version'=>1,'mode'=>'mock','reference'=>$reference,
            'result'=>array_intersect_key($result,array_flip(['status','reason','document']))];
    }

    private function readJob(string $path, string $reference): ?array
    {
        $data = $this->readJson($path);
        $keys = array_keys($data ?? []);
        sort($keys);
        if ($keys !== ['quantity','reference','schema_version','sku','warehouse']
            || $data['schema_version'] !== 1 || $data['reference'] !== $reference
            || !self::key($data['sku']) || !self::key($data['warehouse'])
            || !is_int($data['quantity']) || $data['quantity'] < 1 || $data['quantity'] > 1000) {
            return null;
        }

        return $data;
    }

    private function readResult(string $path, string $reference): ?array
    {
        if (!self::exists($path)) { return null; }
        $data = $this->readJson($path);
        if (($data['reference'] ?? null) !== $reference || ($data['schema_version'] ?? null) !== 1
            || ($data['mode'] ?? null) !== 'mock' || !is_string($data['result']['status'] ?? null)) {
            throw new RuntimeException('spool_result_invalid');
        }

        return $data;
    }

    private function readJson(string $path): ?array
    {
        clearstatcache(true, $path);
        $before = @lstat($path);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000 || $before['size'] > self::MAX_BYTES) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) { return null; }
        try {
            $opened = fstat($handle);
            if ($opened === false || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']) {
                return null;
            }
            $raw = stream_get_contents($handle, self::MAX_BYTES + 1);
            if (!is_string($raw) || strlen($raw) > self::MAX_BYTES) { return null; }
            $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);

            return is_array($data) ? $data : null;
        } catch (JsonException) {
            return null;
        } finally {
            fclose($handle);
        }
    }

    private function publish(string $path, array $view): void
    {
        $directory = dirname($path);
        $tmp = tempnam($directory, '.partial-');
        if ($tmp === false) { throw new RuntimeException('spool_io_error'); }
        try {
            $content = json_encode($view, JSON_THROW_ON_ERROR).PHP_EOL;
            if (dirname($tmp) !== $directory || file_put_contents($tmp, $content) !== strlen($content) || !@link($tmp, $path)) {
                throw new RuntimeException('spool_io_error');
            }
        } finally {
            @unlink($tmp);
        }
    }

    private function move(string $from, string $to): void
    {
        if (!@rename($from, $to)) { throw new RuntimeException('spool_io_error'); }
    }

    private function path(string $folder, string $reference): string
    {
        return $this->root.'/'.$folder.'/'.$reference.'.json';
    }

    private static function exists(string $path): bool
    {
        clearstatcache(true,$path);

        return @lstat($path) !== false;
    }

    private static function key(mixed $key): bool
    {
        return is_string($key) && (bool) preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $key);
    }
}
