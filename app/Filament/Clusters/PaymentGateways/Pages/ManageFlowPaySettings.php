<?php

namespace App\Filament\Clusters\PaymentGateways\Pages;

use App\Exceptions\ExchangeRateException;
use App\Filament\Clusters\PaymentGateways\PaymentGatewaysCluster;
use App\Services\ExchangeRateService;
use App\Services\FlowPaySettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ManageFlowPaySettings extends Page
{
    protected static ?string $cluster = PaymentGatewaysCluster::class;

    protected static ?string $navigationLabel = 'FlowPay';

    protected static ?string $title = 'FlowPay';

    protected static ?string $slug = 'flowpay';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 1;

    public ?array $data = [];

    public function mount(FlowPaySettingsService $settings): void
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
                Section::make('Подключение FlowPay')
                    ->description('Секреты хранятся в БД в зашифрованном виде и не отображаются повторно.')
                    ->schema([
                        Toggle::make('is_enabled')
                            ->label('Криптовалютная оплата включена')
                            ->helperText('Если выключено, способ оплаты FlowPay недоступен на checkout.'),

                        TextInput::make('base_url')
                            ->label('Base URL')
                            ->required()
                            ->url()
                            ->maxLength(255)
                            ->default('https://flowpay.network'),

                        TextInput::make('api_key')
                            ->label('API Key')
                            ->password()
                            ->revealable()
                            ->autocomplete(false)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (): string => ($this->data['has_api_key'] ?? false)
                                ? 'Ключ сохранён. Оставьте поле пустым, чтобы не менять его, или введите новый ключ для замены.'
                                : 'Вставьте API Key из кабинета FlowPay.'),

                        TextInput::make('webhook_secret')
                            ->label('Webhook Secret')
                            ->password()
                            ->revealable()
                            ->autocomplete(false)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (): string => ($this->data['has_webhook_secret'] ?? false)
                                ? 'Секрет сохранён. Оставьте поле пустым, чтобы не менять его, или введите новый секрет для замены.'
                                : 'Вставьте Webhook Secret из кабинета FlowPay.'),

                        Text::make('Webhook URL для регистрации в FlowPay: '.url('/webhooks/flowpay')),
                    ]),

                Section::make('Курс RUB → USD')
                    ->description('Используется при создании криптоплатежа FlowPay. Уже созданные платежи не пересчитываются.')
                    ->schema([
                        Select::make('fx_mode')
                            ->label('Режим курса')
                            ->options([
                                FlowPaySettingsService::FX_MODE_AUTO => 'Автоматический (ЦБ РФ)',
                                FlowPaySettingsService::FX_MODE_MANUAL => 'Ручной',
                            ])
                            ->required()
                            ->live(),

                        TextInput::make('fx_auto_rate_display')
                            ->label('Текущий курс ЦБ РФ (USD/RUB)')
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText(fn (): string => $this->autoRateHelperText()),

                        TextInput::make('fx_manual_rate')
                            ->label('Ручной курс USD/RUB')
                            ->numeric()
                            ->minValue(0.0001)
                            ->step(0.0001)
                            ->required(fn (Get $get): bool => $get('fx_mode') === FlowPaySettingsService::FX_MODE_MANUAL)
                            ->visible(fn (Get $get): bool => $get('fx_mode') === FlowPaySettingsService::FX_MODE_MANUAL)
                            ->helperText('В ручном режиме ЦБ не вызывается для расчёта платежа.'),

                        TextInput::make('fx_markup_percent')
                            ->label('Наценка к курсу, %')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->default(0)
                            ->helperText(fn (): string => $this->markupHelperText()),

                        TextInput::make('fx_effective_display')
                            ->label('Расчётный курс (с наценкой)')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('fx_source_display')
                            ->label('Источник фактически используемого курса')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('fx_updated_display')
                            ->label('Дата и время последнего успешного обновления курса ЦБ')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('fx_max_stale_hours')
                            ->label('Макс. возраст резервного курса ЦБ, часов')
                            ->numeric()
                            ->minValue(1)
                            ->default(48)
                            ->helperText('Если ЦБ недоступен и сохранённый курс старше этого срока — платёж не создаётся.'),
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
                            Action::make('refreshCbr')
                                ->label('Обновить курс ЦБ')
                                ->color('gray')
                                ->action('refreshCbrRate'),
                            Action::make('save')
                                ->label('Сохранить')
                                ->submit('save'),
                        ]),
                    ]),
            ]);
    }

    public function save(FlowPaySettingsService $settings): void
    {
        $state = $this->form->getState();

        try {
            $payload = [
                'is_enabled' => (bool) ($state['is_enabled'] ?? false),
                'base_url' => (string) ($state['base_url'] ?? 'https://flowpay.network'),
                'api_key' => $state['api_key'] ?? null,
                'webhook_secret' => $state['webhook_secret'] ?? null,
                'fx_mode' => (string) ($state['fx_mode'] ?? FlowPaySettingsService::FX_MODE_AUTO),
                'fx_markup_percent' => $state['fx_markup_percent'] ?? 0,
                'fx_max_stale_hours' => $state['fx_max_stale_hours'] ?? 48,
            ];

            // Keep previously saved manual rate when switching back to auto.
            if (($payload['fx_mode'] ?? null) === FlowPaySettingsService::FX_MODE_MANUAL) {
                $payload['fx_manual_rate'] = $state['fx_manual_rate'] ?? null;
            }

            $settings->update($payload);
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
            ->title('Настройки FlowPay сохранены')
            ->send();
    }

    public function refreshCbrRate(ExchangeRateService $exchangeRateService, FlowPaySettingsService $settings): void
    {
        try {
            $live = $exchangeRateService->refreshAutoRateFromCbr();
        } catch (ExchangeRateException $e) {
            Notification::make()
                ->danger()
                ->title('Не удалось обновить курс ЦБ')
                ->body($e->getMessage())
                ->send();

            return;
        } catch (Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Не удалось обновить курс ЦБ')
                ->body('Временная сетевая ошибка. Попробуйте позже.')
                ->send();

            return;
        }

        $this->fillFormFromSettings($settings);

        Notification::make()
            ->success()
            ->title('Курс ЦБ обновлён')
            ->body('USD/RUB: '.number_format($live['rate'], 4, '.', ' '))
            ->send();
    }

    private function fillFormFromSettings(FlowPaySettingsService $settings): void
    {
        $public = $settings->publicSettings();
        $markup = (float) $public['fx_markup_percent'];
        $baseForEffective = $public['fx_mode'] === FlowPaySettingsService::FX_MODE_MANUAL
            ? $public['fx_manual_rate']
            : $public['fx_auto_rate'];

        $effective = null;
        if (is_numeric($baseForEffective) && (float) $baseForEffective > 0) {
            $effective = round(((float) $baseForEffective) * (1 + ($markup / 100)), 6);
        }

        $source = $public['fx_mode'] === FlowPaySettingsService::FX_MODE_MANUAL
            ? ($markup > 0 ? 'manual +'.$markup.'%' : 'manual')
            : (
                filled($public['fx_auto_source'])
                    ? ($public['fx_auto_source'].($markup > 0 ? ' +'.$markup.'%' : ''))
                    : '—'
            );

        $this->form->fill([
            'is_enabled' => $public['is_enabled'],
            'base_url' => $public['base_url'],
            'api_key' => '',
            'webhook_secret' => '',
            'has_api_key' => $public['has_api_key'],
            'has_webhook_secret' => $public['has_webhook_secret'],
            'fx_mode' => $public['fx_mode'],
            'fx_manual_rate' => $public['fx_manual_rate'],
            'fx_markup_percent' => $public['fx_markup_percent'],
            'fx_max_stale_hours' => $public['fx_max_stale_hours'],
            'fx_auto_rate_display' => is_numeric($public['fx_auto_rate'])
                ? number_format((float) $public['fx_auto_rate'], 4, '.', '')
                : '—',
            'fx_effective_display' => $effective !== null
                ? number_format($effective, 4, '.', '')
                : '—',
            'fx_source_display' => $source,
            'fx_updated_display' => filled($public['fx_auto_fetched_at'])
                ? (string) $public['fx_auto_fetched_at']
                : '—',
        ]);
    }

    private function autoRateHelperText(): string
    {
        $updated = $this->data['fx_updated_display'] ?? '—';

        return 'Только для просмотра. Последнее успешное обновление: '.$updated;
    }

    private function markupHelperText(): string
    {
        return 'Необязательно. Пример: курс 77.50 и наценка 2% → расчётный курс 79.05. По умолчанию 0%.';
    }
}
