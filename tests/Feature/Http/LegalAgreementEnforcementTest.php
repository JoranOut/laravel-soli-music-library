<?php

use App\Models\Part;
use App\Models\Piece;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Storage::fake('sheets');
    Permission::findOrCreate('download-all partijen');

    $this->piece = Piece::factory()->create(['audio_file_path' => 'pieces/audio.mp3']);
    $this->part = Part::factory()->create(['piece_id' => $this->piece->id]);
    Storage::disk('sheets')->put($this->part->file_path, 'pdf-content');
    Storage::disk('sheets')->put('pieces/audio.mp3', 'mp3-content');
});

function memberWithAgreement(bool $accepted): User
{
    $factory = User::factory();
    $user = ($accepted ? $factory : $factory->withoutLegalAgreement())->create();
    $user->givePermissionTo('download-all partijen');

    return $user;
}

function signedFileUrls(Part $part, Piece $piece): array
{
    return [
        'download' => URL::temporarySignedRoute('parts.download', now()->addHour(), ['part' => $part->id]),
        'view' => URL::temporarySignedRoute('parts.view', now()->addHour(), ['part' => $part->id, 'filename' => 'x.pdf']),
        'audio' => URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHour(), ['piece' => $piece->id]),
    ];
}

it('refuses signed URLs as JSON before the agreement is accepted', function (string $endpoint) {
    $this->actingAs(memberWithAgreement(false))
        ->withSession(['roles' => ['admin']])
        ->getJson("/parts/{$this->part->id}/{$endpoint}")
        ->assertForbidden()
        ->assertJsonStructure(['message']);
})->with(['download-url', 'view-url']);

it('sends a browser back to the agreement before serving files', function (string $kind) {
    $url = signedFileUrls($this->part, $this->piece)[$kind];

    $this->actingAs(memberWithAgreement(false))
        ->withSession(['roles' => ['admin']])
        ->get($url)
        ->assertRedirect('/');
})->with(['download', 'view', 'audio']);

it('answers fetch() from the batch print with 403', function () {
    $url = signedFileUrls($this->part, $this->piece)['download'];

    $this->actingAs(memberWithAgreement(false))
        ->withSession(['roles' => ['admin']])
        ->get($url, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->assertForbidden();
});

it('does not log a download before the agreement is accepted', function () {
    $user = memberWithAgreement(false);

    $this->actingAs($user)
        ->withSession(['roles' => ['admin']])
        ->get(signedFileUrls($this->part, $this->piece)['download']);

    expect($user->downloadLogs()->count())->toBe(0);
});

it('serves files once the agreement is accepted', function () {
    $user = memberWithAgreement(true);
    $urls = signedFileUrls($this->part, $this->piece);

    foreach (['download-url', 'view-url'] as $endpoint) {
        $this->actingAs($user)->withSession(['roles' => ['admin']])
            ->getJson("/parts/{$this->part->id}/{$endpoint}")
            ->assertOk();
    }

    foreach ($urls as $url) {
        $this->actingAs($user)->withSession(['roles' => ['admin']])->get($url)->assertOk();
    }
});

it('lets a user download right after accepting', function () {
    $user = memberWithAgreement(false);

    $this->actingAs($user)->withSession(['roles' => ['admin']])
        ->post('/legal-agreement/accept')
        ->assertRedirect();

    $this->actingAs($user->fresh())->withSession(['roles' => ['admin']])
        ->getJson("/parts/{$this->part->id}/download-url")
        ->assertOk();
});
