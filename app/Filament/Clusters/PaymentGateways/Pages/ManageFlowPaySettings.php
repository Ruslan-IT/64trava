<?php

namespace App\Filament\Clusters\PaymentGateways\Pages;

use App\Filament\Clusters\PaymentGateways\PaymentGatewaysCluster;
use App\Services\FlowPaySettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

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
        $public = $settings->publicSettings();

        $this->form->fill([
            'is_enabled' => $public['is_enabled'],
            'base_url' => $public['base_url'],
            'api_key' => '',
            'webhook_secret' => '',
            'has_api_key' => $public['has_api_key'],
            'has_webhook_secret' => $public['has_webhook_secret'],
        ]);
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

    public function save(FlowPaySettingsService $settings): void
    {
        $state = $this->form->getState();

        $settings->update([
            'is_enabled' => (bool) ($state['is_enabled'] ?? false),
            'base_url' => (string) ($state['base_url'] ?? 'https://flowpay.network'),
            'api_key' => $state['api_key'] ?? null,
            'webhook_secret' => $state['webhook_secret'] ?? null,
        ]);

        $public = $settings->publicSettings();

        $this->form->fill([
            'is_enabled' => $public['is_enabled'],
            'base_url' => $public['base_url'],
            'api_key' => '',
            'webhook_secret' => '',
            'has_api_key' => $public['has_api_key'],
            'has_webhook_secret' => $public['has_webhook_secret'],
        ]);

        Notification::make()
            ->success()
            ->title('Настройки FlowPay сохранены')
            ->send();
    }
}
