<?php

use App\Models\AppUpdate;
use App\Models\User;
use App\Services\Updates\CurrentRelease;
use App\Services\Updates\ReleaseOrder;
use App\Support\PermissionMatrix;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/**
 * Builds the production layout in a temp dir: releases/r1 live, shared/.env, current -> releases/r1.
 * The fake web server answers /up/release with whatever `current` points to, unless $this->stuckOn is set.
 */
function updateLayout(object $test, string $installed = 'r1', string $commit = 'aaaaaaa'): string
{
    $root = sys_get_temp_dir().'/soli-update-'.uniqid();
    File::ensureDirectoryExists($root.'/releases/r1');
    File::ensureDirectoryExists($root.'/shared/storage/app/public');
    file_put_contents($root.'/shared/.env', "APP_KEY=test\n");
    file_put_contents($root.'/releases/r1/RELEASE.json', json_encode(['tag' => $installed, 'commit' => $commit]));
    symlink('releases/r1', $root.'/current');

    config([
        'updates.root' => $root,
        'updates.repository' => 'soli/test',
        'updates.health_timeout' => 0,
        'app.url' => 'https://muzitheek.test',
    ]);
    app()->instance(CurrentRelease::class, new CurrentRelease($root.'/releases/r1'));

    return $root;
}

function updatesUser(string $role): User
{
    $user = User::factory()->create(['oidc_roles' => [$role]]);
    $user->assignRole($role);
    test()->actingAs($user)->withSession(['roles' => [$role]]);

    return $user;
}

function releaseZip(string $tag, string $phpVersion = '8.4.0'): string
{
    $file = sys_get_temp_dir().'/soli-release-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE);
    $zip->addFromString('RELEASE.json', json_encode(['tag' => $tag, 'commit' => 'bbbbbbb']));
    $zip->addFromString('artisan', '<?php');
    $zip->addFromString('.php-version', $phpVersion."\n");
    $zip->addFromString('public/index.php', '<?php');
    $zip->addFromString('bootstrap/cache/.gitignore', '*');
    $zip->close();

    return $file;
}

function fakeGitHub(object $test, string $tag, string $zip, ?string $digest = null): void
{
    $release = [
        'tag_name' => $tag,
        'target_commitish' => 'bbbbbbb',
        'published_at' => '2026-12-20T12:00:00Z',
        'body' => '- Something',
        'html_url' => "https://github.com/soli/test/releases/{$tag}",
        'assets' => [[
            'name' => "muzitheek-{$tag}.zip",
            'browser_download_url' => "https://github.com/soli/test/releases/download/{$tag}/muzitheek-{$tag}.zip",
            'digest' => $digest ?? 'sha256:'.hash_file('sha256', $zip),
        ]],
    ];

    Http::fake(function ($request) use ($test, $release, $zip) {
        $url = $request->url();
        if (str_contains($url, 'api.github.com/repos/soli/test/releases')) {
            return Http::response($release);
        }
        if (str_contains($url, '/releases/download/')) {
            return Http::response(file_get_contents($zip));
        }
        if (str_contains($url, 'muzitheek.test/up/release')) {
            $served = $test->stuckOn ?? basename(readlink(config('updates.root').'/current'));

            return Http::response(['release' => $served]);
        }

        return Http::response('unexpected '.$url, 500);
    });
}

function fakeProcesses(array $failing = []): void
{
    Process::fake(function (PendingProcess $process) use ($failing) {
        $command = is_array($process->command) ? implode(' ', $process->command) : $process->command;
        foreach ($failing as $needle) {
            if (str_contains($command, $needle)) {
                return Process::result(errorOutput: "{$needle} broke", exitCode: 1);
            }
        }
        if (str_contains($command, 'PHP_VERSION')) {
            return Process::result('8.4.30');
        }
        if (isset($process->environment['DUMP_FILE'])) {
            file_put_contents($process->environment['DUMP_FILE'], 'dump');
        }

        return Process::result('ok');
    });
}

beforeEach(function () {
    PermissionMatrix::seedDefaults();
    $this->withoutVite();
    $this->stuckOn = null;
    Sleep::fake();
});

afterEach(function () {
    if ($root = config('updates.root')) {
        File::deleteDirectory($root);
    }
});

test('guests are redirected to the login page', function () {
    $this->get('/admin/updates')->assertRedirect('/auth/redirect');
});

test('non-admins get 403', function (string $role) {
    updatesUser($role);

    $this->get('/admin/updates')->assertForbidden();
    $this->post('/admin/updates')->assertForbidden();
    expect(AppUpdate::count())->toBe(0);
})->with(['muziekbeheer', 'dirigent', 'member']);

test('admin sees the installed and the latest release', function () {
    updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/updates')
            ->where('current.tag', 'r1')
            ->where('latest.tag', 'r2')
            ->where('cannotUpdateReason', null));
});

