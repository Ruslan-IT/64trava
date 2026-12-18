<?php

namespace App\Filament\Clusters\CheckoutSettings\Pages;

use App\Filament\Clusters\CheckoutSettings\CheckoutSettingsCluster;
use App\Models\PackageWeightSetting;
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

class ManagePackageWeightSettings extends Page
{
    protected static ?string $cluster = CheckoutSettingsCluster::class;

    protected static ?string $navigationLabel = 'Вес и Почта России';

    protected static ?string $title = 'Вес посылки и тарифы Почты России';

    protected static ?string $slug = 'package-weight';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 20;

    public ?array $data = [];

    public function mount(): void
    {
        $record = PackageWeightSetting::current();

        $this->form->fill([
            'average_seed_weight_g' => $record->average_seed_weight_g,
            'postal_packaging_weight_g' => $record->postal_packaging_weight_g,
            'origin_postal_code' => $record->origin_postal_code,
            'domestic_object_code' => $record->domestic_object_code ?: '4030',
            'international_object_code' => $record->international_object_code ?: '4031',
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->model(PackageWeightSetting::current())
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Параметры расчёта веса')
                    ->schema([
                        TextInput::make('average_seed_weight_g')
                            ->label('Средний вес одного семени, г')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->step('0.000001'),

                        TextInput::make('postal_packaging_weight_g')
                            ->label('Вес почтовой упаковки, г')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->step('0.0001'),
                    ]),

                Section::make('Тарифы Почты России')
                    ->description('Без индекса отправления автоматический расчёт доставки недоступен.')
                    ->schema([
                        TextInput::make('origin_postal_code')
                            ->label('Почтовый индекс отправления')
                            ->required()
                            ->length(6)
                            ->regex('/^\d{6}$/')
                            ->helperText('Индекс отделения отправителя (параметр from тарифа).'),

                        TextInput::make('domestic_object_code')
                            ->label('Объект тарификации для России')
                            ->required()
                            ->default('4030')
                            ->helperText('По умолчанию 4030 — посылка (внутреннее отправление).'),

                        TextInput::make('international_object_code')
                            ->label('Объект тарификации для международной доставки')
                            ->required()
                            ->default('4031')
                            ->helperText('По умолчанию 4031 — посылка обыкновенная международная исходящая.'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        PackageWeightSetting::current()->update([
            'average_seed_weight_g' => $data['average_seed_weight_g'],
            'postal_packaging_weight_g' => $data['postal_packaging_weight_g'],
            'origin_postal_code' => $data['origin_postal_code'] ?? null,
            'domestic_object_code' => $data['domestic_object_code'] ?? '4030',
            'international_object_code' => $data['international_object_code'] ?? '4031',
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
