<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Product data; availability is a separate, scoped observation. */
final readonly class CatalogItem implements \JsonSerializable
{
    /** @param array<string, string> $attributes */
    private function __construct(
        public string $code,
        public string $name,
        public ?string $barcode,
        public string $unit,
        public bool $active,
        public array $attributes,
    ) {}

    public static function fromMock(array $data, string $code): self
    {
        $name = $data['name'] ?? null;
        $barcode = $data['barcode'] ?? null;
        $unit = $data['unit'] ?? null;
        $active = $data['active'] ?? null;
        $attributes = $data['attributes'] ?? null;
        if (($data['code'] ?? null) !== $code
            || !is_string($name) || trim($name) === ''
            || !array_key_exists('barcode', $data)
            || ($barcode !== null && (!is_string($barcode) || trim($barcode) === ''))
            || !is_string($unit) || trim($unit) === ''
            || !is_bool($active) || !is_array($attributes)) {
            throw new ReadFailure('invalid_response');
        }
        foreach ($attributes as $key => $value) {
            if (!is_string($key) || trim($key) === '' || !is_string($value) || trim($value) === '') {
                throw new ReadFailure('invalid_response');
            }
        }
        ksort($attributes, SORT_STRING);

        return new self($code, $name, $barcode, $unit, $active, $attributes);
    }

    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code, 'name' => $this->name, 'barcode' => $this->barcode,
            'unit' => $this->unit, 'active' => $this->active, 'attributes' => (object) $this->attributes,
        ];
    }
}
