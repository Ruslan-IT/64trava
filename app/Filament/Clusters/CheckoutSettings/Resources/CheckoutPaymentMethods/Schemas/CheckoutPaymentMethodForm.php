<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutPaymentMethods\Schemas;

use Filament\Forms\Components\CheckboxList;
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

class CheckoutPaymentMethodForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('paymentTabs')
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
                                        ->helperText('Пример: cash, card-sbp, crypto'),

                                    Textarea::make('description')
                                        ->label('Описание')
                                        ->rows(3)
                                        ->columnSpanFull(),

                                    Textarea::make('details')
                                        ->label('Инструкция / детали оплаты')
                                        ->rows(4)
                                        ->helperText('Для СБП — инструкция покупателю. Для крипты — валюты и пояснения.')
                                        ->columnSpanFull(),

                                    Section::make('Реквизиты перевода (СБП / карта)')
                                        ->description('Пустые поля не показываются покупателю на странице оплаты.')
                                        ->schema([
                                            TextInput::make('recipient_name')
                                                ->label('Имя получателя')
                                                ->maxLength(255),

                                            TextInput::make('sbp_phone')
                                                ->label('Телефон СБП')
                                                ->maxLength(50),

                                            TextInput::make('card_number')
                                                ->label('Номер банковской карты')
                                                ->maxLength(50),

                                            TextInput::make('bank_name')
                                                ->label('Название банка')
                                                ->maxLength(255),
                                        ])
                                        ->columns(2)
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

                    Tab::make('Предупреждения')
                        ->schema([
                            Section::make('Общее предупреждение')
                                ->schema([
                                    Textarea::make('warning_text')
                                        ->label('Текст предупреждения')
                                        ->rows(4)
                                        ->helperText('Например, предупреждение о чистоте средств и AML для криптовалюты.')
                                        ->columnSpanFull(),
                                ]),

                            Section::make('Предоплата (для наличных)')
                                ->description('Если порог задан, на сайте можно будет показывать предупреждение при сумме заказа выше порога.')
                                ->schema([
                                    TextInput::make('prepayment_threshold')
                                        ->label('Порог суммы заказа')
                                        ->numeric()
                                        ->minValue(0)
                                        ->prefix('₽')
                                        ->helperText('Начальное значение для наличных: 20000'),

                                    Textarea::make('prepayment_warning')
                                        ->label('Текст предупреждения о предоплате')
                                        ->rows(3)
                                        ->columnSpanFull(),
                                ])
                                ->columns(2),
                        ]),

                    Tab::make('Доставка')
                        ->schema([
                            Section::make('Привязка к вариантам доставки')
                                ->schema([
                                    CheckboxList::make('deliveryMethods')
                                        ->label('Варианты доставки')
                                        ->relationship(titleAttribute: 'name')
                                        ->columns(1)
                                        ->bulkToggleable(),
                                ]),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }
}
