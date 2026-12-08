<?php

namespace App\Policies;

/** Hotel regions decide which hotels come onto the website — same people who manage hotels. */
class HotelRegionPolicy extends RoleBasedPolicy
{
    protected array $editRoles = ['Super Admin', 'Operations', 'Content'];

    protected array $deleteRoles = ['Super Admin'];
}
