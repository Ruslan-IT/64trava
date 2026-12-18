<?php

namespace Tests\Feature;

use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Services\CryptoWalletSettingsService;
use App\Services\FlowPaySettingsService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CryptoInvoiceConcurrencyTest extends TestCase
{
    private string $btcAddress = 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4';

    /** @var list<string> */
    private array $orderNumbers = ['ORD-CONC-BTC-1', 'ORD-CONC-BTC-2'];

    private mixed $walletSnapshot = null;

    public function createApplication()
    {
        $app = parent::createApplication();

        $mysql = $app['config']->get('database.connections.mysql');
        $mysql['url'] = null;
        $mysql['host'] = 'MySQL-8.0';
        $mysql['port'] = '3306';
        $mysql['database'] = '64trava_testing';
        $mysql['username'] = 'root';
        $mysql['password'] = '';

        $app['config']->set('database.connections.mysql', $mysql);
        $app['config']->set('database.default', 'mysql');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_18_180000_add_manual_match_fields_to_crypto_incoming_transactions.php',
            '--force' => true,
        ]);

        $this->cleanup();

        $this->walletSnapshot = \App\Models\PaymentGatewaySetting::query()
            ->where('gateway', 'manual_crypto')
            ->first()?->toArray();

        app(CryptoWalletSettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->forgetCache();
        app(FlowPaySettingsService::class)->update([
            'is_enabled' => true,
            'base_url' => 'https://flowpay.network',
            'api_key' => 'test-key',
            'fx_mode' => FlowPaySettingsService::FX_MODE_MANUAL,
            'fx_manual_rate' => 100,
            'fx_markup_percent' => 0,
        ]);
        app(CryptoWalletSettingsService::class)->update([
            'btc_enabled' => true,
            'usdt_enabled' => true,
            'btc_address' => $this->btcAddress,
            'usdt_address' => 'TXYZopYRdj2D9XRtbG411XZZ3kM5VkAeBf',
            'btc_usd_rate' => 50000,
        ]);

        CheckoutPaymentMethod::query()->updateOrCreate(
            ['slug' => OrderPayment::METHOD_CRYPTO],
            [
                'name' => 'Криптовалюта BTC / USDT TRC20',
                'is_active' => true,
                'sort_order' => 3,
            ]
        );
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        $this->restoreWallets();
        parent::tearDown();
    }

    public function test_concurrent_invoice_creation_does_not_reuse_same_amount(): void
    {
        $php = PHP_BINARY;
        $script = sys_get_temp_dir().DIRECTORY_SEPARATOR.'crypto_invoice_conc_'.uniqid('', true).'.php';
        file_put_contents($script, $this->workerScript());

        $env = $this->testingEnv();
        $processes = [];
        $pipes = [];

        foreach ($this->orderNumbers as $index => $orderNumber) {
            $descriptor = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $command = escapeshellarg($php).' '.escapeshellarg($script).' '.escapeshellarg($orderNumber);
            $processes[$index] = proc_open($command, $descriptor, $pipes[$index], base_path(), $env);
            $this->assertIsResource($processes[$index]);
            fclose($pipes[$index][0]);
        }

        $amounts = [];
        foreach ($processes as $index => $process) {
            $stdout = stream_get_contents($pipes[$index][1]);
            $stderr = stream_get_contents($pipes[$index][2]);
            fclose($pipes[$index][1]);
            fclose($pipes[$index][2]);
            $code = proc_close($process);
            $this->assertSame(0, $code, trim($stdout."\n".$stderr));
            preg_match('/AMOUNT=([0-9.]+)/', (string) $stdout, $matches);
            $this->assertNotEmpty($matches[1] ?? null, trim($stdout."\n".$stderr));
            $amounts[] = $matches[1];
        }

        @unlink($script);

        $this->assertCount(2, array_unique($amounts));
        $this->assertContains('0.00200000', $amounts);
        $this->assertContains('0.00200001', $amounts);

        $stored = OrderPayment::query()
            ->whereIn('order_number', $this->orderNumbers)
            ->pluck('pay_amount')
            ->all();
        $this->assertCount(2, array_unique($stored));
    }

    /**
     * @return array<string, string>
     */
    private function testingEnv(): array
    {
        $env = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }

        return array_merge($env, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'MySQL-8.0',
            'DB_PORT' => '3306',
            'DB_DATABASE' => '64trava_testing',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => '',
            'DB_URL' => '',
        ]);
    }

    private function workerScript(): string
    {
        $base = str_replace('\\', '/', base_path());

        $script = <<<'PHP'
<?php
require '__BASE__/vendor/autoload.php';
$app = require '__BASE__/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::fake([
    'api.telegram.org/*' => Illuminate\Support\Facades\Http::response(['ok' => true], 200),
]);
$method = App\Models\CheckoutPaymentMethod::query()->where('slug', App\Models\OrderPayment::METHOD_CRYPTO)->firstOrFail();
$created = app(App\Services\ManualCryptoInvoiceService::class)->create($argv[1], 10000, 'btc', $method);
echo 'AMOUNT='.$created['payment']->pay_amount;
PHP;

        return str_replace('__BASE__', $base, $script);
    }

    private function cleanup(): void
    {
        OrderPayment::query()->whereIn('order_number', $this->orderNumbers)->delete();
    }

    private function restoreWallets(): void
    {
        if (! is_array($this->walletSnapshot)) {
            \App\Models\PaymentGatewaySetting::query()->where('gateway', 'manual_crypto')->delete();
            app(CryptoWalletSettingsService::class)->forgetCache();

            return;
        }

        $snapshot = $this->walletSnapshot;
        unset($snapshot['id']);
        \App\Models\PaymentGatewaySetting::query()->updateOrCreate(
            ['gateway' => 'manual_crypto'],
            $snapshot,
        );
        app(CryptoWalletSettingsService::class)->forgetCache();
    }
}
