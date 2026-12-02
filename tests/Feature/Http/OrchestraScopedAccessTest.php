<?php

use App\Models\InstrumentType;
use App\Models\Orchestra;
use App\Models\Part;
use App\Models\Piece;
use App\Models\User;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Storage::fake('sheets');
    PermissionMatrix::seedDefaults();

    $this->own = Orchestra::factory()->create();
    $this->other = Orchestra::factory()->create();
    $this->instrument = InstrumentType::factory()->create();

    $this->ownPiece = Piece::factory()->create(['audio_file_path' => 'pieces/own/audio.mp3']);
    $this->ownPiece->speelperiodes()->create(['van' => now()->subMonth(), 'orchestra_id' => $this->own->id]);

    $this->otherPiece = Piece::factory()->create(['audio_file_path' => 'pieces/other/audio.mp3']);
    $this->otherPiece->speelperiodes()->create(['van' => now()->subMonth(), 'orchestra_id' => $this->other->id]);

    Storage::disk('sheets')->put('pieces/own/audio.mp3', 'mp3');
    Storage::disk('sheets')->put('pieces/other/audio.mp3', 'mp3');

    $this->assigned = fn (string $role) => [
        'roles' => [$role],
        'resolved_assignments' => [
            ['orchestra_id' => $this->own->id, 'instrument_type_id' => $this->instrument->id],
        ],
    ];

    $this->userWithRole = function (string $role) {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    };

    $this->audioUrl = fn (Piece $piece) => URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHour(), ['piece' => $piece->id]);
});

describe('member', function () {
    it('can open a piece of their own orchestra and stream its audio', function () {
        $this->actingAs(($this->userWithRole)('member'))->withSession(($this->assigned)('member'));

        $this->get("/muziekstukken/{$this->ownPiece->id}")->assertOk();
        $this->get(($this->audioUrl)($this->ownPiece))->assertOk();
    });

    it('cannot open a piece of another orchestra or stream its audio', function () {
        $this->actingAs(($this->userWithRole)('member'))->withSession(($this->assigned)('member'));

        $this->get("/muziekstukken/{$this->otherPiece->id}")->assertForbidden();
        $this->get(($this->audioUrl)($this->otherPiece))->assertForbidden();
    });

    it('cannot open a piece whose speelperiode for their orchestra has ended', function () {
        $past = Piece::factory()->create();
        $past->speelperiodes()->create([
            'van' => now()->subYear(),
            'tot' => now()->subMonth(),
            'orchestra_id' => $this->own->id,
        ]);

        $this->actingAs(($this->userWithRole)('member'))
            ->withSession(($this->assigned)('member'))
            ->get("/muziekstukken/{$past->id}")
            ->assertForbidden();
    });
});

describe('dirigent', function () {
    it('lists the pieces of every orchestra', function () {
        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession(($this->assigned)('dirigent'))
            ->get('/muziekstukken')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('pieces.data', 2));
    });

    it('can open any piece and download its score, also without an orchestra assignment', function (bool $assigned) {
        $score = Part::factory()->partituur()->create(['piece_id' => $this->otherPiece->id]);
        Storage::disk('sheets')->put($score->file_path, 'pdf');

        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession($assigned ? ($this->assigned)('dirigent') : ['roles' => ['dirigent']]);

        $this->get('/muziekstukken')->assertOk();
        $this->get("/muziekstukken/{$this->otherPiece->id}")->assertOk();
        $this->get(($this->audioUrl)($this->otherPiece))->assertOk();
        $this->get(URL::temporarySignedRoute('parts.download', now()->addHour(), ['part' => $score->id]))->assertOk();
    })->with([true, false]);

    it('cannot download an individual part, not even in their own orchestra', function () {
        $part = Part::factory()->create([
            'piece_id' => $this->ownPiece->id,
            'instrument_type_id' => $this->instrument->id,
            'is_conductor' => false,
        ]);
        Storage::disk('sheets')->put($part->file_path, 'pdf');

        $this->actingAs(($this->userWithRole)('dirigent'))->withSession(($this->assigned)('dirigent'));

        $this->get(URL::temporarySignedRoute('parts.download', now()->addHour(), ['part' => $part->id]))->assertForbidden();
        $this->get("/parts/{$part->id}/view-url")->assertForbidden();
    });

    it('can assign a piece to an orchestra', function () {
        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession(['roles' => ['dirigent']])
            ->post("/muziekstukken/{$this->otherPiece->id}/speelperiodes", ['orchestra_id' => $this->own->id])
            ->assertRedirect();

        expect($this->otherPiece->orchestras()->pluck('orchestras.id')->all())->toContain($this->own->id);
    });

    it('can edit and end a play period', function () {
        $speelperiode = $this->otherPiece->speelperiodes()->first();

        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession(['roles' => ['dirigent']])
            ->put("/muziekstukken/{$this->otherPiece->id}", ['speelperiodes' => [[
                'id' => $speelperiode->id,
                'orchestra_id' => $this->own->id,
                'van' => '2026-01-01',
                'tot' => '2026-06-30',
                'details' => 'Voorjaarsconcert',
            ]]])
            ->assertRedirect();

        expect($speelperiode->refresh())
            ->orchestra_id->toBe($this->own->id)
            ->details->toBe('Voorjaarsconcert')
            ->and($speelperiode->tot->toDateString())->toBe('2026-06-30');
    });

    it('cannot change piece details or delete a play period', function () {
        $title = $this->otherPiece->title;

        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession(['roles' => ['dirigent']])
            ->put("/muziekstukken/{$this->otherPiece->id}", ['title' => 'Changed', 'speelperiodes' => []]);

        expect($this->otherPiece->refresh()->title)->toBe($title)
            ->and($this->otherPiece->speelperiodes()->count())->toBe(1);

        $this->post("/muziekstukken/{$this->otherPiece->id}/archive")->assertForbidden();
        $this->delete("/muziekstukken/{$this->otherPiece->id}")->assertForbidden();
    });
});

describe('editor', function () {
    it('deletes a play period left out of the update', function () {
        $this->actingAs(($this->userWithRole)('admin'))
            ->withSession(['roles' => ['admin']])
            ->put("/muziekstukken/{$this->otherPiece->id}", ['title' => $this->otherPiece->title, 'speelperiodes' => []])
            ->assertRedirect();

        expect($this->otherPiece->speelperiodes()->count())->toBe(0);
    });

    it('keeps access to pieces of every orchestra', function (string $role) {
        $this->actingAs(($this->userWithRole)($role))->withSession(['roles' => [$role]]);

        $this->get('/muziekstukken')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('pieces.data', 2));
        $this->get("/muziekstukken/{$this->otherPiece->id}")->assertOk();
        $this->get(($this->audioUrl)($this->otherPiece))->assertOk();
    })->with(['admin', 'muziekbeheer']);
});
