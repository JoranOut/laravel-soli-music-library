<?php

use App\Models\InstrumentType;
use App\Models\Orchestra;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/**
 * Session for a conductor assigned to a fresh orchestra that currently plays the given pieces.
 *
 * @return array{roles: string[], resolved_assignments: array<int, array{orchestra_id: int, instrument_type_id: int}>}
 */
function dirigentSession(Piece ...$pieces): array
{
    $orchestra = Orchestra::factory()->create();

    foreach ($pieces as $piece) {
        $piece->speelperiodes()->create(['van' => now(), 'orchestra_id' => $orchestra->id]);
    }

    return [
        'roles' => ['dirigent'],
        'resolved_assignments' => [
            ['orchestra_id' => $orchestra->id, 'instrument_type_id' => InstrumentType::factory()->create()->id],
        ],
    ];
}

/**
 * Signs the browser in with these session claims. Roles live in the session, which
 * withSession() cannot reach from a browser, so a test-only route sets them.
 *
 * @param  array<string, mixed>  $session
 */
function browserLogin(User $user, array $session): string
{
    Route::middleware('web')->get('/_test/login', function () use ($user, $session) {
        Auth::login($user);
        session($session);

        return 'ok';
    });

    return '/_test/login';
}
