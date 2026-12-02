<?php

use App\Models\Part;
use App\Models\Piece;
use App\Models\User;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('sheets');
    PermissionMatrix::seedDefaults();
});

function userWithRole(string $role): User
{
    $user = User::factory()->create(['oidc_roles' => [$role]]);
    $user->assignRole($role);

    return $user;
}

/**
 * Every editing route with the matrix permission it requires.
 *
 * @return array<string, array{string, string, string}>
 */
function editingRoutes(): array
{
    $piece = Piece::factory()->create();
    $part = Part::factory()->create(['piece_id' => $piece->id]);
    Storage::disk('sheets')->put($part->file_path, 'pdf');

    return [
        'muziekstukken.create' => ['get', '/muziekstukken/create', 'create muziekstukken'],
        'muziekstukken.store' => ['post', '/muziekstukken', 'create muziekstukken'],
        'muziekstukken.edit' => ['get', "/muziekstukken/{$piece->id}/edit", 'edit muziekstukken'],
        'muziekstukken.update' => ['put', "/muziekstukken/{$piece->id}", 'edit muziekstukken'],
        'muziekstukken.audio.update' => ['post', "/muziekstukken/{$piece->id}/audio", 'edit muziekstukken'],
        'muziekstukken.audio.destroy' => ['delete', "/muziekstukken/{$piece->id}/audio", 'edit muziekstukken'],
        'muziekstukken.parts.store' => ['post', "/muziekstukken/{$piece->id}/parts", 'create partijen'],
        'muziekstukken.parts.duplicate' => ['post', "/muziekstukken/{$piece->id}/parts/{$part->id}/duplicate", 'create partijen'],
        'muziekstukken.parts.update' => ['put', "/muziekstukken/{$piece->id}/parts/{$part->id}", 'edit partijen'],
        'muziekstukken.parts.destroy' => ['delete', "/muziekstukken/{$piece->id}/parts/{$part->id}", 'delete partijen'],
        'muziekstukken.parts.destroy-all' => ['delete', "/muziekstukken/{$piece->id}/parts", 'delete partijen'],
        'muziekstukken.archive' => ['post', "/muziekstukken/{$piece->id}/archive", 'delete muziekstukken'],
        'muziekstukken.restore' => ['post', "/muziekstukken/{$piece->id}/restore", 'delete muziekstukken'],
        'muziekstukken.destroy' => ['delete', "/muziekstukken/{$piece->id}", 'delete muziekstukken'],
    ];
}

/** Routes a dirigent reaches by default (speelperiode editing through the piece form). */
const DIRIGENT_ROUTES = ['muziekstukken.edit', 'muziekstukken.update'];

/** destroy-all stays admin-only on top of its permission. */
const ADMIN_ONLY_ROUTES = ['muziekstukken.parts.destroy-all'];

function hitRoute(User $user, string $role, string $method, string $url)
{
    return test()->actingAs($user)->withSession(['roles' => [$role]])->{$method}($url);
}

it('keeps the default access of every seeded role on the editing routes', function (string $role) {
    foreach (array_keys(editingRoutes()) as $name) {
        // Fresh fixtures per request: archive and destroy change the piece.
        [$method, $url] = editingRoutes()[$name];
        $status = hitRoute(userWithRole($role), $role, $method, $url)->status();

        $allowed = match ($role) {
            'admin' => true,
            'muziekbeheer' => ! in_array($name, ADMIN_ONLY_ROUTES),
            'dirigent' => in_array($name, DIRIGENT_ROUTES),
            'member' => false,
        };

        expect($status === 403)->toBe(! $allowed, "{$role} on {$name} returned {$status}");
    }
})->with(['admin', 'muziekbeheer', 'dirigent', 'member']);

it('denies a role whose matrix permission was removed', function (string $role, string $permission) {
    Role::findByName($role)->revokePermissionTo($permission);

    $checked = 0;
    foreach (array_keys(editingRoutes()) as $name) {
        [$method, $url, $required] = editingRoutes()[$name];
        if ($required !== $permission || ($role !== 'admin' && in_array($name, ADMIN_ONLY_ROUTES))) {
            continue;
        }

        hitRoute(userWithRole($role), $role, $method, $url)->assertForbidden();
        $checked++;
    }

    expect($checked)->toBeGreaterThan(0);
})->with(['admin', 'muziekbeheer'])->with([
    'create muziekstukken',
    'edit muziekstukken',
    'delete muziekstukken',
    'create partijen',
    'edit partijen',
    'delete partijen',
]);

it('does not change a piece when muziekbeheer lost edit muziekstukken', function () {
    Role::findByName('muziekbeheer')->revokePermissionTo('edit muziekstukken');
    $piece = Piece::factory()->create(['title' => 'Original']);

    test()->actingAs(userWithRole('muziekbeheer'))
        ->withSession(['roles' => ['muziekbeheer']])
        ->put("/muziekstukken/{$piece->id}", ['title' => 'Tampered'])
        ->assertForbidden();

    expect($piece->fresh()->title)->toBe('Original');
});

it('does not delete a piece when muziekbeheer lost delete muziekstukken', function () {
    Role::findByName('muziekbeheer')->revokePermissionTo('delete muziekstukken');
    $piece = Piece::factory()->create();

    hitRoute(userWithRole('muziekbeheer'), 'muziekbeheer', 'delete', "/muziekstukken/{$piece->id}")->assertForbidden();

    expect(Piece::withTrashed()->find($piece->id))->not->toBeNull();
});

it('still lets a dirigent open the edit form', function () {
    $piece = Piece::factory()->create();

    hitRoute(userWithRole('dirigent'), 'dirigent', 'get', "/muziekstukken/{$piece->id}/edit")->assertOk();
});
