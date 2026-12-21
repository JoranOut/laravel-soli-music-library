<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One request to install a release, and the live progress of that install.
 * The update page polls this row, so every step and log line is saved as it happens.
 */
class AppUpdate extends Model
{
    public const STEPS = [
        'preflight',
        'download',
        'verify',
        'extract',
        'php',
        'backup',
        'migrate',
        'cache',
        'activate',
        'health',
        'cleanup',
    ];

    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const ROLLED_BACK = 'rolled_back';

    protected $fillable = [
        'requested_by',
        'status',
        'from_release',
        'to_release',
        'web_php_version',
        'steps',
        'log',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public static function request(string $toRelease, ?string $fromRelease, ?int $userId, ?string $webPhpVersion): self
    {
        return self::create([
            'requested_by' => $userId,
            'status' => self::PENDING,
            'from_release' => $fromRelease,
            'to_release' => $toRelease,
            'web_php_version' => $webPhpVersion,
            'steps' => array_map(fn (string $key) => [
                'key' => $key,
                'status' => 'pending',
                'started_at' => null,
                'finished_at' => null,
            ], self::STEPS),
        ]);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::PENDING, self::RUNNING], true);
    }

    /** Atomically moves a pending update to running; false when another process got it first. */
    public function claim(): bool
    {
        $claimed = self::whereKey($this->id)
            ->where('status', self::PENDING)
            ->update(['status' => self::RUNNING, 'started_at' => now(), 'updated_at' => now()]);

        if ($claimed) {
            $this->refresh();
        }

        return $claimed === 1;
    }

    public function markStep(string $key, string $status): void
    {
        $this->steps = array_map(function (array $step) use ($key, $status) {
            if ($step['key'] !== $key) {
                return $step;
            }
            $step['status'] = $status;
            if ($status === 'running') {
                $step['started_at'] = now()->toIso8601String();
            } else {
                $step['finished_at'] = now()->toIso8601String();
            }

            return $step;
        }, $this->steps);
        $this->save();
    }

    public function appendLog(string $line): void
    {
        $this->log = ltrim(($this->log ?? '')."\n".'['.now()->format('H:i:s').'] '.rtrim($line), "\n");
        $this->save();
    }

    public function finish(string $status, ?string $error = null): void
    {
        $this->status = $status;
        $this->error_message = $error;
        $this->finished_at = now();
        $this->save();
    }
}
