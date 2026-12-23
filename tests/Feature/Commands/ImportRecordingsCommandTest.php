<?php

use App\Models\Orchestra;
use App\Models\Piece;
use App\Models\Recording;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function apacheIndex(array $names): string
{
    return '<table>'.collect($names)->map(fn ($n) => '<tr><td><a href="'.rawurlencode(rtrim($n, '/')).(str_ends_with($n, '/') ? '/' : '').'">'.e($n).'</a></td></tr>')->join("\n").'</table>';
}

/** @param array<string, list<string>> $concerts folder => mp3 names */
function fakeSad(array $concerts): void
{
    $base = 'https://sad.test/opnamen';
    $fakes = [
        "{$base}/harmonie/" => Http::response(apacheIndex(array_map(fn ($f) => "{$f}/", array_keys($concerts)))),
        "{$base}/bigband/" => Http::response(apacheIndex([])),
    ];
    foreach ($concerts as $folder => $files) {
        $fakes["{$base}/harmonie/".rawurlencode($folder).'/'] = Http::response(apacheIndex([...$files, 'foto.jpg']));
        foreach ($files as $file) {
            $fakes["{$base}/harmonie/".rawurlencode($folder).'/'.rawurlencode($file)] = Http::response("{$folder}/{$file}");
        }
    }
    // A fresh factory, so a second call replaces the listing instead of adding to it.
    Http::swap(new Factory);
    Http::fake($fakes);
}

function importRecordings(array $options = [])
{
    return test()->artisan('music:import-recordings', ['--source' => 'https://sad.test/opnamen/', ...$options]);
}

beforeEach(function () {
    Storage::fake('sheets');
    $this->harmonie = Orchestra::factory()->create(['name' => 'Harmonie orkest']);
    Orchestra::factory()->create(['name' => 'Bigband']);
    $this->cat = Piece::factory()->create(['title' => 'The Waltzing Cat']);
    $this->dances = Piece::factory()->create(['title' => 'Symphonic Dances']);
    $this->jump = Piece::factory()->create(['title' => "One O'Clock Jump"]);
});

it('keeps only the newest concert of each piece, with every part played there', function () {
    fakeSad([
        '20231226 HA Kerstconcert' => ['01 Walzing cat.mp3', '02 Symphonic dances 1.mp3', '03 Symphonic dances 2.mp3', '04 Intro.mp3'],
        '20240601 HA De Luchte' => ['01 Walzing cat.mp3', '02 One oclock jump.mp3', '03 One oclock toegift.mp3'],
    ]);

    importRecordings()
        ->expectsOutputToContain('6 of 7 recordings match 3 pieces; 4 downloaded')
        ->assertSuccessful();

    $cat = $this->cat->recordings()->sole();
    expect($cat->only('orchestra_id', 'occasion', 'track_number', 'title'))->toBe([
        'orchestra_id' => $this->harmonie->id,
        'occasion' => 'De Luchte',
        'track_number' => 1,
        'title' => 'Walzing cat',
    ])->and($cat->recorded_on->toDateString())->toBe('2024-06-01');
    Storage::disk('sheets')->assertExists($cat->file_path);

    expect($this->dances->recordings()->pluck('title')->all())->toBe(['Symphonic dances 1', 'Symphonic dances 2'])
        ->and($this->jump->recordings()->pluck('title')->all())->toBe(['One oclock jump'])
        ->and(Recording::count())->toBe(4);
});

it('writes nothing on a dry run', function () {
    fakeSad(['20231226 HA Kerstconcert' => ['01 Walzing cat.mp3']]);

    importRecordings(['--dry-run' => true])->expectsOutputToContain('Dry run: 1 of 1 recordings match 1 pieces')->assertSuccessful();

    expect(Recording::count())->toBe(0);
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '.mp3'));
});

it('leaves a piece alone on a rerun and swaps it when a newer concert appears', function () {
    fakeSad(['20231226 HA Kerstconcert' => ['01 Walzing cat.mp3']]);
    importRecordings()->assertSuccessful();
    $old = $this->cat->recordings()->sole();

    importRecordings()->expectsOutputToContain('0 downloaded, 0 pieces switched to a newer concert, 1 unchanged')->assertSuccessful();

    fakeSad([
        '20231226 HA Kerstconcert' => ['01 Walzing cat.mp3'],
        '20250101 HA Nieuwjaar' => ['05 Waltzing cat.mp3'],
    ]);
    importRecordings()->expectsOutputToContain('1 downloaded, 1 pieces switched to a newer concert')->assertSuccessful();

    expect($this->cat->recordings()->sole()->occasion)->toBe('Nieuwjaar');
    Storage::disk('sheets')->assertMissing($old->file_path);
});

it('keeps the newest take of each song from a carol bundle', function () {
    $bundle = Piece::factory()->create(['title' => '7 Kerstliederen']);
    fakeSad([
        '20251226 HA Kerstconcert' => ['01-7-2 Nu zijt wellekome.mp3', '02-7-4 Stille nacht.mp3'],
        '20261219 HA Haarlem Bavo' => ['01-7-2 Nu zijt wellekome.mp3', '06-7-7 Ere zij God.mp3', '15-7-7 Ere zij God (alweer).mp3'],
    ]);

    importRecordings()->assertSuccessful();

    expect($bundle->recordings()->reorder('track_number')->get()->map(fn ($r) => [$r->occasion, $r->title])->all())->toBe([
        ['Haarlem Bavo', '2. Nu zijt wellekome'],
        ['Kerstconcert', '4. Stille nacht'],
        ['Haarlem Bavo', '7. Ere zij God'],
    ]);
});
