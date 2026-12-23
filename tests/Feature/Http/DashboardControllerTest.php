<?php

use App\Models\InstrumentFamily;
use App\Models\InstrumentType;
use App\Models\Orchestra;
use App\Models\Part;
use App\Models\Piece;
use App\Models\User;

it('redirects guests from dashboard', function () {
    $this->get('/')->assertRedirect('/auth/redirect');
});

it('shows pieces with no end date on the dashboard', function () {
    $user = User::factory()->create();
    $orchestra = Orchestra::factory()->create();
    $family = InstrumentFamily::factory()->create();
    $instrumentType = InstrumentType::factory()->create(['instrument_family_id' => $family->id]);

    $piece = Piece::factory()->create(['title' => 'Active Piece']);
    Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $instrumentType->id]);
    $orchestra->speelperiodes()->create(['van' => now(), 'piece_id' => $piece->id]);

    $session = [
        'roles' => ['member'],
        'resolved_assignments' => [
            ['orchestra_id' => $orchestra->id, 'instrument_type_id' => $instrumentType->id],
        ],
    ];

    $this->actingAs($user)
        ->withSession($session)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('orchestraGroups', 1)
            ->has('orchestraGroups.0.pieces', 1)
            ->where('orchestraGroups.0.pieces.0.id', $piece->id)
        );
});

it('shows pieces with a future end date on the dashboard', function () {
    $user = User::factory()->create();
    $orchestra = Orchestra::factory()->create();
    $family = InstrumentFamily::factory()->create();
    $instrumentType = InstrumentType::factory()->create(['instrument_family_id' => $family->id]);

    $piece = Piece::factory()->create(['title' => 'Future End Date Piece']);
    Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $instrumentType->id]);
    $orchestra->speelperiodes()->create([
        'van' => now(),
        'piece_id' => $piece->id,
        'tot' => now()->addMonth()->toDateString(),
    ]);

    $session = [
        'roles' => ['member'],
        'resolved_assignments' => [
            ['orchestra_id' => $orchestra->id, 'instrument_type_id' => $instrumentType->id],
        ],
    ];

    $this->actingAs($user)
        ->withSession($session)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('orchestraGroups', 1)
            ->has('orchestraGroups.0.pieces', 1)
            ->where('orchestraGroups.0.pieces.0.id', $piece->id)
        );
});

it('hides pieces with a past end date on the dashboard', function () {
    $user = User::factory()->create();
    $orchestra = Orchestra::factory()->create();
    $family = InstrumentFamily::factory()->create();
    $instrumentType = InstrumentType::factory()->create(['instrument_family_id' => $family->id]);

    $piece = Piece::factory()->create(['title' => 'Past End Date Piece']);
    Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $instrumentType->id]);
    $orchestra->speelperiodes()->create([
        'van' => now(),
        'piece_id' => $piece->id,
        'tot' => '2025-01-01',
    ]);

    $session = [
        'roles' => ['member'],
        'resolved_assignments' => [
            ['orchestra_id' => $orchestra->id, 'instrument_type_id' => $instrumentType->id],
        ],
    ];

    $this->actingAs($user)
        ->withSession($session)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('orchestraGroups', 1)
            ->has('orchestraGroups.0.pieces', 0)
        );
});

it('offers the uploaded mp3 and every concert recording on the dashboard', function () {
    $user = User::factory()->create();
    $orchestra = Orchestra::factory()->create(['name' => 'Harmonie orkest']);
    $instrumentType = InstrumentType::factory()->create(['instrument_family_id' => InstrumentFamily::factory()->create()->id]);

    $piece = Piece::factory()->create(['audio_file_path' => 'pieces/1/audio.mp3']);
    Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $instrumentType->id]);
    $orchestra->speelperiodes()->create(['van' => now(), 'piece_id' => $piece->id]);
    $piece->recordings()->create(['title' => '7. Ere zij God', 'file_path' => 'recordings/b.mp3', 'recorded_on' => '2026-12-19', 'occasion' => 'Haarlem Bavo', 'track_number' => 7, 'orchestra_id' => $orchestra->id]);
    $piece->recordings()->create(['title' => '2. Nu zijt wellekome', 'file_path' => 'recordings/a.mp3', 'recorded_on' => '2026-12-19', 'occasion' => 'Haarlem Bavo', 'track_number' => 2, 'orchestra_id' => $orchestra->id]);

    $this->actingAs($user)
        ->withSession(['roles' => ['member'], 'resolved_assignments' => [['orchestra_id' => $orchestra->id, 'instrument_type_id' => $instrumentType->id]]])
        ->get('/')
        ->assertInertia(fn ($page) => $page
            ->where('orchestraGroups.0.pieces.0.audio_tracks', fn ($tracks) => collect($tracks)->map(fn ($t) => [$t['title'], $t['orchestra']])->all() === [
                [null, null],
                ['2. Nu zijt wellekome', 'Harmonie orkest'],
                ['7. Ere zij God', 'Harmonie orkest'],
            ])
        );
});
