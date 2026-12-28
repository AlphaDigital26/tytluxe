<?php

namespace App\Policies;

/** What guests search in the hotel search box: everyone can read it, Super Admin can clear rows. */
class HotelSearchPolicy extends RoleBasedPolicy
{
    // Recorded by the website only, never edited.
    protected array $editRoles = [];
}
