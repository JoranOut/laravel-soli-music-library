<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ReleaseRepository
{
    /** The newest release of the configured channel. */
    public function latest(bool $fresh = false): ?ReleaseInfo
    {
        $channel = $this->channel();
        if ($fresh) {
            Cache::forget($this->cacheKey($channel));
        }

        $data = Cache::remember($this->cacheKey($channel), now()->addMinutes(5), fn () => $channel === 'nightly'
            ? $this->fetchLatestBuild()
            : $this->fetchLatestStable());

        return $data ? $this->toInfo($data) : null;
    }

    public function channel(): string
    {
        $channel = config('updates.channel') ?: 'stable';
        if (! in_array($channel, ['stable', 'nightly'], true)) {
            throw new RuntimeException("UPDATE_CHANNEL must be stable or nightly, not \"{$channel}\".");
        }

        return $channel;
    }

    /** Whether $head comes after $base on GitHub, i.e. $head contains $base and more. */
    public function commitIsAhead(string $base, string $head): bool
    {
        return Cache::remember("updates.compare.{$base}.{$head}", now()->addDay(), function () use ($base, $head) {
            $response = $this->client()->get('compare/'.rawurlencode($base).'...'.rawurlencode($head));
            if (! $response->successful()) {
                throw new RuntimeException("GitHub answered HTTP {$response->status()} comparing {$base} with {$head}.");
            }

            return $response->json('status') === 'ahead';
        });
    }

    /** GitHub's latest release skips pre-releases, so on this channel it is the newest stable release. */
    private function fetchLatestStable(): array
    {
        $response = $this->client()->get('releases/latest');
        if ($response->status() === 404) {
            return [];
        }
        if (! $response->successful()) {
            throw new RuntimeException("GitHub answered HTTP {$response->status()} for the latest release.");
        }

        return $response->json();
    }

    private function fetchLatestBuild(): array
    {
        $response = $this->client()->get('releases', ['per_page' => 100]);
        if (! $response->successful()) {
            throw new RuntimeException("GitHub answered HTTP {$response->status()} for the release list.");
        }

        return collect($response->json())
            ->filter(fn (array $r) => empty($r['draft']) && ReleaseOrder::isBuild($r['tag_name'] ?? ''))
            ->sort(fn (array $a, array $b) => ReleaseOrder::compareTags($b['tag_name'], $a['tag_name']))
            ->first() ?? [];
    }

    public function find(string $tag): ReleaseInfo
    {
        $response = $this->client()->get('releases/tags/'.rawurlencode($tag));
        if (! $response->successful()) {
            throw new RuntimeException("Release {$tag} not found on GitHub (HTTP {$response->status()}).");
        }

        return $this->toInfo($response->json());
    }

    private function toInfo(array $data): ReleaseInfo
    {
        $asset = collect($data['assets'] ?? [])->first(fn (array $a) => str_ends_with($a['name'], '.zip'));

        return new ReleaseInfo(
            tag: $data['tag_name'],
            commit: $data['target_commitish'] ?? null,
            publishedAt: $data['published_at'] ?? null,
            notes: $data['body'] ?? null,
            url: $data['html_url'] ?? null,
            assetUrl: $asset['browser_download_url'] ?? null,
            digest: $asset['digest'] ?? null,
        );
    }

    private function client(): PendingRequest
    {
        $request = Http::baseUrl('https://api.github.com/repos/'.config('updates.repository').'/')
            ->acceptJson()
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(15);

        $token = config('updates.github_token');

        return $token ? $request->withToken($token) : $request;
    }

    private function cacheKey(string $channel): string
    {
        return 'updates.latest-release.'.config('updates.repository').'.'.$channel;
    }
}
