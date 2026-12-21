<?php

namespace App\Services\Updates;

final readonly class ReleaseInfo
{
    public function __construct(
        public string $tag,
        public ?string $commit,
        public ?string $publishedAt,
        public ?string $notes = null,
        public ?string $url = null,
        public ?string $assetUrl = null,
        public ?string $digest = null,
    ) {}

    public function toArray(): array
    {
        return [
            'tag' => $this->tag,
            'commit' => $this->commit,
            'published_at' => $this->publishedAt,
            'notes' => $this->notes,
            'url' => $this->url,
        ];
    }
}
