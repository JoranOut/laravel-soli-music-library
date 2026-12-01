<?php

use App\Http\Middleware\VerifyWebhookSignature;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['session.driver' => 'database']);
    Role::findOrCreate('admin');
});

function fakeOidcLogin(array $roles, array $assignments = []): void
{
    $socialiteUser = (new SocialiteUser)
        ->setRaw(['roles' => $roles, 'assignments' => $assignments])
        ->map(['id' => 'sub-123', 'name' => 'Jan Lid', 'email' => 'jan@example.test']);

    Socialite::shouldReceive('driver->user')->andReturn($socialiteUser);
}

// The test app reuses one session store and guard across requests; a browser request starts from neither.
function newRequest(): void
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

function fireAssignmentChanged($test, string $sub = 'sub-123'): void
{
    $test->withoutMiddleware(VerifyWebhookSignature::class)
        ->postJson('/api/webhooks/admin', [
            'event' => 'assignment.changed',
            'payload' => ['user_id' => $sub],
        ])
        ->assertOk();
}

it('ends access for an old session cookie after the assignment webhook', function (string $driver) {
    config(['session.driver' => $driver]);
    fakeOidcLogin(['admin']);
    $login = $this->get('/auth/callback')->assertRedirect('/');
    $sessionCookie = $login->getCookie(config('session.cookie'), false);

    $this->withUnencryptedCookie(config('session.cookie'), $sessionCookie->getValue())
        ->get('/admin/roles')
        ->assertOk();
    newRequest();

    fireAssignmentChanged($this);
    newRequest();

    $this->withUnencryptedCookie(config('session.cookie'), $sessionCookie->getValue())
        ->get('/admin/roles')
        ->assertRedirect('/auth/redirect');
})->with(['database', 'file']);

it('ends access for an old remember cookie after the assignment webhook', function () {
    fakeOidcLogin(['admin']);
    $this->get('/auth/callback')->assertRedirect('/');
    newRequest();

    $user = User::where('oidc_sub', 'sub-123')->firstOrFail();
    $user->forceFill(['remember_token' => 'issued-before-revocation'])->save();
    // Users have no password column, so the cookie's hash segment is built the way the guard verifies it.
    $recaller = $user->id.'|issued-before-revocation|'.hash_hmac('sha256', '', config('app.key'));
    $recallerName = Auth::guard('web')->getRecallerName();

    fireAssignmentChanged($this);
    newRequest();

    $this->withCookie($recallerName, $recaller)
        ->get('/admin/roles')
        ->assertRedirect('/auth/redirect');

    $this->assertGuest();
});

it('clears stored claims, roles and the remember token on the assignment webhook', function () {
    fakeOidcLogin(['admin'], [['onderdeel_id' => 1, 'instrument_soort_id' => 2]]);
    $this->get('/auth/callback');
    newRequest();

    $user = User::where('oidc_sub', 'sub-123')->firstOrFail();
    $user->forceFill(['remember_token' => 'issued-before-revocation'])->save();

    fireAssignmentChanged($this);

    $user->refresh();
    expect($user->oidc_roles)->toBeNull()
        ->and($user->oidc_assignments)->toBeNull()
        ->and($user->getRoleNames())->toBeEmpty()
        ->and($user->remember_token)->not->toBe('issued-before-revocation')
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

it('sends an authenticated user without session roles through the provider instead of rebuilding them', function () {
    $user = User::factory()->create(['oidc_roles' => ['admin'], 'oidc_assignments' => []]);

    $this->actingAs($user)
        ->get('/admin/roles')
        ->assertRedirect('/auth/redirect');

    $this->assertGuest();
});

it('revokes a live session even when the session store was not cleared', function () {
    $user = User::factory()->create(['oidc_roles' => null, 'oidc_assignments' => null]);

    $this->actingAs($user)
        ->withSession(['roles' => ['admin'], 'assignments' => [], 'resolved_assignments' => []])
        ->get('/admin/roles')
        ->assertRedirect('/auth/redirect');

    $this->assertGuest();
});

it('lets a still-entitled user back in with one trip through the provider', function () {
    fakeOidcLogin(['admin']);
    $this->get('/auth/callback');
    newRequest();
    fireAssignmentChanged($this);
    newRequest();

    $this->get('/admin/roles')->assertRedirect('/auth/redirect');

    fakeOidcLogin(['admin']);
    $this->get('/auth/callback')->assertRedirect('/admin/roles');

    $this->get('/admin/roles')->assertOk();
});

it('does not loop a user whose claims carry no roles', function () {
    fakeOidcLogin([]);
    $this->get('/auth/callback')->assertRedirect('/');

    $this->get('/')->assertOk();
});
