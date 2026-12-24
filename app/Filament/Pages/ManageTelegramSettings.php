<?php

namespace App\Filament\Pages;

use App\Services\TelegramSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ManageTelegramSettings extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Настройки';

    protected static ?string $navigationLabel = 'Настройки Telegram';

    protected static ?string $title = 'Настройки Telegram';

    protected static ?string $slug = 'telegram-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?int $navigationSort = 41;

    public ?array $data = [];

    public function mount(TelegramSettingsService $settings): void
    {
        $this->form->fill([
            'manager_chat_id' => $settings->managerChatId(),
            'import_user_ids' => $settings->importUserIdsForForm(),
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
                Section::make('Telegram')
                    ->description('Эти значения используются для уведомлений менеджеру и проверки права на импорт. Токен бота и webhook здесь не меняются.')
                    ->schema([
                        TextInput::make('manager_chat_id')
                            ->label('ID чата менеджера')
                            ->required()
                            ->maxLength(20)
                            ->helperText('Соответствует TELEGRAM_MANAGER_CHAT_ID. Сюда отправляются уведомления менеджеру.'),
                        Textarea::make('import_user_ids')
                            ->label('Telegram ID пользователей для импорта')
                            ->rows(4)
                            ->helperText('Один или несколько ID, каждый с новой строки или через запятую. Пустой список не разрешает импорт всем пользователям. ID чата менеджера по-прежнему может выполнять импорт.'),
                    ]),
            ]);
    }

    public function save(TelegramSettingsService $settings): void
    {
        try {
            $settings->update($this->form->getState());
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->form->fill([
            'manager_chat_id' => $settings->managerChatId(),
            'import_user_ids' => $settings->importUserIdsForForm(),
        ]);

        Notification::make()
            ->title('Настройки Telegram сохранены')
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
