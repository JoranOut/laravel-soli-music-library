<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppUpdate;
use App\Services\Updates\CurrentRelease;
use App\Services\Updates\ReleaseOrder;
use App\Services\Updates\ReleaseRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AppUpdateController extends Controller
{
    public function index(Request $request, CurrentRelease $current, ReleaseRepository $releases, ReleaseOrder $order): Response
    {
        $latest = null;
        $latestError = null;
        $available = false;
        try {
            $latest = $releases->latest(fresh: $request->boolean('refresh'));
            $available = $latest && $order->isNewer($latest, $current->info());
        } catch (Throwable $e) {
            $latestError = $e->getMessage();
        }

        $updates = AppUpdate::with('requester:id,name')->latest('id')->limit(10)->get();

        return Inertia::render('admin/updates', [
            'current' => $current->info()?->toArray(),
            'latest' => $latest?->toArray(),
            'updateAvailable' => $available,
            'channel' => config('updates.channel') ?: 'stable',
            'latestError' => $latestError,
            'cannotUpdateReason' => $current->cannotUpdateReason(),
            'phpVersion' => PHP_VERSION,
            'update' => $updates->first(),
            'history' => $updates->skip(1)->values()->map->only(['id', 'status', 'from_release', 'to_release', 'started_at', 'finished_at', 'error_message']),
        ]);
    }

    public function store(Request $request, CurrentRelease $current, ReleaseRepository $releases, ReleaseOrder $order): RedirectResponse
    {
        if ($reason = $current->cannotUpdateReason()) {
            return back()->withErrors(['update' => $reason]);
        }
        if (AppUpdate::whereIn('status', [AppUpdate::PENDING, AppUpdate::RUNNING])->exists()) {
            return back()->withErrors(['update' => __('An update is already in progress.')]);
        }

        try {
            $latest = $releases->latest(fresh: true);
            $available = $latest && $order->isNewer($latest, $current->info());
        } catch (Throwable $e) {
            return back()->withErrors(['update' => $e->getMessage()]);
        }
        if (! $available) {
            return back()->withErrors(['update' => __('There is no newer release.')]);
        }

        AppUpdate::request($latest->tag, $current->tag(), $request->user()->id, PHP_VERSION);
        $this->startInBackground();

        return back();
    }

    /**
     * Starts the update right away where the host allows it; otherwise the
     * scheduler picks it up within a minute. The page says which happened.
     */
    private function startInBackground(): void
    {
        if (! config('updates.start_immediately')) {
            return;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (! function_exists('exec') || in_array('exec', $disabled, true)) {
            return;
        }

        $command = sprintf(
            'cd %s && nohup %s artisan app:update --pending > /dev/null 2>&1 &',
            escapeshellarg(base_path()),
            escapeshellarg(config('updates.php_binary')),
        );
        @exec($command);
    }
}
