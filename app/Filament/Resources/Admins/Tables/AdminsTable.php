<?php

namespace App\Filament\Resources\Admins\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class AdminsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('role')->sortable()
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Super Admin' => 'danger',
                        'Operations' => 'warning',
                        'Support' => 'info',
                        'Finance' => 'success',
                        'Content' => 'primary',
                        'Analyst' => 'gray',
                        default => 'primary',
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Active' => 'success',
                        'Suspended' => 'warning',
                        'Blocked' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('receive_alerts')
                    ->label('Alert emails')
                    ->state(fn ($record) => $record->role === 'Super Admin' ? ($record->receive_alerts ? 'On' : 'Off') : '—')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) { 'On' => 'success', 'Off' => 'gray', default => 'gray' }),
                TextColumn::make('last_login_at')->dateTime('j M Y, g:i A')->sortable(),
                TextColumn::make('created_at')->dateTime('j M Y, g:i A')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make()
                    ->label('Removed team members')
                    ->placeholder('Hide removed')
                    ->trueLabel('Show everyone, including removed')
                    ->falseLabel('Only removed'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
