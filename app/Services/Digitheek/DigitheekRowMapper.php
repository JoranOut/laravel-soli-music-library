<?php

namespace App\Services\Digitheek;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns one row of the legacy DigiTheek export into piece attributes and fileless parts.
 * Instrument types are referenced by name, so the same mapping works on every database.
 */
class DigitheekRowMapper
{
    public const ORCHESTRAS = [
        '101' => 'Harmonie orkest',
        '102' => 'Klein Orkest',
        '103' => 'Marsorkest',
        '104' => 'Funband',
        '105' => 'Bigband',
        '106' => 'Slagwerkgroep',
        '107' => 'Boerenkapel',
        '108' => 'Oud Goud',
        '119' => 'Alle Orkesten',
        '121' => 'Opleidingsorkest',
        '122' => 'Samenspelklas',
        '123' => 'Blokfluitklas',
        '131' => 'Koper-ensemble',
        '132' => 'Kamermuziek',
    ];

    /** @var array<string, array{0: string, 1: int|null, 2: string|null}> column => [instrument type, voice, note] */
    public const PARTS = [
        'partij_Alto1' => ['Althoorn', 1, null],
        'partij_Alto2' => ['Althoorn', 2, null],
        'partij_BaritonBes1' => ['Bariton', 1, null],
        'partij_BaritonBes2' => ['Bariton', 2, null],
        'partij_BugelBes1' => ['Bugel', 1, null],
        'partij_BugelBes2' => ['Bugel', 2, null],
        'partij_BugelEs' => ['Bugel', null, 'Es'],
        'partij_ContaBas' => ['Contrabas', null, null],
        'partij_CornetBes1' => ['Cornet', 1, null],
        'partij_CornetBes2' => ['Cornet', 2, null],
        'partij_fagot1' => ['Fagot', 1, null],
        'partij_fagot2' => ['Fagot', 2, null],
        'partij_fagotContra' => ['Contrafagot', null, null],
        'partij_Fluit1' => ['Dwarsfluit', 1, null],
        'partij_Fluit2' => ['Dwarsfluit', 2, null],
        'partij_GitaarBas' => ['Basgitaar', null, null],
        'partij_GitaarLead' => ['Gitaar', null, null],
        'partij_Harp' => ['Harp', null, null],
        'partij_Hobo1' => ['Hobo', 1, null],
        'partij_hobo2' => ['Hobo', 2, null],
        'partij_HoboAlt' => ['Althobo', null, null],
        'partij_HoornEs1' => ['Hoorn', 1, 'Es'],
        'partij_HoornEs2' => ['Hoorn', 2, 'Es'],
        'partij_HoornEs3' => ['Hoorn', 3, 'Es'],
        'partij_HoornEs4' => ['Hoorn', 4, 'Es'],
        'partij_HoornF1' => ['Hoorn', 1, 'F'],
        'partij_HoornF2' => ['Hoorn', 2, 'F'],
        'partij_HoornF3' => ['Hoorn', 3, 'F'],
        'partij_HoornF4' => ['Hoorn', 4, 'F'],
        'partij_klarinetAltEs' => ['Altklarinet', null, null],
        'partij_klarinetBasBes' => ['Basklarinet', null, null],
        'partij_klarinetSoloBes' => ['Besklarinet', null, 'solo'],
        'partij_klarinetBes1' => ['Besklarinet', 1, null],
        'partij_klarinetBes2' => ['Besklarinet', 2, null],
        'partij_klarinetBes3' => ['Besklarinet', 3, null],
        'partij_klarinetContBasEs' => ['Contrabasklarinet', null, null],
        'partij_klarinetEs' => ['Esklarinet', null, null],
        'partij_Percussion1' => ['Slagwerk', 1, null],
        'partij_Percussion2' => ['Slagwerk', 2, null],
        'partij_Percussion3' => ['Slagwerk', 3, null],
        'partij_Percussion4' => ['Slagwerk', 4, null],
        'partij_Percussion5' => ['Slagwerk', 5, null],
        'partij_Percussion6' => ['Slagwerk', 6, null],
        'partij_Piano' => ['Piano', null, null],
        'partij_Piccolo_C' => ['Piccolo', null, 'C'],
        'partij_Piccolo_DES' => ['Piccolo', null, 'Des'],
        'partij_SaxSopBes' => ['Sopraansaxofoon', null, null],
        'partij_SaxAltEs' => ['Altsaxofoon', null, null],
        'partij_SaxTenBes' => ['Tenorsaxofoon', null, null],
        'partij_SaxbarEs' => ['Baritonsaxofoon', null, null],
        'partij_Saxbas' => ['Bassaxofoon', null, null],
        'partij_SaxContBas' => ['Contrabassaxofoon', null, null],
        'partij_Timpani' => ['Pauken', null, null],
        'partij_TromboneBes1' => ['Trombone', 1, 'Bes'],
        'partij_TromboneBes2' => ['Trombone', 2, 'Bes'],
        'partij_TromboneBes3' => ['Trombone', 3, 'Bes'],
        'partij_TromboneC1' => ['Trombone', 1, 'C'],
        'partij_TromboneC2' => ['Trombone', 2, 'C'],
        'partij_TromboneC3' => ['Trombone', 3, 'C'],
        'partij_TrompetBes1' => ['Trompet', 1, null],
        'partij_TrompetBes2' => ['Trompet', 2, null],
        'partij_TubaBasBes1' => ['BesBas', 1, null],
        'partij_TubaBasBes2' => ['BesBas', 2, null],
        'partij_TubaBasEs' => ['Esbas', null, null],
        'partij_TubaBasC' => ['Tuba', null, 'C'],
        'partij_TubaEuph' => ['Euphonium', null, 'C'],
        'partij_TubaEuphBes1' => ['Euphonium', 1, null],
        'partij_TubaEuphBes2' => ['Euphonium', 2, null],
    ];

