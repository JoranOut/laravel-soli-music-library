<?php

use App\Services\Recordings\RecordingMatcher;

function matcher(array $titles): RecordingMatcher
{
    return new RecordingMatcher(collect($titles)->map(fn ($t, $i) => is_array($t) ? ['id' => $i + 1, ...$t] : ['id' => $i + 1, 'title' => $t]));
}

it('links a track title to the piece it names', function (string $track, string $piece) {
    $m = matcher([$piece, 'Something Else Entirely']);

    expect($m->match($track)['piece_id'])->toBe(1);
})->with([
    'case and punctuation' => ["One o'clock jump", 'One O,Clock Jump'],
    'typo' => ['Walzing cat', 'The Waltzing Cat'],
    'missing words' => ['The mouse detective', 'The Great Mouse Detective'],
    'medley suffix' => ['Simon and Carfunkel medley', 'Simon and Garfunkel'],
    'movement list' => ['Symphonic Dances 1, 2, 4 en 3', 'Symphonic Dances'],
    'parenthetical' => ['Three Views of a Journey (deel 1 en 3)', 'Three views of a journey'],
    'highlights prefix' => ['La la land', 'Highlights from La La Land'],
    'split word' => ['Winter wonder land', 'Our Winter Wonderland'],
    'xmas' => ['Xmas Snow Songs', 'Christmas Snow Songs'],
]);

it('leaves a track unlinked when nothing is close enough', function (string $track) {
    expect(matcher(['Let it Snow', 'Adagio', 'Dance Fever'])->match($track)['piece_id'])->toBeNull();
})->with(['Let it grow', 'Fever', 'Toegift', 'Deel 1', 'Intro']);

it('picks the arrangement the orchestra plays or bought when titles tie', function () {
    $m = matcher([
        ['title' => 'Copacabana', 'bought_for' => 'Alle Orkesten'],
        ['title' => 'Copacabana', 'bought_for' => 'Harmonie orkest'],
        ['title' => 'Caravan', 'orchestra_ids' => [8]],
        ['title' => 'Caravan', 'orchestra_ids' => [2]],
    ]);

    expect($m->match('Copacabana', 8, 'Harmonie orkest')['piece_id'])->toBe(2)
        ->and($m->match('Caravan', 8, 'Harmonie orkest')['piece_id'])->toBe(3)
        ->and($m->match('Copacabana', 2, 'Bigband'))->toMatchArray(['piece_id' => null, 'candidates' => [1, 2]]);
});
