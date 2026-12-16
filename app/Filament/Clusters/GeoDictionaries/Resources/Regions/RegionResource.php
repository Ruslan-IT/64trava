<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Regions;

use App\Filament\Clusters\GeoDictionaries\GeoDictionariesCluster;
use App\Filament\Clusters\GeoDictionaries\Resources\Regions\Pages\CreateRegion;
use App\Filament\Clusters\GeoDictionaries\Resources\Regions\Pages\EditRegion;
use App\Filament\Clusters\GeoDictionaries\Resources\Regions\Pages\ListRegions;
use App\Models\Country;
use App\Models\Region;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RegionResource extends Resource
{
    protected static ?string $model = Region::class;

    protected static ?string $cluster = GeoDictionariesCluster::class;

    protected static ?string $navigationLabel = 'Регионы';

    protected static ?string $modelLabel = 'регион';

    protected static ?string $pluralModelLabel = 'регионы';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('country_id')
                ->label('Страна')
                ->relationship('country', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->default(fn () => Country::query()->where('slug', Country::SLUG_RUSSIA)->value('id')),
            TextInput::make('name')->label('Название')->required()->maxLength(255),
            TextInput::make('region_code')->label('Код региона')->maxLength(8),
            TextInput::make('fias_id')->label('ФИАС ID')->maxLength(36),
            TextInput::make('sort_order')->label('Порядок')->numeric()->default(0),
            Toggle::make('is_active')->label('Активен')->default(true),
            Toggle::make('is_manual')->label('Добавлен вручную')->default(true)->disabled()->dehydrated(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('#')->sortable(),
                TextColumn::make('country.name')->label('Страна')->sortable()->toggleable(),
                TextColumn::make('name')->label('Название')->searchable()->sortable(),
                TextColumn::make('region_code')->label('Код')->toggleable(),
                ToggleColumn::make('is_active')->label('Активен'),
                IconColumn::make('is_manual')->label('Ручной')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('country_id')
                    ->label('Страна')
                    ->relationship('country', 'name'),
                SelectFilter::make('is_active')
                    ->label('Активность')
                    ->options([
                        1 => 'Активные',
                        0 => 'Отключённые',
                    ]),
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
            'index' => ListRegions::route('/'),
            'create' => CreateRegion::route('/create'),
            'edit' => EditRegion::route('/{record}/edit'),
        ];
    }
}
