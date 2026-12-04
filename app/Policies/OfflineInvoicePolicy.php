<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\OfflineInvoice;

/**
 * Offline invoices hold customers' details and money, like bookings
 * (BookingPolicy::VIEW_ROLES may see them). Operations and Finance write
 * them. Invoices are never deleted — a mistake is cancelled, keeping its
 * number, so the numbering has no gaps.
 */
class OfflineInvoicePolicy
{
    public const EDIT_ROLES = ['Super Admin', 'Operations', 'Finance'];

    public function viewAny(Admin $user): bool
    {
        return in_array($user->role, BookingPolicy::VIEW_ROLES, true);
    }

    public function view(Admin $user, OfflineInvoice $invoice): bool
    {
        return $this->viewAny($user);
    }

    public function create(Admin $user): bool
    {
        return in_array($user->role, self::EDIT_ROLES, true);
    }

    public function update(Admin $user, OfflineInvoice $invoice): bool
    {
        // A cancelled invoice can't be changed (the page shows it read-only).
        return in_array($user->role, self::EDIT_ROLES, true) && ! $invoice->isCancelled();
    }

    public function delete(Admin $user, OfflineInvoice $invoice): bool
    {
        return false;
    }

    public function deleteAny(Admin $user): bool
    {
        return false;
    }
}
