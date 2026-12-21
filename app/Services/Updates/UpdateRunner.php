<?php

namespace App\Services\Updates;

use App\Models\AppUpdate;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Installs a GitHub release next to the live one and switches the `current` symlink to it.
 *
 * Layout under config('updates.root'): releases/<tag>/, shared/.env, shared/storage/ and
 * the symlink current -> releases/<tag>. The web root points at current/public.
 * Runs from the CLI only; the old release keeps serving until the symlink flips.
 */
class UpdateRunner
{
    private AppUpdate $update;

    private string $root;

    private ?string $previousTarget = null;

    private bool $activated = false;

    private ?string $backupFile = null;

    public function __construct(
        private ReleaseRepository $releases,
        private CurrentRelease $current,
    ) {}

    public function run(AppUpdate $update): void
    {
        $this->update = $update;
        $this->root = rtrim((string) config('updates.root'), '/');

        try {
            $release = $this->step('preflight', fn () => $this->preflight());
            $zip = $this->step('download', fn () => $this->download($release));
            $this->step('verify', fn () => $this->verify($release, $zip));
            $dir = $this->step('extract', fn () => $this->extract($release, $zip));
            $this->step('php', fn () => $this->checkPhp($dir));
            $this->step('backup', fn () => $this->backup());
            $this->step('migrate', fn () => $this->artisan($dir, ['migrate', '--force', '--no-interaction'], 900));
            $this->step('cache', fn () => $this->warmCaches($dir));
            $this->step('activate', fn () => $this->activate($release));
            $this->step('health', fn () => $this->waitForRelease($release->tag));
            $this->step('cleanup', fn () => $this->cleanup($dir, $zip));

            $this->update->appendLog("Release {$release->tag} is live.");
            $this->update->finish(AppUpdate::COMPLETED);
        } catch (Throwable $e) {
            $this->fail($e);
        }
    }

    /** @template T  @param callable(): T $work  @return T */
    private function step(string $key, callable $work): mixed
    {
        $this->update->markStep($key, 'running');
        try {
            $result = $work();
        } catch (Throwable $e) {
            $this->update->markStep($key, 'failed');
            throw $e;
        }
        $this->update->markStep($key, 'completed');

        return $result;
    }

    private function preflight(): ReleaseInfo
    {
        if ($reason = $this->current->cannotUpdateReason()) {
            throw new RuntimeException("This install cannot update itself: {$reason}");
        }

        $release = $this->releases->find($this->update->to_release);
        if (! $release->assetUrl) {
            throw new RuntimeException("Release {$release->tag} has no zip asset.");
        }

        $live = basename((string) readlink($this->root.'/current'));
        if ($live === $release->tag) {
            throw new RuntimeException("Release {$release->tag} is already live.");
        }

        $free = @disk_free_space($this->root);
        if ($free !== false && $free < 300 * 1024 * 1024) {
            throw new RuntimeException('Less than 300 MB disk space left.');
        }

        $this->update->appendLog("Updating {$live} → {$release->tag}.");

        return $release;
    }

    private function download(ReleaseInfo $release): string
    {
        $zip = $this->root.'/releases/.'.$release->tag.'.zip';
        File::delete($zip);

        $this->update->appendLog("Downloading {$release->assetUrl}");
        $response = Http::timeout(600)->withOptions(['sink' => $zip])->get($release->assetUrl);
        if (! $response->successful()) {
            File::delete($zip);
            throw new RuntimeException("Download failed with HTTP {$response->status()}.");
        }

        $this->update->appendLog(sprintf('Downloaded %.1f MB.', filesize($zip) / 1048576));

        return $zip;
    }

    private function verify(ReleaseInfo $release, string $zip): void
    {
        if (! $release->digest || ! str_starts_with($release->digest, 'sha256:')) {
            throw new RuntimeException('GitHub gives no SHA-256 digest for this asset; refusing an unverified zip.');
        }

        $expected = substr($release->digest, 7);
        $actual = hash_file('sha256', $zip);
        if (! hash_equals($expected, $actual)) {
            throw new RuntimeException("Checksum mismatch: expected {$expected}, got {$actual}.");
        }

        $this->update->appendLog("SHA-256 {$actual} matches.");
    }

    private function extract(ReleaseInfo $release, string $zipFile): string
    {
        $dir = $this->root.'/releases/'.$release->tag;
        $partial = $this->root.'/releases/.'.$release->tag.'.partial';
        File::deleteDirectory($partial);
        // A directory left by an earlier failed attempt; the live one was ruled out in preflight.
        File::deleteDirectory($dir);

        $zip = new ZipArchive;
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('The zip cannot be opened.');
        }
        $ok = $zip->extractTo($partial);
        $zip->close();
        if (! $ok) {
            File::deleteDirectory($partial);
            throw new RuntimeException('Extracting the zip failed.');
        }

