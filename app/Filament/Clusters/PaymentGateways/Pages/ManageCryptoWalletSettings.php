<?php

namespace App\Filament\Clusters\PaymentGateways\Pages;

use App\Filament\Clusters\PaymentGateways\PaymentGatewaysCluster;
use App\Services\CryptoWalletSettingsService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ManageCryptoWalletSettings extends Page
{
    protected static ?string $cluster = PaymentGatewaysCluster::class;

    protected static ?string $navigationLabel = 'Криптокошельки';

    protected static ?string $title = 'Криптокошельки';

    protected static ?string $slug = 'crypto-wallets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?int $navigationSort = 2;

    public ?array $data = [];

    public function mount(CryptoWalletSettingsService $settings): void
    {
        $this->fillFormFromSettings($settings);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Bitcoin')
                    ->description('Публичный адрес для приёма BTC. Приватные ключи не хранятся.')
                    ->schema([
                        Toggle::make('btc_enabled')
                            ->label('Принимать BTC')
                            ->helperText('Если выключено, счета в Bitcoin создаваться не будут.')
                            ->live(),

                        TextInput::make('btc_address')
                            ->label('BTC wallet address')
                            ->maxLength(90)
                            ->autocomplete(false)
                            ->required(fn (Get $get): bool => (bool) $get('btc_enabled'))
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    $address = trim((string) $value);
                                    if ($address === '') {
                                        return;
                                    }
                                    if (! app(CryptoWalletSettingsService::class)->isValidBtcAddress($address)) {
                                        $fail('Укажите корректный Bitcoin-адрес (bc1, 1 или 3).');
                                    }
                                },
                            ])
                            ->helperText('Поддерживаются адреса bc1…, 1… и 3…'),

                        TextInput::make('btc_usd_rate')
                            ->label('Ручной курс BTC/USD')
                            ->numeric()
                            ->minValue(0.0001)
                            ->step(0.0001)
                            ->required(fn (Get $get): bool => (bool) $get('btc_enabled'))
                            ->helperText('Автоматический курс BTC не подключается. Значение фиксируется в настройках вручную.'),
                    ]),

                Section::make('USDT TRC-20')
                    ->description('Публичный адрес TRON для приёма USDT. Приватные ключи не хранятся.')
                    ->schema([
                        Toggle::make('usdt_enabled')
                            ->label('Принимать USDT TRC-20')
                            ->helperText('Если выключено, счета в USDT TRC-20 создаваться не будут.')
                            ->live(),

                        TextInput::make('usdt_address')
                            ->label('USDT TRC-20 wallet address')
                            ->maxLength(64)
                            ->autocomplete(false)
                            ->required(fn (Get $get): bool => (bool) $get('usdt_enabled'))
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    $address = trim((string) $value);
                                    if ($address === '') {
                                        return;
                                    }
                                    if (! app(CryptoWalletSettingsService::class)->isValidUsdtTrc20Address($address)) {
                                        $fail('Укажите корректный адрес USDT в сети TRC-20 (TRON).');
                                    }
                                },
                            ])
                            ->helperText('Адрес сети TRON, обычно начинается с T и содержит 34 символа.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Сохранить')
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(CryptoWalletSettingsService $settings): void
    {
        $state = $this->form->getState();

        try {
            $settings->update([
                'btc_enabled' => (bool) ($state['btc_enabled'] ?? false),
                'usdt_enabled' => (bool) ($state['usdt_enabled'] ?? false),
                'btc_address' => $state['btc_address'] ?? '',
                'usdt_address' => $state['usdt_address'] ?? '',
                'btc_usd_rate' => $state['btc_usd_rate'] ?? null,
            ]);
        } catch (Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Не удалось сохранить настройки')
                ->body($e->getMessage())
                ->send();

            return;
        }

        $this->fillFormFromSettings($settings);

        Notification::make()
            ->success()
            ->title('Настройки криптокошельков сохранены')
            ->send();
    }

    private function fillFormFromSettings(CryptoWalletSettingsService $settings): void
    {
        $public = $settings->publicSettings();

        $this->form->fill([
            'btc_enabled' => $public['btc_enabled'],
            'usdt_enabled' => $public['usdt_enabled'],
            'btc_address' => $public['btc_address'],
            'usdt_address' => $public['usdt_address'],
            'btc_usd_rate' => $public['btc_usd_rate'],
        ]);
    }
}
