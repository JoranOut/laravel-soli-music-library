<?php

namespace App\Console\Commands;

use App\Models\Orchestra;
use App\Models\Piece;
use App\Models\Recording;
use App\Services\Recordings\RecordingMatcher;
use App\Services\Recordings\SadRecordingSource;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps one concert per piece: the newest one that has it. A piece recorded
 * in parts at that concert keeps every part. A carol bundle keeps the newest
 * take of each song instead. Tracks that match no piece are skipped.
 */
class ImportRecordingsCommand extends Command
{
    protected $signature = 'music:import-recordings
        {--source=https://sad.soli.nl/opnamen/ : Base URL of the recordings listing}
        {--dry-run : Report the matches without downloading or writing}';

    protected $description = 'Download the newest concert recording of each piece from the old SAD site';

    /** Listing folder => orchestra name in this app. */
    private const ORCHESTRAS = [
        'harmonie' => 'Harmonie orkest',
        'bigband' => 'Bigband',
    ];

    /**
     * Carol bundles by Vincent van den Bijlaard. File names number their songs
     * "{track}-{bundle}-{song}", e.g. "06-7-7 Ere zij God".
     */
    private const BUNDLES = [
        7 => '7 Kerstliederen',
        10 => '10 International Christmas Songs',
    ];

    public function handle(): int
    {
        $source = new SadRecordingSource($this->option('source'));
        $dryRun = (bool) $this->option('dry-run');
        $titles = Piece::pluck('title', 'id');
        $matcher = new RecordingMatcher(
            Piece::with('speelperiodes:id,piece_id,orchestra_id')->get(['id', 'title', 'bought_for'])->map(fn (Piece $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'bought_for' => $p->bought_for,
                'orchestra_ids' => $p->speelperiodes->pluck('orchestra_id')->unique()->values()->all(),
            ]),
        );

        $bundles = collect(self::BUNDLES)->map(fn ($title) => Piece::where('title', $title)->value('id'));
        foreach ($bundles->filter(fn ($id) => $id === null) as $number => $_) {
            $this->warn('Bundle "'.self::BUNDLES[$number].'" not found; its songs are matched by title.');
        }

        $matched = collect();
        $unmatched = [];
        $ambiguous = [];

        foreach (self::ORCHESTRAS as $dir => $orchestraName) {
            $orchestraId = Orchestra::where('name', $orchestraName)->value('id');
            if ($orchestraId === null) {
                $this->warn("Orchestra \"{$orchestraName}\" not found; its recordings get no orchestra.");
            }

            foreach ($source->recordings($dir) as $item) {
                $label = "{$item['folder']}/{$item['filename']}";
                $bundleId = $bundles[$item['bundle']] ?? null;
                if ($bundleId !== null) {
                    $matched->push([...$item, 'piece_id' => $bundleId, 'orchestra_id' => $orchestraId]);

                    continue;
                }

                $match = $matcher->match($item['title'], $orchestraId, $orchestraName);

                if ($match['piece_id'] !== null) {
                    $matched->push([...$item, 'piece_id' => $match['piece_id'], 'orchestra_id' => $orchestraId, 'score' => $match['score']]);
                } elseif (count($match['candidates']) > 1) {
                    $ambiguous[] = "{$label} → ".implode(' | ', array_map(fn ($id) => "#{$id} {$titles[$id]}", $match['candidates']));
                } else {
                    $unmatched[] = $label;
                }
            }
        }

        $stats = ['pieces' => 0, 'downloaded' => 0, 'replaced' => 0, 'unchanged' => 0, 'failed' => 0];

        foreach ($matched->groupBy('piece_id') as $pieceId => $items) {
            $stats['pieces']++;
            $isBundle = $bundles->contains($pieceId);
            $chosen = $isBundle ? $this->newestPerSong($items) : $this->newestConcert($items);
            $existing = Recording::where('piece_id', $pieceId)->whereNotNull('source_url')->get();

            if ($existing->pluck('source_url')->sort()->values()->all() === $chosen->pluck('url')->sort()->values()->all()) {
                $stats['unchanged']++;

                continue;
            }

            $this->line(sprintf('  %s → %s', $titles[$pieceId], $chosen->map(fn ($i) => "{$i['folder']}: {$i['title']}")->join(', ')));
            if ($existing->isNotEmpty()) {
                $stats['replaced']++;
            }
            if ($dryRun) {
                continue;
            }

            foreach ($existing->whereNotIn('source_url', $chosen->pluck('url')) as $old) {
                Storage::disk('sheets')->delete($old->file_path);
                $old->delete();
            }

            foreach ($chosen->whereNotIn('url', $existing->pluck('source_url')) as $item) {
                $path = sprintf('recordings/%s/%s/%s.mp3', $item['dir'], Str::slug($item['folder']), Str::slug(pathinfo($item['filename'], PATHINFO_FILENAME)));
                if (! $this->download($source, $item['url'], $path)) {
                    $stats['failed']++;

                    continue;
                }

                Recording::create([
                    'piece_id' => $pieceId,
                    'orchestra_id' => $item['orchestra_id'],
                    'recorded_on' => $item['recorded_on'],
                    'occasion' => $item['occasion'],
                    // A bundle song is numbered by its place in the bundle, so the piece page lists them in order.
                    'track_number' => $isBundle ? $item['song'] : $item['track_number'],
                    'title' => $isBundle ? "{$item['song']}. {$item['title']}" : $item['title'],
                    'file_path' => $path,
                    'file_size' => Storage::disk('sheets')->size($path),
                    'source_url' => $item['url'],
                ]);
                $stats['downloaded']++;
            }
        }

        $this->report('Several pieces match equally well, skipped:', $ambiguous);
        $this->report('No matching piece, skipped:', $unmatched);

        $this->newLine();
        $this->info(sprintf(
            '%s%d of %d recordings match %d pieces; %d downloaded, %d pieces switched to a newer concert, %d unchanged, %d failed',
            $dryRun ? 'Dry run: ' : '',
            $matched->count(), $matched->count() + count($ambiguous) + count($unmatched), $stats['pieces'],
            $stats['downloaded'], $stats['replaced'], $stats['unchanged'], $stats['failed'],
        ));

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function newestConcert(Collection $items): Collection
    {
        $newest = $items->sortByDesc(fn ($i) => ($i['recorded_on'] ?? '').$i['folder'])->first();

        $concert = $items->where('dir', $newest['dir'])->where('folder', $newest['folder'])->sortBy('track_number');
        // The encore repeats a piece already played that evening.
        $played = $concert->reject(fn ($i) => Str::contains($i['title'], 'toegift', ignoreCase: true));

        return ($played->isNotEmpty() ? $played : $concert)->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function newestPerSong(Collection $items): Collection
    {
        return $items->groupBy('song')
            ->map(fn (Collection $takes) => $takes->sortBy([
                fn ($a, $b) => ($b['recorded_on'] ?? '').$b['folder'] <=> ($a['recorded_on'] ?? '').$a['folder'],
                fn ($a, $b) => $a['track_number'] <=> $b['track_number'],
            ])->first())
            ->sortBy('song')
            ->values();
    }

    /** @param list<string> $lines */
    private function report(string $heading, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $this->newLine();
        $this->warn($heading);
        foreach ($lines as $line) {
            $this->line("  {$line}");
        }
    }

    private function download(SadRecordingSource $source, string $url, string $path): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'recording');
        try {
            $source->download($url, $tmp);
            $stream = fopen($tmp, 'r');
            Storage::disk('sheets')->writeStream($path, $stream);
            fclose($stream);

            return true;
        } catch (\Throwable $e) {
            $this->error("  failed {$url}: {$e->getMessage()}");

            return false;
        } finally {
            @unlink($tmp);
        }
    }
}
