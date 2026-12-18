<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Tag;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

use Filament\Forms\Components\Repeater;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                /*
                |--------------------------------------------------------------------------
                | ОСНОВНАЯ ИНФОРМАЦИЯ
                |--------------------------------------------------------------------------
                */

                Group::make()
                    ->schema([

                        Section::make('Основная информация')
                            ->schema([

                                Select::make('brand_id')
                                    ->label('Производитель')
                                    ->options(fn () => Brand::query()->pluck('name', 'id'))
                                    ->required()
                                    ->searchable()
                                    ->preload(),

                                TextInput::make('name')
                                    ->label('Название')
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(
                                        fn (string $state, $set) =>
                                        $set(
                                            'slug',
                                            \Illuminate\Support\Str::slug($state)
                                        )
                                    ),

                                TextInput::make('slug')
                                    ->label('Адрес страницы')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),

                                Select::make('categories')
                                    ->label('Категории')
                                    ->relationship(
                                        'categories',
                                        'name',
                                        // Скрываем дубль «Автоцветущие» (id=1, avtocvetushhie); оставляем autoflower (id=9).
                                        fn ($query) => $query->whereNotIn('categories.id', Category::HIDDEN_IN_ADMIN_IDS),
                                    )
                                    ->multiple()
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('tags')
                                    ->label('Теги')
                                    ->relationship('tags', 'name')
                                    ->multiple()
                                    ->searchable()
                                    ->preload(),

                                RichEditor::make('description')
                                    ->label('Описание')
                                    ->columnSpanFull(),

                                RichEditor::make('full_description')
                                    ->label('Общее описание сорта')
                                    ->nullable()
                                    ->columnSpanFull(),

                            ])
                            ->columns(2),

                        /*
                        |--------------------------------------------------------------------------
                        | ЦЕНА И НАЛИЧИЕ
                        |--------------------------------------------------------------------------
                        */

                        Section::make('Цена и наличие')
                            ->schema([

                               /* TextInput::make('price')
                                    ->label('Цена')
                                    ->required()
                                    ->numeric()
                                    ->prefix('₽'),*/

                               /* TextInput::make('old_price')
                                    ->label('Старая цена')
                                    ->numeric()
                                    ->prefix('₽')
                                    ->nullable(),*/

                               /* TextInput::make('stock')
                                    ->label('Остаток')
                                    ->required()
                                    ->numeric()
                                    ->default(0),*/

                                Toggle::make('is_visible')
                                    ->label('Показывать в каталоге')
                                    ->default(true),

                                TextInput::make('rating')
                                    ->label('Рейтинг')
                                    ->numeric()
                                    ->step(0.1)
                                    ->minValue(0)
                                    ->maxValue(5)
                                    ->default(0),

                            ])
                            ->columns(2),

                        /*
                        |--------------------------------------------------------------------------
                        | Фасовка
                        |--------------------------------------------------------------------------
                        */

                        Section::make('Фасовки')
                            ->schema([

                                Repeater::make('variants')
                                    ->relationship('variants')
                                    ->label('Варианты товара')
                                    ->schema([

                                        TextInput::make('package_size')
                                            ->label('Количество семян в одной упаковке')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->required()
                                            ->suffix('шт.')
                                            ->helperText('Число семян в этой фасовке. Не берётся из названия товара.'),

                                        TextInput::make('sku')
                                            ->label('Артикул')
                                            ->required()
                                            ->maxLength(100),

                                        TextInput::make('price')
                                            ->label('Цена')
                                            ->numeric()
                                            ->required()
                                            ->prefix('₽'),

                                        TextInput::make('old_price')
                                            ->label('Старая цена')
                                            ->numeric()
                                            ->nullable()
                                            ->prefix('₽'),

                                        TextInput::make('stock')
                                            ->label('Остаток')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->default(0)
                                            ->required(),

                                        TextInput::make('unit_packaging_weight_g')
                                            ->label('Вес индивидуальной упаковки, г')
                                            ->numeric()
                                            ->minValue(0)
                                            ->step('0.0001')
                                            ->nullable()
                                            ->helperText('Перекрывает значение товара для этой фасовки.'),

                                        TextInput::make('weight_g')
                                            ->label('Собственный вес единицы, г')
                                            ->numeric()
                                            ->minValue(0)
                                            ->step('0.0001')
                                            ->nullable()
                                            ->helperText('Если задан — используется вместо расчёта по семенам.'),

                                    ])
                                    ->columns(4)
                                    ->addActionLabel('Добавить фасовку')
                                    ->reorderable()
                                    ->collapsible()
                                    ->itemLabel(function (array $state): ?string {
                                        if (empty($state['package_size'])) {
                                            return 'Новая фасовка';
                                        }

                                        return $state['package_size'] . ' шт.';
                                    })
                                    ->columnSpanFull(),

                            ])
                            ->columnSpanFull()
                            ->collapsible(),

                        Section::make('Вес и упаковка')
                            ->schema([
                                TextInput::make('unit_packaging_weight_g')
                                    ->label('Вес индивидуальной упаковки, г')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step('0.0001')
                                    ->nullable()
                                    ->helperText('Блистер, пакетик, этикетка и материалы упаковки одной товарной единицы.'),

                                TextInput::make('weight_g')
                                    ->label('Собственный вес единицы, г')
                                    ->numeric()
                                    ->minValue(0)
                                    ->step('0.0001')
                                    ->nullable()
                                    ->helperText('Для товаров без расчёта по семенам. Если задан — имеет приоритет над формулой семян.'),
                            ])
                            ->columns(2)
                            ->collapsible(),


                        /*
                        |--------------------------------------------------------------------------
                        | ХАРАКТЕРИСТИКИ
                        |--------------------------------------------------------------------------
                        */

                        Section::make('Характеристики')
                            ->schema([

                                TextInput::make('thc')
                                    ->label('ТГК (THC %)')
                                    ->placeholder('26')
                                    ->nullable(),

                                TextInput::make('cbd')
                                    ->label('КБД (CBD %)')
                                    ->numeric()
                                    ->step(0.01)
                                    ->nullable(),

                                Select::make('seed_type')
                                    ->label('Тип семян')
                                    ->options([
                                        'F' => 'Feminised',
                                        'A' => 'Autoflower',
                                        'R' => 'Regular',
                                        'AR' => 'Autoregular',
                                    ])
                                    ->required(),

                                TextInput::make('sativa_percent')
                                    ->label('Сатива %')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(1)
                                    ->nullable(),

                                TextInput::make('indica_percent')
                                    ->label('Индика %')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(1)
                                    ->nullable(),

                                TextInput::make('genetics')
                                    ->label('Генетика')
                                    ->placeholder('Mexican x Colombian x Thai x Afghan')
                                    ->nullable(),

                              /*  TextInput::make('taste')
                                    ->label('Вкус')
                                    ->placeholder('цитрус, кофе, хвоя и древесный')
                                    ->nullable(),*/

                                TextInput::make('effect')
                                    ->label('Эффект')
                                    ->placeholder('эйфоричный, расслабляющий, творческий')
                                    ->nullable(),

                                TextInput::make('aroma')
                                    ->label('Аромат')
                                    ->placeholder('землистый, хвоя, резкий и сладкий')
                                    ->nullable(),

                                TextInput::make('indoor_height')
                                    ->label('Высота в помещении')
                                    ->placeholder('100-140 см')
                                    ->nullable(),

                                TextInput::make('yield')
                                    ->label('Урожайность в помещении')
                                    ->placeholder('500-700 г/м²')
                                    ->nullable(),

                                TextInput::make('height')
                                    ->label('Высота на улице')
                                    ->placeholder('150-200 см')
                                    ->nullable(),

                                TextInput::make('outdoor_yield')
                                    ->label('Урожайность на улице')
                                    ->placeholder('1500 г/растение')
                                    ->nullable(),

                                TextInput::make('flowering')
                                    ->label('Цветение / Созревание')
                                    ->placeholder('60-70 дней')
                                    ->nullable(),

                                TextInput::make('harvest')
                                    ->label('Сбор урожая')
                                    ->placeholder('October 2nd-3rd week')
                                    ->nullable(),

                                /*TextInput::make('country')
                                    ->label('Страна')
                                    ->placeholder('США')
                                    ->nullable(),*/

                                Textarea::make('advantages')
                                    ->label('Преимущества')
                                    ->rows(3)
                                    ->nullable()
                                    ->columnSpanFull(),

                            ])
                            ->columns(2),

                        Section::make('Вопрос-ответ')
                            ->schema([

                                Repeater::make('faqs')
                                    ->relationship()
                                    ->label('Вопросы и ответы')
                                    ->schema([

                                        TextInput::make('question')
                                            ->label('Вопрос')
                                            ->required()
                                            ->maxLength(255),

                                        RichEditor::make('answer')
                                            ->label('Ответ')
                                            ->required()
                                            ->columnSpanFull(),

                                        TextInput::make('sort_order')
                                            ->label('Порядок')
                                            ->numeric()
                                            ->default(0)
                                            ->hidden(),

                                    ])
                                    ->columns(1)
                                    ->orderColumn('sort_order')
                                    ->addActionLabel('Добавить вопрос')
                                    ->reorderable()
                                    ->collapsible()
                                    ->itemLabel(fn (array $state): ?string =>
                                        $state['question'] ?? null
                                    )
                                    ->columnSpanFull(),

                            ])
                            ->columnSpanFull()
                            ->collapsible(),

                        /*
                        |--------------------------------------------------------------------------
                        | ФЛАГИ
                        |--------------------------------------------------------------------------
                        */

                        Section::make('Флаги')
                            ->schema([

                                /*Toggle::make('is_recommended')
                                    ->label('Рекомендуем'),

                                Toggle::make('is_new')
                                    ->label('Новинка'),

                                Toggle::make('is_popular')
                                    ->label('Популярный'),*/

                                Toggle::make('is_on_sale')
                                    ->label('Акция'),

                                Toggle::make('is_promo')
                                    ->label('Показывать как промо'),

                            ])
                            ->columns(5),

                        /*
                        |--------------------------------------------------------------------------
                        | ИЗОБРАЖЕНИЕ
                        |--------------------------------------------------------------------------
                        */

                        Section::make('Изображения')
                            ->schema([

                                FileUpload::make('image')
                                    ->label('Главное изображение')
                                    ->image()
                                    ->disk('public')
                                    ->directory('images/products')
                                    ->visibility('public')
                                    ->nullable()
                                    ->columnSpanFull(),

                                FileUpload::make('gallery')
                                    ->label('Галерея изображений')
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->appendFiles()
                                    ->disk('public')
                                    ->directory('images/products/gallery')
                                    ->visibility('public')
                                    ->nullable()
                                    ->columnSpanFull(),

                            ])
                            ->columns(1),

                    ])
                    ->columnSpanFull(),

                /*
                |--------------------------------------------------------------------------
                | SEO
                |--------------------------------------------------------------------------
                */

                Section::make('SEO')
                    ->schema([

                        TextInput::make('seo_title')
                            ->label('SEO Заголовок')
                            ->maxLength(255)
                            ->nullable(),

                        Textarea::make('seo_description')
                            ->label('SEO Описание')
                            ->rows(4)
                            ->nullable(),

                        Textarea::make('seo_keywords')
                            ->label('SEO Ключевые слова')
                            ->rows(3)
                            ->nullable(),

                    ])
                    ->columns(1)
                    ->columnSpanFull()
                    ->collapsible(),


                /*
                    |--------------------------------------------------------------------------
                    | БОНУСНЫЕ НАСТРОЙКИ
                    |--------------------------------------------------------------------------
                    */

                Section::make('Бонусные настройки')
                    ->schema([
/*
                        TextInput::make('threshold')
                            ->label('За каждые')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->suffix('₽')
                            ->helperText(
                                'За каждые указанную сумму заказа клиент получает 1 бонусное семя.'
                            ),*/

                        CheckboxList::make('brands')
                            ->label('Доступен при покупке')
                            ->relationship('brands', 'name')
                            ->columns(2)
                            ->searchable()
                            ->helperText(
                                'Выберите бренды, при покупке которых этот бонус становится доступен.'
                            ),

                        TextInput::make('stock')
                            ->label('Остаток бонусов')
                            ->numeric()
                            ->required()
                            ->default(0)
                            ->minValue(0),

                        Toggle::make('is_active')
                            ->label('Бонус доступен')
                            ->default(true),

                    ])
                    ->columns(2)
                    ->relationship('bonusProduct')
                    ->collapsible(),

            ]);
    }
}
