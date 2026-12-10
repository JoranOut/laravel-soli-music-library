<?php

use App\Models\Genre;
use App\Models\InstrumentType;
use App\Models\MusicType;
use App\Models\Piece;
use App\Services\Digitheek\DigitheekRowMapper;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

function digitheekExport(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'digitheek').'.xlsx';
    $header = array_keys(array_merge(...array_map(fn ($r) => $r, $rows)));

    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues($header));
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues(array_map(fn ($h) => $row[$h] ?? null, $header)));
    }
    $writer->close();

    return $path;
}

beforeEach(function () {
    foreach (DigitheekRowMapper::partTypeNames() as $name) {
        InstrumentType::factory()->create(['name' => $name]);
    }
    foreach (['Klassiek', 'Suite', 'Filmmuziek'] as $name) {
        Genre::firstOrCreate(['name' => $name]);
    }
    MusicType::firstOrCreate(['name' => 'Concert']);
});

it('imports an analogue piece with keyed part counts', function () {
    $file = digitheekExport([[
        'id_archiefnummer' => '55',
        'NaamMuziekstuk_Lang' => ' L`arlesienne ',
        'Naam schrijver' => 'Bizet  G',
        'orkest' => '101',
        'soort werk' => 'concert',
        'uitvoering' => "klassiek\nsuite\nFilm muziek\nmars-",
        'aankoopdatum' => '01-01-0001',
        'partij_directie' => '1',
        'partij_HoornEs1' => '2',
        'partij_HoornF1' => '1',
        'partij_klarinetBes2' => '5',
        'partij_SaxbarEs' => '?',
    ]]);

    $this->artisan('music:import-digitheek', ['file' => $file])
        ->expectsOutputToContain('partij_SaxbarEs: ignored value "?"')
        ->expectsOutputToContain('Imported 1 pieces with 4 parts')
        ->assertSuccessful();

    $piece = Piece::with('parts.instrumentType')->sole();
    expect($piece->only('title', 'composer', 'bought_for', 'music_type', 'genre', 'status', 'buy_date'))->toBe([
        'title' => 'L`arlesienne',
        'composer' => 'Bizet G',
        'bought_for' => 'Harmonie orkest',
        'music_type' => 'Concert',
        'genre' => ['Klassiek', 'Suite', 'Filmmuziek'],
        'status' => 'analoog',
        'buy_date' => null,
    ]);
    expect($piece->notes)->toBe('Uitvoering: mars');

    $parts = $piece->parts->map(fn ($p) => [$p->instrumentType->name, $p->voice, $p->note, $p->is_conductor, $p->amount_bought])->sort()->values()->all();
    expect($parts)->toBe([
        ['Besklarinet', 2, null, false, 5],
        ['Hoorn', 1, 'Es', false, 2],
        ['Hoorn', 1, 'F', false, 1],
        ['Partituur', null, null, true, 1],
    ]);
});

it('skips placeholders and archive numbers that already exist', function () {
    Piece::factory()->create(['archive_number' => '2025']);
    $file = digitheekExport([
        ['id_archiefnummer' => '17', 'NaamMuziekstuk_Lang' => 'vervallen'],
        ['id_archiefnummer' => '2025', 'NaamMuziekstuk_Lang' => 'Triomfmars'],
        ['id_archiefnummer' => '18', 'NaamMuziekstuk_Lang' => 'Echt stuk'],
    ]);

    $this->artisan('music:import-digitheek', ['file' => $file])
        ->expectsOutputToContain('placeholder title "vervallen"')
        ->expectsOutputToContain('#2025): archive number already exists')
        ->expectsOutputToContain('Imported 1 pieces')
        ->assertSuccessful();

    expect(Piece::pluck('archive_number')->sort()->values()->all())->toBe(['18', '2025']);
});

it('imports the YouTube link from the export and ignores one that is not a YouTube video', function () {
    $file = digitheekExport([
        ['id_archiefnummer' => '332', 'NaamMuziekstuk_Lang' => 'Cats', 'youtube_url' => 'https://www.youtube.com/watch?v=zP_C4AYavWE'],
        ['id_archiefnummer' => '333', 'NaamMuziekstuk_Lang' => 'Evita', 'youtube_url' => 'https://example.com/evita'],
        ['id_archiefnummer' => '334', 'NaamMuziekstuk_Lang' => 'Chess'],
    ]);

    $this->artisan('music:import-digitheek', ['file' => $file])
        ->expectsOutputToContain('ignored YouTube link "https://example.com/evita"')
        ->expectsOutputToContain('Imported 3 pieces')
        ->assertSuccessful();

    expect(Piece::orderBy('archive_number')->pluck('audio_youtube_url', 'archive_number')->all())->toBe([
        '332' => 'https://www.youtube.com/watch?v=zP_C4AYavWE',
        '333' => null,
        '334' => null,
    ]);
});

it('writes nothing on a dry run', function () {
    $file = digitheekExport([['id_archiefnummer' => '1', 'NaamMuziekstuk_Lang' => 'Stuk', 'partij_Fluit1' => '2']]);

    $this->artisan('music:import-digitheek', ['file' => $file, '--dry-run' => true])
        ->expectsOutputToContain('Would import 1 pieces with 1 parts')
        ->assertSuccessful();

    expect(Piece::count())->toBe(0);
});

it('refuses to run when a mapped instrument type is missing', function () {
    InstrumentType::where('name', 'Hoorn')->delete();
    $file = digitheekExport([['id_archiefnummer' => '1', 'NaamMuziekstuk_Lang' => 'Stuk']]);

    $this->artisan('music:import-digitheek', ['file' => $file])
        ->expectsOutputToContain('Missing instrument types: Hoorn')
        ->assertFailed();
});