        $meta = json_decode((string) @file_get_contents($partial.'/RELEASE.json'), true);
        if (($meta['tag'] ?? null) !== $release->tag || ! is_file($partial.'/artisan')) {
            File::deleteDirectory($partial);
            throw new RuntimeException('The zip does not contain release '.$release->tag.'.');
        }

        rename($partial, $dir);

        symlink($this->root.'/shared/.env', $dir.'/.env');
        File::deleteDirectory($dir.'/storage');
        symlink($this->root.'/shared/storage', $dir.'/storage');
        File::ensureDirectoryExists($dir.'/bootstrap/cache');
        if (! file_exists($dir.'/public/storage')) {
            symlink('../storage/app/public', $dir.'/public/storage');
        }

        $this->update->appendLog("Extracted to releases/{$release->tag}.");

        return $dir;
    }

    /**
     * Compares major.minor only: on shared hosting the patch level is the host's to choose,
     * and a patch pin would block every update until the host catches up.
     */
    private function checkPhp(string $dir): void
    {
        $pin = trim((string) @file_get_contents($dir.'/.php-version'));
        if ($pin === '') {
            $this->update->appendLog('No .php-version in the release; skipping the PHP check.');

            return;
        }

        $required = implode('.', array_slice(explode('.', $pin), 0, 2));
        $versions = array_filter([
            'cli' => $this->cliPhpVersion($dir),
            'web' => $this->update->web_php_version,
        ]);

        foreach ($versions as $sapi => $version) {
            $minor = implode('.', array_slice(explode('.', $version), 0, 2));
            if (version_compare($minor, $required, '<')) {
                throw new RuntimeException("The release needs PHP {$required}, but {$sapi} runs {$version}.");
            }
        }

        $this->update->appendLog("PHP {$required} required; ".collect($versions)->map(fn ($v, $k) => "{$k} {$v}")->join(', ').'.');
    }

    private function cliPhpVersion(string $dir): string
    {
        $result = Process::path($dir)->run([config('updates.php_binary'), '-r', 'echo PHP_VERSION;']);
        if (! $result->successful()) {
            throw new RuntimeException('Cannot run '.config('updates.php_binary').': '.$result->errorOutput());
        }

        return trim($result->output());
    }

    private function backup(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->update->appendLog("No backup: driver {$connection['driver']} is not MySQL.");

            return;
        }

        $dir = $this->root.'/shared/storage/backups';
        File::ensureDirectoryExists($dir);
        $file = $dir.'/pre-update-'.now()->format('Ymd-His').'.sql.gz';

        $result = Process::timeout(900)
            ->env([
                'MYSQL_PWD' => (string) $connection['password'],
                'DUMP_BIN' => config('updates.mysqldump_binary'),
                'DUMP_HOST' => $connection['host'] ?: '127.0.0.1',
                'DUMP_PORT' => (string) ($connection['port'] ?: 3306),
                'DUMP_USER' => $connection['username'],
                'DUMP_DB' => $connection['database'],
                'DUMP_FILE' => $file,
            ])
            ->run(['bash', '-c', 'set -o pipefail; "$DUMP_BIN" --single-transaction --no-tablespaces -h"$DUMP_HOST" -P"$DUMP_PORT" -u"$DUMP_USER" "$DUMP_DB" | gzip > "$DUMP_FILE"']);

        if (! $result->successful()) {
            File::delete($file);
            throw new RuntimeException('Database backup failed: '.trim($result->errorOutput()));
        }

        $this->backupFile = $file;
        $this->update->appendLog(sprintf('Backup %s (%.1f MB).', basename($file), filesize($file) / 1048576));

        collect(File::glob($dir.'/pre-update-*.sql.gz'))
            ->sortDesc()
            ->slice(config('updates.keep_backups'))
            ->each(fn (string $old) => File::delete($old));
    }

    /** Each release has its own fixed path, so caches can be warmed before it goes live. */
    private function warmCaches(string $dir): void
    {
        foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
            $this->artisan($dir, [$command]);
        }
    }

    private function activate(ReleaseInfo $release): void
    {
        $link = $this->root.'/current';
        $this->previousTarget = readlink($link) ?: null;

        $this->swapLink('releases/'.$release->tag);
        $this->activated = true;
        $this->update->appendLog("current → releases/{$release->tag} (was {$this->previousTarget}).");

        $dir = $this->root.'/releases/'.$release->tag;
        $this->artisan($dir, ['cache:clear']);
        $this->artisan($dir, ['queue:restart']);
    }

    private function swapLink(string $target): void
    {
        $tmp = $this->root.'/current.tmp';
        @unlink($tmp);
        if (! symlink($target, $tmp) || ! rename($tmp, $this->root.'/current')) {
            throw new RuntimeException("Could not point current at {$target}.");
        }
    }

    /** Polls until the web server serves $tag; opcache and the realpath cache can lag the swap. */
    private function waitForRelease(string $tag): void
    {
        $url = rtrim(config('updates.health_url') ?: config('app.url'), '/').'/up/release';
        $deadline = time() + config('updates.health_timeout');
        $last = 'no answer';

        do {
            try {
                $response = Http::timeout(10)->withHeaders(['Cache-Control' => 'no-cache'])->get($url, ['t' => microtime(true)]);
                $served = $response->json('release');
                if ($response->successful() && $served === $tag) {
                    $this->update->appendLog("{$url} serves {$tag}.");

                    return;
                }
                $last = $response->successful() ? 'still serving '.($served ?? 'an unknown release') : "HTTP {$response->status()}";
            } catch (Throwable $e) {
                $last = $e->getMessage();
            }
            $this->update->appendLog("Waiting for {$tag}: {$last}");
            Sleep::for(5)->seconds();
        } while (time() < $deadline);

        throw new RuntimeException("The site did not serve {$tag} within ".config('updates.health_timeout')."s ({$last}).");
    }

    private function cleanup(string $liveDir, string $zip): void
    {
        File::delete($zip);

        $keep = [realpath($liveDir)];
        if ($this->previousTarget) {
            $keep[] = realpath($this->root.'/'.$this->previousTarget);
        }

        collect(File::directories($this->root.'/releases'))
            ->reject(fn (string $dir) => str_starts_with(basename($dir), '.'))
            ->sortByDesc(fn (string $dir) => filemtime($dir))
            ->slice(config('updates.keep_releases'))
            ->reject(fn (string $dir) => in_array(realpath($dir), $keep, true))
            ->each(function (string $dir) {
                File::deleteDirectory($dir);
                $this->update->appendLog('Removed old release '.basename($dir).'.');
            });
    }

    private function fail(Throwable $e): void
    {
        $this->update->appendLog('ERROR: '.$e->getMessage());
        $tag = $this->update->to_release;

        if (! $this->activated) {
            if ($this->root !== '' && is_link($this->root.'/current')) {
                File::deleteDirectory($this->root.'/releases/.'.$tag.'.partial');
                File::delete($this->root.'/releases/.'.$tag.'.zip');
                if (basename((string) readlink($this->root.'/current')) !== $tag) {
                    File::deleteDirectory($this->root.'/releases/'.$tag);
                }
            }
            $this->update->appendLog('The live release was not touched.');
            $this->update->finish(AppUpdate::FAILED, $e->getMessage());

            return;
        }

        $migrations = 'Migrations were not reverted. Backup: '.($this->backupFile ? basename($this->backupFile) : 'none').'.';
        try {
            $this->swapLink($this->previousTarget);
            $this->update->appendLog("Rolled back: current → {$this->previousTarget}.");
            $this->artisan($this->root.'/'.$this->previousTarget, ['cache:clear']);
            $this->waitForRelease(basename($this->previousTarget));
            $this->update->appendLog($migrations);
            $this->update->finish(AppUpdate::ROLLED_BACK, $e->getMessage());
        } catch (Throwable $rollback) {
            $this->update->appendLog('ROLLBACK FAILED: '.$rollback->getMessage());
            $this->update->appendLog($migrations);
            $this->update->finish(AppUpdate::FAILED, $e->getMessage().' Rollback failed: '.$rollback->getMessage());
        }
    }

    private function artisan(string $dir, array $arguments, int $timeout = 300): void
    {
        $result = Process::path($dir)->timeout($timeout)->run([config('updates.php_binary'), 'artisan', ...$arguments]);
        $output = trim($result->output()."\n".$result->errorOutput());
        $this->update->appendLog('artisan '.implode(' ', $arguments).($output !== '' ? "\n".$output : ''));

        if (! $result->successful()) {
            throw new RuntimeException('artisan '.implode(' ', $arguments)." failed (exit {$result->exitCode()}).");
        }
    }
}
