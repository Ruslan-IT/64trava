<?php

namespace App\Filament\Clusters\GeoDictionaries\Resources\Cities;

use App\Filament\Clusters\GeoDictionaries\GeoDictionariesCluster;
use App\Filament\Clusters\GeoDictionaries\Resources\Cities\Pages\CreateCity;
use App\Filament\Clusters\GeoDictionaries\Resources\Cities\Pages\EditCity;
use App\Filament\Clusters\GeoDictionaries\Resources\Cities\Pages\ListCities;
use App\Models\City;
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

class CityResource extends Resource
{
    protected static ?string $model = City::class;

    protected static ?string $cluster = GeoDictionariesCluster::class;

    protected static ?string $navigationLabel = 'Города';

    protected static ?string $modelLabel = 'город';

    protected static ?string $pluralModelLabel = 'города';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('region_id')
                ->label('Регион')
                ->relationship(
                    name: 'region',
                    titleAttribute: 'name',
                    modifyQueryUsing: fn ($query) => $query->orderBy('name'),
                )
                ->getOptionLabelFromRecordUsing(
                    fn ($record) => $record->country
                        ? $record->name.' ('.$record->country->name.')'
                        : $record->name
                )
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('name')->label('Название')->required()->maxLength(255),
            TextInput::make('type_name')->label('Тип')->maxLength(32)->placeholder('г'),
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
                TextColumn::make('name')->label('Название')->searchable()->sortable(),
                TextColumn::make('region.name')->label('Регион')->sortable()->searchable(),
                TextColumn::make('region.country.name')->label('Страна')->toggleable(),
                TextColumn::make('type_name')->label('Тип')->toggleable(),
                ToggleColumn::make('is_active')->label('Активен'),
                IconColumn::make('is_manual')->label('Ручной')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('region_id')
                    ->label('Регион')
                    ->relationship('region', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('is_active')
                    ->label('Активность')
                    ->options([
                        1 => 'Активные',
                        0 => 'Отключённые',
                    ]),
            ])
            ->defaultSort('name')
            ->reorderable('sort_order')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with(['region.country']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCities::route('/'),
            'create' => CreateCity::route('/create'),
            'edit' => EditCity::route('/{record}/edit'),
        ];
    }
}
