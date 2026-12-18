<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Countries;

use App\Filament\Clusters\GeoDictionaries\GeoDictionariesCluster;
use App\Filament\Clusters\GeoDictionaries\Resources\Countries\Pages\CreateCountry;
use App\Filament\Clusters\GeoDictionaries\Resources\Countries\Pages\EditCountry;
use App\Filament\Clusters\GeoDictionaries\Resources\Countries\Pages\ListCountries;
use App\Models\Country;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CountryResource extends Resource
{
    protected static ?string $model = Country::class;

    protected static ?string $cluster = GeoDictionariesCluster::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $navigationLabel = 'Страны';

    protected static ?string $modelLabel = 'страна';

    protected static ?string $pluralModelLabel = 'страны';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Название')->required()->maxLength(255),
            TextInput::make('slug')
                ->label('Slug')
                ->required()
                ->maxLength(64)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (?string $state, callable $get): string => $state ?: Str::slug((string) $get('name'))),
            TextInput::make('iso2')->label('ISO2')->maxLength(2),
            TextInput::make('pochta_country_code')
                ->label('Код страны Почты России (РТМ-2)')
                ->numeric()
                ->nullable()
                ->helperText('Официальный код из справочника tariff.pochta.ru/v2/dictionary/country. Для России не нужен.'),
            TextInput::make('sort_order')->label('Порядок')->numeric()->default(0),
            Toggle::make('is_active')->label('Активна')->default(true),
            Toggle::make('has_region_directory')->label('Есть справочник регионов')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('#')->sortable(),
                TextColumn::make('name')->label('Название')->searchable()->sortable(),
                TextColumn::make('iso2')->label('ISO'),
                TextColumn::make('pochta_country_code')->label('РТМ-2')->placeholder('—'),
                ToggleColumn::make('is_active')->label('Активна'),
                IconColumn::make('has_region_directory')->label('Регионы')->boolean(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCountries::route('/'),
            'create' => CreateCountry::route('/create'),
            'edit' => EditCountry::route('/{record}/edit'),
        ];
    }
}
