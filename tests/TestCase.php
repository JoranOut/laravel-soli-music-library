<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Permission;

abstract class TestCase extends BaseTestCase
{
    /** Editing permissions the default matrix gives admin and muziekbeheer. */
    private const EDITOR_PERMISSIONS = [
        'create muziekstukken', 'edit muziekstukken', 'delete muziekstukken',
        'create partijen', 'edit partijen', 'delete partijen',
    ];

    /**
     * Act as a user with these session roles; editor roles also get their default
     * editing permissions, so tests do not depend on the rest of the matrix.
     *
     * @param  string[]  $roles
     */
    protected function actingAsRoles(User $user, array $roles): static
    {
        if (array_intersect(['admin', 'muziekbeheer'], $roles)) {
            foreach (self::EDITOR_PERMISSIONS as $permission) {
                Permission::findOrCreate($permission);
            }
            $user->givePermissionTo(self::EDITOR_PERMISSIONS);
        }

        return $this->actingAs($user);
    }
}
