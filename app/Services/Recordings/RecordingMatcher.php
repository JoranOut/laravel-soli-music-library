<?php

namespace App\Services\Recordings;

use Illuminate\Support\Str;

/**
 * Finds the piece a recording's track title refers to. Titles on both sides
 * are typed by hand, so it compares normalised keys and allows typos.
 */
class RecordingMatcher
{
    private const THRESHOLD = 0.85;

    private const STOPWORDS = ['the', 'a', 'an', 'de', 'het', 'een', 'no', 'nr'];

    private const NOISE = ['highlights from', 'music from', 'selection from', 'selection', 'medley', 'theme', 'toegift'];

    /** @var array<int, array{id: int, key: string, tokens: list<string>, orchestras: list<int>, bought_for: string|null}> */
    private array $pieces = [];

    /**
     * @param  iterable<array{id: int, title: string, orchestra_ids?: list<int>, bought_for?: string|null}>  $pieces
     */
    public function __construct(iterable $pieces)
    {
        foreach ($pieces as $piece) {
            $key = self::key($piece['title']);
            if ($key === '') {
                continue;
            }
            $this->pieces[] = [
                'id' => $piece['id'],
                'key' => $key,
                'tokens' => explode(' ', $key),
                'orchestras' => $piece['orchestra_ids'] ?? [],
                'bought_for' => $piece['bought_for'] ?? null,
            ];
        }
    }

    /**
     * @return array{piece_id: int|null, score: float, candidates: list<int>}
     */
    public function match(string $title, ?int $orchestraId = null, ?string $orchestraName = null): array
    {
        $key = self::key($title);
        $none = ['piece_id' => null, 'score' => 0.0, 'candidates' => []];
        if (mb_strlen($key) < 4) {
            return $none;
        }

        $best = 0.0;
        $candidates = [];
        foreach ($this->pieces as $piece) {
            $score = $this->score($key, $piece);
            if ($score < self::THRESHOLD || $score < $best) {
                continue;
            }
            if ($score > $best) {
                $best = $score;
                $candidates = [];
            }
            $candidates[$piece['id']] = $piece;
        }

        if ($candidates === []) {
            return $none;
        }

        // Several arrangements share the title: prefer the one the orchestra plays, then the one bought for it.
        $filters = [
            fn ($p) => $orchestraId !== null && in_array($orchestraId, $p['orchestras'], true),
            fn ($p) => $orchestraName !== null && $p['bought_for'] === $orchestraName,
        ];
        foreach ($filters as $filter) {
            if (count($candidates) > 1 && count($own = array_filter($candidates, $filter)) === 1) {
                $candidates = $own;
            }
        }

        $ids = array_keys($candidates);

        return [
            'piece_id' => count($ids) === 1 ? $ids[0] : null,
            'score' => round($best, 2),
            'candidates' => $ids,
        ];
    }

    public static function key(string $title): string
    {
        $s = Str::lower(Str::ascii(str_replace(['’', '‘', '`'], "'", $title)));
        $s = preg_replace('/\([^)]*\)/', ' ', $s);
        // DigiTheek writes "One O,Clock" and "Santa,s" for apostrophes.
        $s = preg_replace("/(?<=[a-z])[',](?=[a-z])/", '', $s);
        $s = str_replace(["'", '&'], ['', ' and '], $s);
        $s = ' '.preg_replace('/[^a-z0-9]+/', ' ', $s).' ';
        foreach (self::NOISE as $noise) {
            $s = str_replace(" {$noise} ", ' ', $s);
        }
        // Movement lists: "Symphonic dances 2-4-5", "deel 1 en 3".
        $s = preg_replace('/ deel( \d+| en)*/', ' ', $s);
        $s = preg_replace('/( (\d+|en|and))* \d+ $/', ' ', $s);
        $s = str_replace(' xmas ', ' christmas ', $s);
        $tokens = array_diff(explode(' ', trim($s)), self::STOPWORDS, ['']);

        return implode(' ', $tokens);
    }

    /** @param array{key: string, tokens: list<string>} $piece */
    private function score(string $key, array $piece): float
    {
        if ($key === $piece['key']) {
            return 1.0;
        }

        $max = max(strlen($key), strlen($piece['key']));
        $ratio = 1 - levenshtein($key, $piece['key']) / $max;
        if ($ratio >= self::THRESHOLD) {
            return $ratio;
        }

        // "Mouse detective" for "The Great Mouse Detective": every word of the track is in the piece title.
        $tokens = explode(' ', $key);
        if (strlen($key) >= 8 && count($tokens) >= 2 && array_diff($tokens, $piece['tokens']) === []) {
            return self::THRESHOLD;
        }

        // "Winter wonder land" for "Our Winter Wonderland".
        $joined = str_replace(' ', '', $key);
        if (strlen($joined) >= 10 && str_contains(str_replace(' ', '', $piece['key']), $joined)) {
            return self::THRESHOLD;
        }

        return 0.0;
    }
}