test('the page explains why an install outside the release layout cannot update', function () {
    config(['updates.root' => null]);
    Http::fake(['api.github.com/*' => Http::response([], 404)]);
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page
            ->where('current', null)
            ->where('latest', null)
            ->where('cannotUpdateReason', 'UPDATE_ROOT is not set.'));

    $this->post('/admin/updates')->assertSessionHasErrors('update');
    expect(AppUpdate::count())->toBe(0);
});

test('the button queues one update and refuses a second while it runs', function () {
    updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    $admin = updatesUser('admin');

    $this->post('/admin/updates')->assertSessionHasNoErrors();
    $this->post('/admin/updates')->assertSessionHasErrors('update');

    $update = AppUpdate::sole();
    expect($update->status)->toBe(AppUpdate::PENDING)
        ->and($update->from_release)->toBe('r1')
        ->and($update->to_release)->toBe('r2')
        ->and($update->requested_by)->toBe($admin->id)
        ->and($update->web_php_version)->toBe(PHP_VERSION);
});

test('the button refuses when the latest release is already installed', function () {
    updateLayout($this);
    fakeGitHub($this, 'r1', releaseZip('r1'));
    updatesUser('admin');

    $this->post('/admin/updates')->assertSessionHasErrors('update');
});

test('the scheduler installs a pending update and switches current', function () {
    $root = updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, '8.4.30');

    $this->artisan('app:update --pending')->assertSuccessful();

    $update = AppUpdate::sole();
    expect($update->status)->toBe(AppUpdate::COMPLETED)
        ->and(collect($update->steps)->pluck('status')->unique()->all())->toBe(['completed'])
        ->and(readlink($root.'/current'))->toBe('releases/r2')
        ->and(readlink($root.'/releases/r2/.env'))->toBe($root.'/shared/.env')
        ->and(readlink($root.'/releases/r2/storage'))->toBe($root.'/shared/storage')
        ->and(is_dir($root.'/releases/r1'))->toBeTrue()
        ->and(File::glob($root.'/releases/.*.zip'))->toBe([])
        ->and(File::glob($root.'/shared/storage/backups/pre-update-*.sql.gz'))->toHaveCount(1);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['php', 'artisan', 'migrate', '--force', '--no-interaction']
        && $p->path === $root.'/releases/r2');
});

test('a checksum mismatch stops before anything is unpacked', function () {
    $root = updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'), 'sha256:'.str_repeat('0', 64));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, null);

    $this->artisan('app:update --pending')->assertFailed();

    $update = AppUpdate::sole();
    expect($update->status)->toBe(AppUpdate::FAILED)
        ->and($update->error_message)->toContain('Checksum mismatch')
        ->and(collect($update->steps)->firstWhere('key', 'verify')['status'])->toBe('failed')
        ->and(readlink($root.'/current'))->toBe('releases/r1')
        ->and(is_dir($root.'/releases/r2'))->toBeFalse();
    Process::assertNothingRan();
});

test('a failing migration leaves the live release untouched', function () {
    $root = updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    fakeProcesses(failing: ['migrate']);
    AppUpdate::request('r2', 'r1', null, null);

    $this->artisan('app:update --pending')->assertFailed();

    expect(AppUpdate::sole()->status)->toBe(AppUpdate::FAILED)
        ->and(readlink($root.'/current'))->toBe('releases/r1')
        ->and(is_dir($root.'/releases/r2'))->toBeFalse();
});

test('a release that needs a newer PHP minor than the web server runs is refused', function () {
    $root = updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2', '8.5.0'));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, '8.4.30');

    $this->artisan('app:update --pending')->assertFailed();

    expect(AppUpdate::sole()->error_message)->toContain('needs PHP 8.5')
        ->and(readlink($root.'/current'))->toBe('releases/r1');
});

test('a newer patch pin than the server runs is accepted', function () {
    updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2', '8.4.99'));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, '8.4.1');

    $this->artisan('app:update --pending')->assertSuccessful();
});

test('a failed health check rolls back to the previous release', function () {
    $root = updateLayout($this);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, null);
    $this->stuckOn = 'r1';

    $this->artisan('app:update --pending')->assertFailed();

    $update = AppUpdate::sole();
    expect($update->status)->toBe(AppUpdate::ROLLED_BACK)
        ->and($update->log)->toContain('Rolled back: current → releases/r1')
        ->and($update->log)->toContain('Migrations were not reverted')
        ->and(readlink($root.'/current'))->toBe('releases/r1');
});

test('an update that stopped making progress is marked failed', function () {
    updateLayout($this);
    Http::fake();
    $update = AppUpdate::request('r2', 'r1', null, null);
    $update->forceFill(['status' => AppUpdate::RUNNING])->save();
    AppUpdate::whereKey($update->id)->update(['updated_at' => now()->subHour()]);

    $this->artisan('app:update --pending')->assertSuccessful();

    expect($update->fresh()->status)->toBe(AppUpdate::FAILED);
});

