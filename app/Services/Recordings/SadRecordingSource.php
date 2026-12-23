<?php

namespace App\Services\Recordings;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/**
 * Lists the concert recordings in the Apache directory listings of the old
 * SAD site: {base}/{orchestra}/{yyyymmdd code place}/{nn title}.mp3.
 */
class SadRecordingSource
{
    public function __construct(private string $baseUrl)
    {
        $this->baseUrl = rtrim($baseUrl, '/').'/';
    }

    /**
     * @return list<array{dir: string, folder: string, url: string, recorded_on: string|null, occasion: string|null, track_number: int|null, bundle: int|null, song: int|null, title: string, filename: string}>
     */
    public function recordings(string $orchestraDir): array
    {
        $recordings = [];
        foreach ($this->entries($orchestraDir.'/') as $folder) {
            if (! str_ends_with($folder, '/')) {
                continue;
            }
            $folder = rtrim($folder, '/');
            foreach ($this->entries("{$orchestraDir}/{$folder}/") as $file) {
                if (! preg_match('/\.mp3$/i', $file)) {
                    continue;
                }
                $recordings[] = [
                    'dir' => $orchestraDir,
                    'folder' => $folder,
                    'url' => $this->url("{$orchestraDir}/{$folder}/{$file}"),
                    'filename' => $file,
                    ...self::parseFolder($folder),
                    ...self::parseFilename($file),
                ];
            }
        }

        return $recordings;
    }

    /** @return array{recorded_on: string|null, occasion: string|null} */
    public static function parseFolder(string $folder): array
    {
        if (! preg_match('/^(\d{8})\s*(.*)$/', $folder, $m)) {
            return ['recorded_on' => null, 'occasion' => trim($folder) ?: null];
        }
        $date = CarbonImmutable::createFromFormat('!Ymd', $m[1]);
        $occasion = preg_replace('/^(HA|BB)\s+/', '', trim($m[2]));

        return [
            'recorded_on' => $date && $date->format('Ymd') === $m[1] ? $date->toDateString() : null,
            'occasion' => $occasion !== '' ? $occasion : null,
        ];
    }

    /** @return array{track_number: int|null, bundle: int|null, song: int|null, title: string} */
    public static function parseFilename(string $file): array
    {
        $name = trim(preg_replace('/\.mp3$/i', '', $file));
        // "06-7-7 Ere zij God": track 6, song 7 from the bundle "7 Kerstliederen".
        if (preg_match('/^(\d+)((?:\s*-\s*\d+)*)[\s\-_.]+(.+)$/', $name, $m)) {
            preg_match_all('/\d+/', $m[2], $hymn);
            $hymn = count($hymn[0]) === 2 ? array_map('intval', $hymn[0]) : [null, null];

            return ['track_number' => (int) $m[1], 'bundle' => $hymn[0], 'song' => $hymn[1], 'title' => trim(preg_replace('/\s*\(alweer\)\s*$/i', '', $m[3]))];
        }

        return ['track_number' => null, 'bundle' => null, 'song' => null, 'title' => $name];
    }

    public function download(string $url, string $target): void
    {
        Http::timeout(600)->retry(3, 2000)->sink($target)->get($url)->throw();
    }

    /** @return list<string> decoded names, folders end in "/" */
    private function entries(string $path): array
    {
        $html = Http::timeout(60)->retry(3, 2000)->get($this->url($path))->throw()->body();
        preg_match_all('/<a href="([^"?\/][^"]*)"/', $html, $m);

        return array_values(array_unique(array_map('rawurldecode', $m[1])));
    }

    private function url(string $path): string
    {
        return $this->baseUrl.implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
