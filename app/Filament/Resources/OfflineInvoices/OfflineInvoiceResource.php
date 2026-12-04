<?php

namespace App\Filament\Resources\OfflineInvoices;

use App\Filament\Resources\OfflineInvoices\Pages\CreateOfflineInvoice;
use App\Filament\Resources\OfflineInvoices\Pages\EditOfflineInvoice;
use App\Filament\Resources\OfflineInvoices\Pages\ListOfflineInvoices;
use App\Filament\Resources\OfflineInvoices\Schemas\OfflineInvoiceForm;
use App\Filament\Resources\OfflineInvoices\Tables\OfflineInvoicesTable;
use App\Models\OfflineInvoice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/**
 * Invoices for hotels and flights the team books offline for a customer
 * (by phone/WhatsApp, often at a better price), outside the website.
 */
class OfflineInvoiceResource extends Resource
{
    protected static ?string $model = OfflineInvoice::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Bookings & Leads';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Offline Invoices';

    protected static ?string $modelLabel = 'offline invoice';

    protected static ?string $pluralModelLabel = 'offline invoices';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $recordTitleAttribute = 'number';

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'customer_name', 'customer_phone', 'customer_email', 'company_name'];
    }

    public static function form(Schema $schema): Schema
    {
        return OfflineInvoiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OfflineInvoicesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOfflineInvoices::route('/'),
            'create' => CreateOfflineInvoice::route('/create'),
            'view' => Pages\ViewOfflineInvoice::route('/{record}'),
            'edit' => EditOfflineInvoice::route('/{record}/edit'),
        ];
    }
}