test('old releases beyond the retention are removed, the previous one is kept', function () {
    $root = updateLayout($this);
    foreach (['r0a', 'r0b', 'r0c'] as $i => $old) {
        File::ensureDirectoryExists($root.'/releases/'.$old);
        touch($root.'/releases/'.$old, time() - 1000 + $i);
    }
    touch($root.'/releases/r1', time() - 5000);
    fakeGitHub($this, 'r2', releaseZip('r2'));
    fakeProcesses();
    AppUpdate::request('r2', 'r1', null, null);

    $this->artisan('app:update --pending')->assertSuccessful();

    $left = collect(File::directories($root.'/releases'))->map(fn ($d) => basename($d))->sort()->values()->all();
    expect($left)->toBe(['r0c', 'r1', 'r2']);
});

test('the release endpoint reports the installed tag', function () {
    updateLayout($this);

    $this->getJson('/up/release')->assertExactJson(['release' => 'r1']);
});

function githubRelease(string $tag, string $commit = 'bbbbbbb', array $extra = []): array
{
    return [
        'tag_name' => $tag,
        'target_commitish' => $commit,
        'published_at' => '2026-12-20T12:00:00Z',
        'body' => '- Something',
        'html_url' => "https://github.com/soli/test/releases/{$tag}",
        'assets' => [],
        ...$extra,
    ];
}

/** Answers the GitHub API: $latest for releases/latest, $list for the release list, $compare as the compare status. */
function fakeGitHubApi(?array $latest, array $list = [], ?string $compare = null): void
{
    Http::fake(function ($request) use ($latest, $list, $compare) {
        $url = $request->url();
        if (str_contains($url, '/releases/latest')) {
            return $latest ? Http::response($latest) : Http::response([], 404);
        }
        if (str_contains($url, '/compare/')) {
            return $compare ? Http::response(['status' => $compare]) : Http::response([], 404);
        }
        if (str_contains($url, 'api.github.com/repos/soli/test/releases')) {
            return Http::response($list);
        }

        return Http::response('unexpected '.$url, 500);
    });
}

test('tags of the same kind are ordered, tags of different kinds are not', function () {
    expect(ReleaseOrder::compareTags('nightly.10', 'nightly.9'))->toBe(1)
        ->and(ReleaseOrder::compareTags('nightly.600', 'r599'))->toBe(1)
        ->and(ReleaseOrder::compareTags('v1.10.0', 'v1.9.3'))->toBe(1)
        ->and(ReleaseOrder::compareTags('v1.2.0', 'v1.2.0'))->toBe(0)
        ->and(ReleaseOrder::compareTags('v1.2.0', 'nightly.10'))->toBeNull();
});

test('an older stable release than the installed one is not offered', function () {
    updateLayout($this, 'v1.2.0');
    fakeGitHubApi(githubRelease('v1.1.0'));
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page
            ->where('latest.tag', 'v1.1.0')
            ->where('updateAvailable', false)
            ->where('channel', 'stable'));
    $this->post('/admin/updates')->assertSessionHasErrors('update');
    expect(AppUpdate::count())->toBe(0);
});

test('a newer stable release is offered', function () {
    updateLayout($this, 'v1.2.0');
    fakeGitHubApi(githubRelease('v1.10.0'));
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page->where('updateAvailable', true));
});

test('the nightly channel offers the highest build and ignores stable releases and drafts', function () {
    config(['updates.channel' => 'nightly']);
    updateLayout($this, 'nightly.10');
    fakeGitHubApi(githubRelease('v1.0.0'), [
        githubRelease('nightly.13', extra: ['draft' => true]),
        githubRelease('v1.0.0'),
        githubRelease('nightly.11'),
        githubRelease('nightly.12'),
    ]);
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page
            ->where('channel', 'nightly')
            ->where('latest.tag', 'nightly.12')
            ->where('updateAvailable', true));
});

test('after a channel switch GitHub decides by commit whether the release is newer', function (string $status, bool $available) {
    updateLayout($this, 'nightly.10', 'aaaaaaa');
    fakeGitHubApi(githubRelease('v1.0.0', 'bbbbbbb'), compare: $status);
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page->where('updateAvailable', $available));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'compare/aaaaaaa...bbbbbbb'));
})->with([
    'stable release is ahead' => ['ahead', true],
    'stable release is behind' => ['behind', false],
    'same commit' => ['identical', false],
]);

test('an unknown channel is reported on the page', function () {
    config(['updates.channel' => 'beta']);
    updateLayout($this);
    fakeGitHubApi(githubRelease('r2'));
    updatesUser('admin');

    $this->get('/admin/updates')
        ->assertInertia(fn ($page) => $page
            ->where('latest', null)
            ->where('updateAvailable', false)
            ->where('latestError', 'UPDATE_CHANNEL must be stable or nightly, not "beta".'));
});

test('the command does not install an older release unless the tag is given', function () {
    updateLayout($this, 'v1.2.0');
    fakeGitHubApi(githubRelease('v1.1.0'));

    $this->artisan('app:update')->assertSuccessful();
    expect(AppUpdate::count())->toBe(0);

    fakeProcesses();
    $this->artisan('app:update --tag=v1.1.0');
    expect(AppUpdate::sole()->to_release)->toBe('v1.1.0');
});
