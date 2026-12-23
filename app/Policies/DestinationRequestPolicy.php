<?php

namespace App\Policies;

/** Places guests asked for — the people who manage hotels act on them. */
class DestinationRequestPolicy extends RoleBasedPolicy
{
    protected array $editRoles = ['Super Admin', 'Operations', 'Content'];

    protected array $deleteRoles = ['Super Admin', 'Operations', 'Content'];
}
