<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\Schemas;

use App\Support\CheckoutCityScope;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CheckoutDeliveryMethodForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('deliveryTabs')
                ->tabs([
                    Tab::make('Основное')
                        ->schema([
                            Section::make()
                                ->schema([
                                    TextInput::make('name')
                                        ->label('Название')
                                        ->required()
                                        ->maxLength(255)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(function (?string $state, Set $set, Get $get) {
                                            if (blank($get('slug')) && filled($state)) {
                                                $set('slug', Str::slug($state));
                                            }
                                        }),

                                    TextInput::make('slug')
                                        ->label('Код (slug)')
                                        ->required()
                                        ->maxLength(255)
                                        ->unique(ignoreRecord: true)
                                        ->helperText('Используется в коде и на сайте. Пример: moscow-courier'),

                                    FileUpload::make('image')
                                        ->label('Изображение')
                                        ->image()
                                        ->disk('public')
                                        ->directory('delivery/checkout-methods')
                                        ->visibility('public')
                                        ->nullable()
                                        ->columnSpanFull(),

                                    CheckboxList::make('city_scopes')
                                        ->label('Доступно для городов')
                                        ->options(CheckoutCityScope::options())
                                        ->required()
                                        ->columns(3)
                                        ->bulkToggleable()
                                        ->helperText('Отметьте регионы, где этот способ доставки доступен на checkout.')
                                        ->columnSpanFull(),

                                    Textarea::make('short_description')
                                        ->label('Краткое описание')
                                        ->rows(3)
                                        ->columnSpanFull(),

                                    Textarea::make('additional_text')
                                        ->label('Дополнительный текст')
                                        ->rows(3)
                                        ->columnSpanFull(),

                                    Toggle::make('is_active')
                                        ->label('Активен')
                                        ->default(true),

                                    TextInput::make('sort_order')
                                        ->label('Порядок отображения')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(0)
                                        ->default(0),
                                ])
                                ->columns(2),
                        ]),

                    Tab::make('Способы оплаты')
                        ->schema([
                            Section::make('Доступные способы оплаты')
                                ->description('Отметьте способы оплаты, доступные для этого варианта доставки. Поля заказа настраиваются ниже на странице редактирования.')
                                ->schema([
                                    CheckboxList::make('paymentMethods')
                                        ->label('Способы оплаты')
                                        ->relationship(
                                            titleAttribute: 'name',
                                            modifyQueryUsing: fn ($query) => $query
                                                ->where('checkout_payment_methods.is_active', true)
                                                ->orderBy('checkout_payment_methods.sort_order')
                                                ->orderBy('checkout_payment_methods.id'),
                                        )
                                        ->columns(1)
                                        ->bulkToggleable()
                                        ->searchable(),
                                ]),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }
}
