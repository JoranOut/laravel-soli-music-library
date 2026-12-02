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
    it('lists only pieces of their own orchestras', function () {
        $this->actingAs(($this->userWithRole)('dirigent'))
            ->withSession(($this->assigned)('dirigent'))
            ->get('/muziekstukken')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('pieces.data', 1)
                ->where('pieces.data.0.id', $this->ownPiece->id)
            );
    });

    it('can open a piece of their own orchestra and download its score', function () {
        $score = Part::factory()->partituur()->create(['piece_id' => $this->ownPiece->id]);
        Storage::disk('sheets')->put($score->file_path, 'pdf');

        $this->actingAs(($this->userWithRole)('dirigent'))->withSession(($this->assigned)('dirigent'));

        $this->get("/muziekstukken/{$this->ownPiece->id}")->assertOk();
        $this->get(($this->audioUrl)($this->ownPiece))->assertOk();
        $this->get(URL::temporarySignedRoute('parts.download', now()->addHour(), ['part' => $score->id]))->assertOk();
    });

    it('cannot open, edit, stream or download the score of a piece of another orchestra', function () {
        $score = Part::factory()->partituur()->create(['piece_id' => $this->otherPiece->id]);
        Storage::disk('sheets')->put($score->file_path, 'pdf');

        $this->actingAs(($this->userWithRole)('dirigent'))->withSession(($this->assigned)('dirigent'));

        $this->get("/muziekstukken/{$this->otherPiece->id}")->assertForbidden();
        $this->get("/muziekstukken/{$this->otherPiece->id}/edit")->assertForbidden();
        $this->put("/muziekstukken/{$this->otherPiece->id}", [])->assertForbidden();
        $this->get(($this->audioUrl)($this->otherPiece))->assertForbidden();
        $this->get(URL::temporarySignedRoute('parts.download', now()->addHour(), ['part' => $score->id]))->assertForbidden();
        $this->get("/parts/{$score->id}/view-url")->assertForbidden();
    });

    it('is refused when the role comes without an orchestra assignment', function () {
        $this->actingAs(($this->userWithRole)('dirigent'))->withSession(['roles' => ['dirigent']]);

        $this->get('/muziekstukken')->assertForbidden();
        $this->get("/muziekstukken/{$this->ownPiece->id}")->assertForbidden();
        $this->get(($this->audioUrl)($this->ownPiece))->assertForbidden();
    });
});

describe('editor', function () {
    it('keeps access to pieces of every orchestra', function (string $role) {
        $this->actingAs(($this->userWithRole)($role))->withSession(['roles' => [$role]]);

        $this->get('/muziekstukken')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('pieces.data', 2));
        $this->get("/muziekstukken/{$this->otherPiece->id}")->assertOk();
        $this->get(($this->audioUrl)($this->otherPiece))->assertOk();
    })->with(['admin', 'muziekbeheer']);
});
