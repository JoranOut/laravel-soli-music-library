<?php

namespace App\Console\Commands;

use App\Models\AppUpdate;
use App\Services\Updates\CurrentRelease;
use App\Services\Updates\ReleaseOrder;
use App\Services\Updates\ReleaseRepository;
use App\Services\Updates\UpdateRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AppUpdateCommand extends Command
{
    protected $signature = 'app:update
        {--pending : Run the oldest update requested from the update page}
        {--tag= : Install this release instead of the newest of the channel, also an older one}';

    protected $description = 'Install a GitHub release and switch the live site to it';

    public function handle(ReleaseRepository $releases, CurrentRelease $current, ReleaseOrder $order, UpdateRunner $runner): int
    {
        $this->failStaleUpdates();

        $lock = Cache::lock('app-update', 3600);
        if (! $lock->get()) {
            $this->warn('Another update is running.');

            return self::SUCCESS;
        }

        try {
            $update = $this->option('pending')
                ? AppUpdate::where('status', AppUpdate::PENDING)->oldest()->first()
                : $this->requestFromCli($releases, $current, $order);

            if (! $update) {
                return self::SUCCESS;
            }
            if (! $update->claim()) {
                $this->warn("Update #{$update->id} was claimed by another process.");

                return self::SUCCESS;
            }

            $this->info("Installing {$update->to_release} (update #{$update->id})…");
            $runner->run($update);
            $update->refresh();
            $this->line((string) $update->log);

            return $update->status === AppUpdate::COMPLETED ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function requestFromCli(ReleaseRepository $releases, CurrentRelease $current, ReleaseOrder $order): ?AppUpdate
    {
        if ($tag = $this->option('tag')) {
            if ($tag === $current->tag()) {
                $this->info("{$tag} is already installed.");

                return null;
            }

            return AppUpdate::request($tag, $current->tag(), null, null);
        }

        $latest = $releases->latest(fresh: true);
        if (! $latest) {
            $this->error("No {$releases->channel()} release found on GitHub.");

            return null;
        }
        if (! $order->isNewer($latest, $current->info())) {
            $this->info("The newest {$releases->channel()} release, {$latest->tag}, is not newer than the installed one. Use --tag to install it anyway.");

            return null;
        }

        return AppUpdate::request($latest->tag, $current->tag(), null, null);
    }

    /** An update whose process died (killed, server restart) would otherwise block the page forever. */
    private function failStaleUpdates(): void
    {
        AppUpdate::where('status', AppUpdate::RUNNING)
            ->where('updated_at', '<', now()->subMinutes(config('updates.stale_after_minutes')))
            ->get()
            ->each(function (AppUpdate $update) {
                $update->appendLog('Stopped: no progress for '.config('updates.stale_after_minutes').' minutes. Check which release `current` points to.');
                $update->finish(AppUpdate::FAILED, 'The update process stopped without finishing.');
            });
    }
}
