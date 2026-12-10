<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX\Laravel;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Kefyusuf\NetOpenX\GatewayCommands;
use Kefyusuf\NetOpenX\MockReadClient;
use Kefyusuf\NetOpenX\ReadCommands;

final class NetOpenXServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/netopenx.php', 'netopenx');

        $this->app->bind(MockReadClient::class, static fn ($app) => new MockReadClient(
            (string) $app['config']->get('netopenx.mock_url'),
            (string) $app['config']->get('netopenx.mock_token'),
        ));
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }
        $client = fn () => $this->app->make(MockReadClient::class);
        $demoSubject = (string) $this->app['config']->get('netopenx.demo_subject', '');
        $orderLedger = (string) $this->app['config']->get('netopenx.order_ledger', '');
        $emit = static function ($command, string $name, array $args) use ($client, $demoSubject, $orderLedger): int {
            [$exit, $result] = ReadCommands::run($client, $name, $args, $demoSubject, $orderLedger);
            $command->getOutput()->writeln(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);

            return $exit;
        };

        Artisan::command('netsis:gateway {operation} {sku?} {warehouse?}', function (): int {
            $args = [$this->argument('operation')];
            foreach (['sku', 'warehouse'] as $name) {
                if ($this->argument($name) !== null) {
                    $args[] = $this->argument($name);
                }
            }
            [$exit, $body] = GatewayCommands::run(
                $args, (string) getenv('NETOPENX_GATEWAY_URL'), (string) getenv('NETOPENX_GATEWAY_TOKEN'),
            );
            $this->getOutput()->writeln(json_encode($body, JSON_THROW_ON_ERROR),
                \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
            return $exit;
        })->purpose('Read from the loopback-only integration gateway');

        $demoSignature = 'netsis:demo {operation : health, catalog, stock, price, orders, insights, profile, credit-preview, submit, reconcile}'
            .' {values?* : Positional values for the operation}';
        Artisan::command($demoSignature, function (): int {
            $config = $this->getLaravel()['config'];
            [$exit, $body] = GatewayCommands::run(
                [$this->argument('operation'), ...$this->argument('values')],
                (string) $config->get('netopenx.gateway_url'),
                (string) $config->get('netopenx.gateway_token'),
                (string) $config->get('netopenx.order_lab_url'),
                (string) $config->get('netopenx.order_lab_token'),
            );
            $this->getOutput()->writeln(json_encode($body, JSON_THROW_ON_ERROR),
                \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
            return $exit;
        })->purpose('Read the loopback fixture gateway or use the separate synthetic order lab');

        Artisan::command('netsis:doctor', function () use ($emit): int {
            return $emit($this, 'doctor', []);
        })->purpose('Check the local mock connection and protected read');
        Artisan::command('netsis:item:show {code}', function () use ($emit): int {
            return $emit($this, 'item:show', [$this->argument('code')]);
        })->purpose('Read an item card from the local mock only');
        Artisan::command('netsis:catalog:show {code}', function () use ($emit): int {
            return $emit($this, 'catalog:show', [$this->argument('code')]);
        })->purpose('Read a product card with attributes from the local mock');
        Artisan::command('netsis:stock:show {code} {company} {branch} {warehouse}', function () use ($emit): int {
            return $emit($this, 'stock:show', [
                $this->argument('code'), $this->argument('company'), $this->argument('branch'), $this->argument('warehouse'),
            ]);
        })->purpose('Read fresh warehouse availability from the local mock');
        Artisan::command('netsis:dealer:show', function () use ($emit): int {
            return $emit($this, 'dealer:show', []);
        })->purpose('Read the dealer profile for the configured demo subject');
        Artisan::command('netsis:price:show {sku} {quantity}', function () use ($emit): int {
            return $emit($this, 'price:show', [$this->argument('sku'), $this->argument('quantity')]);
        })->purpose('Read a dealer-specific unit quote from the local mock');
        Artisan::command('netsis:order:preview {sku} {quantity} {warehouse}', function () use ($emit): int {
            return $emit($this, 'order:preview', [
                $this->argument('sku'), $this->argument('quantity'), $this->argument('warehouse'),
            ]);
        })->purpose('Preview a mock stock, quote and credit decision without placing an order');
        Artisan::command('netsis:order:submit {reference} {sku} {quantity} {warehouse} {scenario=normal}', function () use ($emit): int {
            return $emit($this, 'order:submit', [
                $this->argument('reference'), $this->argument('sku'), $this->argument('quantity'),
                $this->argument('warehouse'), $this->argument('scenario'),
            ]);
        })->purpose('Commit a fictional order in the explicitly enabled local SQLite fixture');
        Artisan::command('netsis:order:reconcile {reference}', function () use ($emit): int {
            return $emit($this, 'order:reconcile', [$this->argument('reference')]);
        })->purpose('Look up a local simulated order without resending it');
        Artisan::command('netsis:panel:orders {from} {to} {approval=all}', function () use ($emit): int {
            return $emit($this, 'panel:orders', [$this->argument('from'), $this->argument('to'), $this->argument('approval')]);
        })->purpose('List scoped historical demo orders with an optional approval filter');
        Artisan::command('netsis:panel:statement {currency} {from} {to}', function () use ($emit): int {
            return $emit($this, 'panel:statement', [$this->argument('currency'), $this->argument('from'), $this->argument('to')]);
        })->purpose('Read a scoped fictional statement in one currency');
        Artisan::command('netsis:panel:open-documents {currency} {asOf}', function () use ($emit): int {
            return $emit($this, 'panel:open-documents', [$this->argument('currency'), $this->argument('asOf')]);
        })->purpose('Read future-due fictional documents with their remaining amounts');
        Artisan::command('netsis:panel:top-products {from} {to} {limit=10}', function () use ($emit): int {
            return $emit($this, 'panel:top-products', [$this->argument('from'), $this->argument('to'), $this->argument('limit')]);
        })->purpose('Rank fictional products by net invoiced base-unit quantity');
        Artisan::command('netsis:panel:order {reference}', function () use ($emit): int {
            return $emit($this, 'panel:order', [$this->argument('reference')]);
        })->purpose('Read scoped historical demo order detail');
        Artisan::command('netsis:account:show {code}', function () use ($emit): int {
            return $emit($this, 'account:show', [$this->argument('code')]);
        })->purpose('Read a customer/vendor account from the local mock only');
    }
}
