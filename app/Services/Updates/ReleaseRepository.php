<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ReleaseRepository
{
    public function latest(bool $fresh = false): ?ReleaseInfo
    {
        if ($fresh) {
            Cache::forget($this->cacheKey());
        }

        $data = Cache::remember($this->cacheKey(), now()->addMinutes(5), function () {
            $response = $this->client()->get('releases/latest');
            if ($response->status() === 404) {
                return [];
            }
            if (! $response->successful()) {
                throw new RuntimeException("GitHub answered HTTP {$response->status()} for the latest release.");
            }

            return $response->json();
        });

        return $data ? $this->toInfo($data) : null;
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

    private function cacheKey(): string
    {
        return 'updates.latest-release.'.config('updates.repository');
    }
}
