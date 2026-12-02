<?php

use App\Models\InstrumentType;
use App\Models\Orchestra;
use App\Models\Piece;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Session for a conductor assigned to a fresh orchestra that currently plays the given pieces.
 *
 * @return array{roles: string[], resolved_assignments: array<int, array{orchestra_id: int, instrument_type_id: int}>}
 */
function dirigentSession(Piece ...$pieces): array
{
    $orchestra = Orchestra::factory()->create();

    foreach ($pieces as $piece) {
        $piece->speelperiodes()->create(['van' => now(), 'orchestra_id' => $orchestra->id]);
    }

    return [
        'roles' => ['dirigent'],
        'resolved_assignments' => [
            ['orchestra_id' => $orchestra->id, 'instrument_type_id' => InstrumentType::factory()->create()->id],
        ],
    ];
}
