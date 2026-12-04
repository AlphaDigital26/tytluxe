<?php

namespace App\Filament\Resources\InsuranceBookings\Pages;

use App\Filament\Actions\RecordManualRefundAction;
use App\Filament\Resources\InsuranceBookings\InsuranceBookingActions;
use App\Filament\Resources\InsuranceBookings\InsuranceBookingResource;
use App\Models\Booking;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;

/**
 * A travel insurance policy in plain words. Shows only what is saved on the
 * booking (no TripJack call on page load); "Check status with TripJack"
 * fetches fresh details on demand.
 */
class ViewInsuranceBooking extends ViewRecord
{
    protected static string $resource = InsuranceBookingResource::class;

    protected string $view = 'filament.pages.insurance-booking-view';

    public function getTitle(): string
    {
        return 'Insurance policy '.$this->record->reference;
    }

    protected function resolveRecord(int|string $key): Booking
    {
        return parent::resolveRecord($key)->load('payments', 'user');
    }

    protected function getHeaderActions(): array
    {
        return [
            InsuranceBookingActions::checkStatus(),
            InsuranceBookingActions::confirmDateChange()->button(),
            RecordManualRefundAction::make()->button()->color('danger'),
            ActionGroup::make([
                InsuranceBookingActions::correctTraveller(),
                InsuranceBookingActions::changeDates(),
                InsuranceBookingActions::downloadInvoice(),
                InsuranceBookingActions::addNote(),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
            InsuranceBookingActions::cancelAndRefund()->button(),
        ];
    }
}
