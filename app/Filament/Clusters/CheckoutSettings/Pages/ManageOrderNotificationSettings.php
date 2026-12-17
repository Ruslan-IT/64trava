<?php

namespace App\Filament\Clusters\CheckoutSettings\Pages;

use App\Filament\Clusters\CheckoutSettings\CheckoutSettingsCluster;
use App\Models\OrderNotificationSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageOrderNotificationSettings extends Page
{
    protected static ?string $cluster = CheckoutSettingsCluster::class;

    protected static ?string $navigationLabel = 'Email-уведомления';

    protected static ?string $title = 'Email-уведомления о заказах';

    protected static ?string $slug = 'order-notifications';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 10;

    public ?array $data = [];

    public function mount(): void
    {
        $record = OrderNotificationSetting::current();

        $this->form->fill([
            'manager_email' => $record->manager_email,
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->model(OrderNotificationSetting::current())
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Уведомления менеджеру')
                    ->description('Письмо покупателю отправляется всегда. Письмо менеджеру — только если указан email.')
                    ->schema([
                        TextInput::make('manager_email')
                            ->label('Email для уведомлений о новых заказах')
                            ->email()
                            ->maxLength(255)
                            ->nullable()
                            ->helperText('Оставьте пустым, чтобы не отправлять уведомления менеджеру.'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $email = trim((string) ($data['manager_email'] ?? ''));

        OrderNotificationSetting::current()->update([
            'manager_email' => $email !== '' ? $email : null,
        ]);

        Notification::make()
            ->title('Настройки сохранены')
            ->success()
            ->send();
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
}
