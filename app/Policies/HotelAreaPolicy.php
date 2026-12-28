<?php

namespace App\Policies;

/** Areas and landmarks found on the map: the people who manage hotels can hide or show them. */
class HotelAreaPolicy extends RoleBasedPolicy
{
    protected array $editRoles = ['Super Admin', 'Operations', 'Content'];

    // Not deleted by hand: the next map fetch would only add it back. Hide it instead.
    protected array $deleteRoles = [];
}
