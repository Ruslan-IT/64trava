<?php

namespace App\Filament\Clusters\CheckoutSettings\Resources\CheckoutDeliveryMethods\RelationManagers;

use App\Support\CheckoutFieldKey;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class FieldsRelationManager extends RelationManager
{
    protected static string $relationship = 'fields';

    protected static ?string $title = 'Поля заказа';

    protected static ?string $modelLabel = 'поле';

    protected static ?string $pluralModelLabel = 'поля заказа';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('field_key')
                ->label('Тип поля')
                ->options(CheckoutFieldKey::options())
                ->required()
                ->native(false)
                ->searchable(),

            TextInput::make('label')
                ->label('Название поля')
                ->required()
                ->maxLength(255),

            TextInput::make('placeholder')
                ->label('Подсказка (placeholder)')
                ->maxLength(255),

            Textarea::make('helper_text')
                ->label('Описание под полем')
                ->rows(2)
                ->columnSpanFull(),

            Select::make('contact_group')
                ->label('Группа контактов (ИЛИ)')
                ->options(CheckoutFieldKey::contactGroupOptions())
                ->nullable()
                ->native(false)
                ->helperText('Поля с одной группой: достаточно заполнить одно из них (например Telegram ИЛИ телефон).'),

            Toggle::make('is_required')
                ->label('Обязательное')
                ->default(false),

            Toggle::make('is_active')
                ->label('Активно')
                ->default(true),

            TextInput::make('sort_order')
                ->label('Порядок')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->default(0),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')
                    ->label('№')
                    ->sortable(),

                TextColumn::make('field_key')
                    ->label('Тип')
                    ->formatStateUsing(fn (?string $state): string => CheckoutFieldKey::options()[$state] ?? (string) $state),

                TextColumn::make('label')
                    ->label('Название')
                    ->searchable(),

                TextColumn::make('contact_group')
                    ->label('Группа ИЛИ')
                    ->formatStateUsing(fn (?string $state): string => $state
                        ? (CheckoutFieldKey::contactGroupOptions()[$state] ?? $state)
                        : '—'),

                IconColumn::make('is_required')
                    ->label('Обяз.')
                    ->boolean(),

                ToggleColumn::make('is_active')
                    ->label('Активно'),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }
}