    public const CONDUCTOR_COLUMN = 'partij_directie';

    public const CONDUCTOR_TYPE = 'Partituur';

    private const MUSIC_TYPE_ALIASES = [
        'concert-slagwerk' => 'Slagwerk',
    ];

    private const GENRE_ALIASES = [
        'film muziek' => 'Filmmuziek',
        'ouverture' => 'Overture',
        'popmuziek' => 'Pop',
        'zuidamerikaans' => 'ZuidAmerikaans-Latin',
        'zuidamerikaans latin' => 'ZuidAmerikaans-Latin',
        'sint-nicolaas mars' => 'Sint-Nicolaas',
    ];

    private const SKIPPED_TITLES = ['vervallen', 'leeg'];

    /**
     * @param  list<string>  $genres
     * @param  list<string>  $musicTypes
     */
    public function __construct(private array $genres, private array $musicTypes) {}

    public static function partTypeNames(): array
    {
        return collect(self::PARTS)->pluck(0)->push(self::CONDUCTOR_TYPE)->unique()->values()->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{skip: string|null, archive_number: string|null, piece: array<string, mixed>, parts: list<array{type: string, voice: int|null, note: string|null, is_conductor: bool, amount: int}>, warnings: list<string>}
     */
    public function map(array $row): array
    {
        $archiveNumber = $this->clean($row['id_archiefnummer'] ?? null);
        $title = $this->clean($row['NaamMuziekstuk_Lang'] ?? null);
        $warnings = [];

        $result = ['skip' => null, 'archive_number' => $archiveNumber, 'piece' => [], 'parts' => [], 'warnings' => []];

        if ($archiveNumber === null || $title === null) {
            return [...$result, 'skip' => 'no archive number or title'];
        }

        if (in_array(Str::lower($title), self::SKIPPED_TITLES, true)) {
            return [...$result, 'skip' => "placeholder title \"{$title}\""];
        }

        $notes = [];
        $genres = [];
        $musicType = null;

        $soortWerk = $this->clean($row['soort werk'] ?? null);
        if ($soortWerk !== null) {
            $musicType = $this->matchMusicType($soortWerk);
            if ($musicType === null) {
                $genre = $this->matchGenre($soortWerk);
                $genre !== null ? $genres[] = $genre : $notes[] = "Soort werk: {$soortWerk}";
            }
        }

        $unmatched = [];
        foreach (preg_split('/\R/', (string) ($row['uitvoering'] ?? '')) as $token) {
            $token = $this->clean($token);
            if ($token === null) {
                continue;
            }
            $genre = $this->matchGenre($token);
            $genre !== null ? $genres[] = $genre : $unmatched[] = rtrim($token, '-');
        }
        if ($unmatched !== []) {
            $notes[] = 'Uitvoering: '.implode(', ', array_unique($unmatched));
        }

        $orchestraCode = $this->clean($row['orkest'] ?? null);
        $boughtFor = null;
        if ($orchestraCode !== null) {
            $boughtFor = self::ORCHESTRAS[$orchestraCode] ?? null;
            if ($boughtFor === null) {
                $warnings[] = "unknown orchestra code {$orchestraCode}";
                $notes[] = "DigiTheek orkest: {$orchestraCode}";
            }
        }

        foreach (['omschrijving' => null, 'reden wijziging' => 'Reden wijziging', 'speelperiode begin' => 'Speelperiode begin'] as $column => $label) {
            $value = $this->cleanMultiline($row[$column] ?? null);
            if ($value !== null) {
                $notes[] = $label ? "{$label}: {$value}" : $value;
            }
        }

        $diverse = [];
        foreach (range(1, 7) as $i) {
            $value = $this->clean($row["partij_Diverse{$i}"] ?? null);
            if ($value !== null && $value !== '0') {
                $diverse[] = "Diverse{$i}={$value}";
            }
        }
        if ($diverse !== []) {
            $notes[] = 'DigiTheek diverse partijen: '.implode(', ', $diverse);
        }

        $difficulty = $this->clean($row['niveau'] ?? null);

        $youtubeUrl = $this->clean($row['youtube_url'] ?? null);
        if ($youtubeUrl !== null && ! preg_match('#^https://(www\.)?youtube\.com/watch\?v=[\w-]{11}$#', $youtubeUrl)) {
            $warnings[] = "ignored YouTube link \"{$youtubeUrl}\"";
            $youtubeUrl = null;
        }

        [$parts, $partWarnings] = $this->mapParts($row);

        return [
            ...$result,
            'piece' => [
                'title' => $title,
                'composer' => $this->cleanName($row['Naam schrijver'] ?? null),
                'arranger' => $this->cleanName($row['Naam arrangeur'] ?? null),
                'publisher' => $this->clean($row['uitgever'] ?? null),
                'difficulty' => $difficulty === '-D' ? null : $difficulty,
                'music_type' => $musicType,
                'genre' => $genres === [] ? null : array_values(array_unique($genres)),
                'bought_for' => $boughtFor,
                'buy_date' => $this->parseDate($row['aankoopdatum'] ?? null),
                'archive_number' => $archiveNumber,
                'status' => 'analoog',
                'audio_youtube_url' => $youtubeUrl,
                'notes' => $notes === [] ? null : implode("\n", $notes),
            ],
            'parts' => $parts,
            'warnings' => [...$warnings, ...$partWarnings],
        ];
    }

    /** @return array{0: list<array{type: string, voice: int|null, note: string|null, is_conductor: bool, amount: int}>, 1: list<string>} */
    private function mapParts(array $row): array
    {
        $parts = [];
        $warnings = [];

        $columns = [self::CONDUCTOR_COLUMN => [self::CONDUCTOR_TYPE, null, null], ...self::PARTS];

        foreach ($columns as $column => [$type, $voice, $note]) {
            $raw = $this->clean($row[$column] ?? null);
            if ($raw === null || $raw === '0') {
                continue;
            }
            if (! ctype_digit($raw)) {
                $warnings[] = "{$column}: ignored value \"{$raw}\"";

                continue;
            }
            $parts[] = [
                'type' => $type,
                'voice' => $voice,
                'note' => $note,
                'is_conductor' => $column === self::CONDUCTOR_COLUMN,
                'amount' => (int) $raw,
            ];
        }

        return [$parts, $warnings];
    }

    private function matchMusicType(string $value): ?string
    {
        $key = Str::lower(rtrim($value, '-'));
        if (isset(self::MUSIC_TYPE_ALIASES[$key])) {
            return self::MUSIC_TYPE_ALIASES[$key];
        }

        foreach ($this->musicTypes as $type) {
            if (Str::lower($type) === $key) {
                return $type;
            }
        }

        return null;
    }

    private function matchGenre(string $value): ?string
    {
        $key = Str::lower(rtrim($value, '-'));
        if (isset(self::GENRE_ALIASES[$key])) {
            return self::GENRE_ALIASES[$key];
        }

        foreach ($this->genres as $genre) {
            if (Str::lower($genre) === $key) {
                return $genre;
            }
        }

        return null;
    }

    /** The export marks unknown purchase dates with years like 0001 or 0960. */
    private function parseDate(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            $date = Carbon::instance($value);
        } else {
            $value = $this->clean($value);
            if ($value === null || ! preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $value, $m)) {
                return null;
            }
            if (! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return null;
            }
            $date = Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return $date->year >= 1900 && $date->lte(now()) ? $date->toDateString() : null;
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    private function cleanName(mixed $value): ?string
    {
        $value = $this->clean($value);

        return $value === null ? null : rtrim($value, ' ,/');
    }

    private function cleanMultiline(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $lines = array_filter(array_map(fn ($l) => $this->clean($l), preg_split('/\R/', (string) $value)));

        return $lines === [] ? null : implode(' ', $lines);
    }
}
