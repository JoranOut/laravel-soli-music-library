<?php

namespace App\Services\Updates;

/**
 * Reads RELEASE.json, which the release workflow writes into every zip.
 * A checkout without it (local, the old VPS) is not a release and cannot update itself.
 */
class CurrentRelease
{
    public function __construct(private ?string $basePath = null) {}

    public function info(): ?ReleaseInfo
    {
        $file = ($this->basePath ?? base_path()).'/RELEASE.json';
        if (! is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data) || empty($data['tag'])) {
            return null;
        }

        return new ReleaseInfo($data['tag'], $data['commit'] ?? null, $data['built_at'] ?? null);
    }

    public function tag(): ?string
    {
        return $this->info()?->tag;
    }

    /** Null when this install can update itself, otherwise why not. */
    public function cannotUpdateReason(): ?string
    {
        $root = config('updates.root');
        if (! $root) {
            return 'UPDATE_ROOT is not set.';
        }
        if (! is_link($root.'/current')) {
            return "{$root}/current is not a symlink.";
        }
        $releases = realpath($root.'/releases');
        $base = realpath($this->basePath ?? base_path());
        if (! $releases || ! $base || dirname($base) !== $releases) {
            return "The app does not run from {$root}/releases.";
        }
        if (! is_file($root.'/shared/.env')) {
            return "{$root}/shared/.env is missing.";
        }

        return null;
    }
}
