<?php

namespace App\Filament\Pages;

use App\Services\HomeSeoSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageHomeSeoSettings extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Настройки';

    protected static ?string $navigationLabel = 'SEO главной страницы';

    protected static ?string $title = 'SEO главной страницы';

    protected static ?string $slug = 'home-seo-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?int $navigationSort = 42;

    public ?array $data = [];

    public function mount(HomeSeoSettingsService $settings): void
    {
        $this->form->fill($settings->stored() + [
            'remove_og_image' => false,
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
                Section::make('SEO главной страницы')
                    ->description('Пустое поле оставляет текущее резервное значение сайта. Эти настройки действуют только на главной странице.')
                    ->schema([
                        TextInput::make('seo_title')
                            ->label('SEO Title')
                            ->maxLength(255)
                            ->helperText('Заголовок главной страницы во вкладке браузера.'),
                        Textarea::make('meta_description')
                            ->label('Meta Description')
                            ->rows(4)
                            ->maxLength(500),
                        TextInput::make('meta_keywords')
                            ->label('Meta Keywords')
                            ->maxLength(255)
                            ->helperText('Необязательно.'),
                        TextInput::make('og_title')
                            ->label('Open Graph Title')
                            ->maxLength(255)
                            ->helperText('Заголовок при отправке ссылки. Если пусто, используется SEO Title.'),
                        Textarea::make('og_description')
                            ->label('Open Graph Description')
                            ->rows(3)
                            ->maxLength(500)
                            ->helperText('Описание при отправке ссылки. Если пусто, используется Meta Description.'),
                        FileUpload::make('og_image')
                            ->label('Open Graph Image')
                            ->image()
                            ->disk('public')
                            ->directory('images/seo')
                            ->visibility('public')
                            ->imagePreviewHeight('180')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText('Изображение для превью ссылки. Рекомендуемый размер около 1200×630. Если новый файл не выбран, текущее изображение сохраняется.')
                            ->nullable(),
                        Toggle::make('remove_og_image')
                            ->label('Удалить изображение и использовать резервный баннер')
                            ->helperText('Включите и сохраните, чтобы главная снова использовала текущий баннер сайта.')
                            ->default(false),
                        TextInput::make('og_image_alt')
                            ->label('Open Graph Image Alt')
                            ->maxLength(255),
                    ]),
            ]);
    }

    public function save(HomeSeoSettingsService $settings): void
    {
        $state = $this->form->getState();
        $image = $state['og_image'] ?? null;

        if (is_array($image)) {
            $image = $image[0] ?? null;
        }

        $state['og_image'] = $image;
        $state['remove_og_image'] = (bool) ($state['remove_og_image'] ?? false);

        $settings->update($state);

        $this->form->fill($settings->stored() + [
            'remove_og_image' => false,
        ]);

        Notification::make()
            ->title('SEO главной страницы сохранено')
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
