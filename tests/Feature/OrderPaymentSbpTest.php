<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderExcelService;
use App\Services\TelegramService;
use App\Support\CheckoutCityScope;
use App\Support\OrderPaymentStatus;
use Database\Seeders\CheckoutSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class OrderPaymentSbpTest extends TestCase
{
    use DatabaseTransactions;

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

    public function test_sbp_checkout_creates_payment_and_redirects_to_payment_page(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->configureSbpRequisites();
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'card-sbp',
        ]));

        $payment = OrderPayment::query()->first();
        $this->assertNotNull($payment);
        $this->assertSame(OrderPaymentStatus::PENDING, $payment->status);
        $this->assertSame('card-sbp', $payment->payment_method);
        $this->assertSame('Иван Получатель', $payment->payment_details['recipient_name'] ?? null);
        $this->assertSame('+79991112233', $payment->payment_details['sbp_phone'] ?? null);
        $this->assertArrayNotHasKey('card_number', $payment->payment_details);

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringContainsString('/order/'.$payment->order_number.'/payment', $location);
        $this->assertStringContainsString('token=', $location);
    }

    public function test_payment_page_requires_valid_token(): void
    {
        $payment = $this->makePayment();

        $this->get(route('order.payment', [
            'orderNumber' => $payment->order_number,
        ]))->assertForbidden();

        $this->get(route('order.payment', [
            'orderNumber' => $payment->order_number,
            'token' => 'wrong-token',
        ]))->assertForbidden();
    }

    public function test_receipt_upload_moves_payment_to_review(): void
    {
        Storage::fake('local');
        $token = 'a'.str_repeat('b', 63);
        $payment = $this->makePayment($token);

        $response = $this->post(route('order.payment.upload', [
            'orderNumber' => $payment->order_number,
        ]), [
            'token' => $token,
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 200, 'application/pdf'),
        ]);

        $response->assertRedirect(route('order.payment', [
            'orderNumber' => $payment->order_number,
            'token' => $token,
        ]));

        $payment->refresh();
        $this->assertSame(OrderPaymentStatus::REVIEW, $payment->status);
        $this->assertNotNull($payment->receipt_path);
        $this->assertNotNull($payment->receipt_uploaded_at);
        Storage::disk('local')->assertExists($payment->receipt_path);
    }

    public function test_invalid_receipt_is_rejected(): void
    {
        Storage::fake('local');
        $token = 'c'.str_repeat('d', 63);
        $payment = $this->makePayment($token);

        $this->from(route('order.payment', [
            'orderNumber' => $payment->order_number,
            'token' => $token,
        ]))->post(route('order.payment.upload', [
            'orderNumber' => $payment->order_number,
        ]), [
            'token' => $token,
            'receipt' => UploadedFile::fake()->create('note.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors(['receipt']);

        $this->assertSame(OrderPaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_admin_can_confirm_and_reject_payment(): void
    {
        Storage::fake('local');
        $token = 'e'.str_repeat('f', 63);
        $payment = $this->makePayment($token);
        $payment->storeReceipt(UploadedFile::fake()->image('check.jpg'));

        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin-sbp-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
        ]);

        $payment->markPaid($admin);
        $this->assertSame(OrderPaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame($admin->id, $payment->fresh()->confirmed_by);

        $payment->forceFill([
            'status' => OrderPaymentStatus::REVIEW,
            'paid_at' => null,
            'confirmed_by' => null,
        ])->save();

        $payment->markRejected('Неверная сумма');
        $payment->refresh();
        $this->assertSame(OrderPaymentStatus::REJECTED, $payment->status);
        $this->assertSame('Неверная сумма', $payment->rejection_reason);

        $payment->storeReceipt(UploadedFile::fake()->image('check2.jpg'));
        $this->assertSame(OrderPaymentStatus::REVIEW, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->rejection_reason);
    }

    public function test_cash_checkout_still_goes_to_success_page(): void
    {
        $this->seed(CheckoutSettingsSeeder::class);
        $this->putVariantInCart();
        $this->mockCheckoutSideEffects();

        $response = $this->post(route('checkout.store'), $this->validMoscowCourierPayload([
            'payment_method' => 'cash',
        ]));

        $response->assertRedirect(route('order.success'));
        $this->assertSame(0, OrderPayment::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validMoscowCourierPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'city_scope' => CheckoutCityScope::MOSCOW,
            'delivery' => 'moscow-courier',
            'payment_method' => 'card-sbp',
            'fields' => [
                'telegram' => '@ivan',
                'metro' => 'Киевская',
                'delivery_date' => '2026-12-10',
                'comment' => 'После 18:00',
            ],
        ], $overrides);
    }

    private function configureSbpRequisites(): void
    {
        CheckoutPaymentMethod::query()->where('slug', 'card-sbp')->update([
            'recipient_name' => 'Иван Получатель',
            'sbp_phone' => '+79991112233',
            'card_number' => null,
            'bank_name' => 'Тинькофф',
            'details' => 'Укажите номер заказа в комментарии.',
        ]);
    }

    private function makePayment(?string $plainToken = null): OrderPayment
    {
        $plainToken ??= str_repeat('a', 64);

        return OrderPayment::query()->create([
            'order_number' => 'ORD-'.now()->format('Ymd-His').'-'.random_int(100, 999),
            'amount' => 1500,
            'payment_method' => OrderPayment::METHOD_CARD_SBP,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', $plainToken),
            'payment_details' => [
                'recipient_name' => 'Иван Получатель',
                'sbp_phone' => '+79991112233',
                'method_name' => 'Перевод на карту / СБП',
            ],
        ]);
    }

    private function putVariantInCart(): void
    {
        $brand = Brand::query()->create(['name' => 'SBP Farm '.uniqid()]);
        $product = Product::query()->create([
            'brand_id' => $brand->id,
            'name' => 'SBP Strain '.uniqid(),
            'price' => 1500,
            'seed_type' => 'F',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SBP-'.uniqid(),
            'package_size' => 5,
            'price' => 1500,
            'stock' => 10,
        ]);

        app(CartService::class)->add($variant, 1);
    }

    private function mockCheckoutSideEffects(): void
    {
        $excel = Mockery::mock(OrderExcelService::class);
        $excel->shouldReceive('save')->once()->andReturn('ORD-test.xlsx');
        $excel->shouldReceive('getFilePath')->andReturn(null);
        $this->app->instance(OrderExcelService::class, $excel);

        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendMessage')->andReturn(['status' => 200]);
        $telegram->shouldReceive('sendDocument')->andReturn(['status' => 200]);
        $this->app->instance(TelegramService::class, $telegram);
    }
}
