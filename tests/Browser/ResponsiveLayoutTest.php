<?php

use App\Models\InstrumentFamily;
use App\Models\InstrumentType;
use App\Models\Orchestra;
use App\Models\Part;
use App\Models\Piece;
use App\Models\User;
use Spatie\Permission\Models\Permission;

const ADMIN_PERMISSIONS = [
    'create muziekstukken', 'edit muziekstukken', 'delete muziekstukken',
    'create partijen', 'edit partijen', 'delete partijen', 'download-all partijen',
    'manage-instrument-types', 'manage-genres', 'manage-music-types',
    'manage-instrument-aliases', 'view-download-logs',
];

/**
 * True when nothing sticks out past the viewport's right edge and no element's content
 * spills out of its own box (text squeezed out of a shrunken flex item). Content inside
 * a horizontally scrollable container, such as a wide table, is allowed to.
 */
function noHorizontalOverflow(string $root = 'main'): string
{
    return <<<JS
        [...document.querySelectorAll('{$root} *')].every((el) => {
            if (el.closest('.overflow-auto, .overflow-x-auto')) return true;
            const rect = el.getBoundingClientRect();
            if (rect.width === 0) return true;
            if (rect.right > window.innerWidth + 1) return false;
            if (['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return true;
            const style = getComputedStyle(el);
            if (style.overflowX !== 'visible' || style.textOverflow === 'ellipsis') return true;
            return el.scrollWidth <= el.clientWidth + 1;
        })
        JS;
}

/**
 * Inertia loads the page component after the load event, so the browser assertions,
 * which do not wait, would see an empty page. Resolves once the layout has rendered.
 */
const RENDERED = <<<'JS'
    new Promise((resolve) => {
        const check = () => document.querySelector('main :is(h1, h2)')
            ? requestAnimationFrame(() => resolve(true))
            : requestAnimationFrame(check);
        check();
    })
    JS;

/**
 * An admin with every permission, assigned to Klarinet in an orchestra that plays
 * three digital pieces. Returns the browser login URL and the first piece.
 *
 * @return array{0: string, 1: Piece}
 */
function seedLibrary(): array
{
    $orchestra = Orchestra::factory()->create(['name' => 'Harmonie orkest', 'abbreviation' => 'HO']);
    $family = InstrumentFamily::factory()->create(['name' => 'Klarinetten']);
    $types = collect(['Klarinet', 'Basklarinet', 'Hobo'])->map(
        fn (string $name) => InstrumentType::factory()->create(['name' => $name, 'instrument_family_id' => $family->id]),
    );

    $pieces = collect(['Alpha', 'Bravo', 'Charlie'])->map(fn (string $title) => Piece::factory()->create([
        'title' => "{$title} Ouverture met een vrij lange titel",
        'composer' => 'Johan de Meij',
        'arranger' => 'Jan van der Roost',
        'status' => 'digitaal',
        'audio_youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]));

    foreach ($pieces as $piece) {
        $piece->speelperiodes()->create(['van' => now(), 'orchestra_id' => $orchestra->id]);
        foreach ($types as $type) {
            Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $type->id]);
        }
    }

    foreach (ADMIN_PERMISSIONS as $permission) {
        Permission::findOrCreate($permission);
    }
    $user = User::factory()->create(['oidc_roles' => ['admin']]);
    $user->givePermissionTo(ADMIN_PERMISSIONS);

    $login = browserLogin($user, [
        'roles' => ['admin'],
        'resolved_assignments' => [['orchestra_id' => $orchestra->id, 'instrument_type_id' => $types[0]->id]],
    ]);

    return [$login, $pieces[0]];
}

it('fits every page within the viewport', function (string $device) {
    [$login, $piece] = seedLibrary();
    $page = visit($login)->on()->{$device}();

    foreach ([
        '/',
        '/muziekstukken',
        "/muziekstukken/{$piece->id}",
        "/muziekstukken/{$piece->id}/edit",
        '/muziekstukken/create',
        '/admin/roles',
        '/admin/instrument-types',
        '/admin/genres',
        '/admin/music-types',
        '/admin/instrument-aliases',
        '/admin/download-logs',
    ] as $url) {
        $page->navigate($url)
            ->assertScript(RENDERED)
            ->assertNoJavaScriptErrors()
            ->assertScript(noHorizontalOverflow());
    }
})->with(['mobile', 'desktop']);

it('lists pieces as cards with a sort control on mobile', function () {
    [$login] = seedLibrary();

    visit($login)->on()->mobile()
        ->navigate('/muziekstukken')
        ->assertScript(RENDERED)
        ->assertVisible('@piece-cards')
        ->assertMissing('@piece-table')
        ->assertSeeIn('@piece-cards', 'Alpha Ouverture')
        ->assertSeeIn('@piece-cards', 'Johan de Meij')
        ->assertSeeIn('@piece-cards', 'HO')
        ->select('#mobile-sort', 'composer')
        ->assertQueryStringHas('sort', 'composer')
        ->assertQueryStringHas('direction', 'asc')
        ->click('@sort-direction')
        ->assertQueryStringHas('direction', 'desc')
        ->assertNoJavaScriptErrors();
});

it('lists pieces in a sortable table on desktop', function () {
    [$login] = seedLibrary();

    visit($login)->on()->desktop()
        ->navigate('/muziekstukken')
        ->assertScript(RENDERED)
        ->assertVisible('@piece-table')
        ->assertMissing('@piece-cards')
        ->assertMissing('#mobile-sort')
        ->assertSeeIn('@piece-table', 'Alpha Ouverture')
        ->click('[data-testid=piece-table] button:has-text("Componist")')
        ->assertQueryStringHas('sort', 'composer')
        ->assertNoJavaScriptErrors();
});

it('stacks the extra filters on mobile and lays them out in a row on desktop', function (string $device, string $display) {
    [$login] = seedLibrary();

    visit($login)->on()->{$device}()
        ->navigate('/muziekstukken')
        ->assertScript(RENDERED)
        ->click('Meer filters')
        ->assertVisible('@more-filters')
        ->assertScript("getComputedStyle(document.querySelector('[data-testid=more-filters]')).display", $display)
        ->assertScript(noHorizontalOverflow());
})->with([
    'mobile' => ['mobile', 'grid'],
    'desktop' => ['desktop', 'flex'],
]);

it('keeps the parts filter dialog on screen', function (string $device) {
    [$login] = seedLibrary();

    visit($login)->on()->{$device}()
        ->navigate('/muziekstukken')
        ->assertScript(RENDERED)
        ->click('Filteren op partijen')
        ->assertVisible('[role=dialog]')
        ->assertScript(<<<'JS'
            (() => {
                const rect = document.querySelector('[role=dialog]').getBoundingClientRect();
                return rect.left >= 0 && rect.top >= 0
                    && rect.right <= window.innerWidth && rect.bottom <= window.innerHeight;
            })()
            JS)
        ->assertScript(noHorizontalOverflow('[role=dialog]'));
})->with(['mobile', 'desktop']);

it('opens the navigation from the header on mobile', function () {
    [$login] = seedLibrary();

    visit($login)->on()->mobile()
        ->navigate('/')
        ->assertScript(RENDERED)
        ->assertDontSee('Alle Muziekstukken')
        ->click('[data-sidebar=trigger]')
        ->assertSee('Alle Muziekstukken')
        ->assertSee('Instrumentsoorten');
});

it('shows the navigation sidebar on desktop', function () {
    [$login] = seedLibrary();

    visit($login)->on()->desktop()
        ->navigate('/')
        ->assertScript(RENDERED)
        ->assertSee('Alle Muziekstukken')
        ->assertSee('Instrumentsoorten');
});

it('fits the print dialog for a full band on screen and scrolls only its parts list', function (string $device, ?array $size) {
    [$login, $piece] = seedLibrary();
    $families = [
        'Klarinetten' => ['Es-klarinet', 'Bes-klarinet', 'Alt-klarinet', 'Basklarinet', 'Contrabasklarinet'],
        'Saxofoons' => ['Sopraansaxofoon', 'Altsaxofoon', 'Tenorsaxofoon', 'Baritonsaxofoon'],
        'Hoog koper' => ['Bes-trompet', 'Bugel', 'Hoorn in F', 'Kornet'],
        'Laag koper' => ['Trombone', 'Bastrombone', 'Euphonium', 'Bariton', 'Bes-bas', 'Es-bas'],
        'Houtblazers' => ['Piccolo', 'Dwarsfluit', 'Hobo', 'Engelse hoorn', 'Fagot', 'Contrafagot'],
        'Slagwerk' => ['Pauken', 'Kleine trom', 'Grote trom', 'Mallets', 'Drumstel'],
    ];
    foreach ($families as $familyName => $typeNames) {
        $family = InstrumentFamily::factory()->create(['name' => $familyName]);
        foreach ($typeNames as $typeName) {
            $type = InstrumentType::factory()->create(['name' => $typeName, 'instrument_family_id' => $family->id]);
            foreach ([1, 2, 3] as $voice) {
                Part::factory()->create(['piece_id' => $piece->id, 'instrument_type_id' => $type->id, 'voice' => $voice]);
            }
        }
    }

    $page = visit($login)->on()->{$device}();
    if ($size) {
        $page->resize(...$size);
    }

    $page->navigate("/muziekstukken/{$piece->id}")
        ->assertScript(RENDERED)
        ->click('Drukklaar maken')
        ->assertVisible('[role=dialog]')
        ->assertScript(<<<'JS'
            (() => {
                const dialog = document.querySelector('[role=dialog]');
                const rect = dialog.getBoundingClientRect();
                return rect.left >= 0 && rect.top >= 0
                    && rect.right <= window.innerWidth && rect.bottom <= window.innerHeight
                    && dialog.scrollHeight <= dialog.clientHeight + 1;
            })()
            JS)
        ->assertScript(noHorizontalOverflow('[role=dialog]'))
        ->assertVisible('[role=dialog] >> text=Genereer PDF')
        ->assertNoJavaScriptErrors();
})->with([
    'mobile' => ['mobile', null],
    'laptop' => ['desktop', [1280, 720]],
    'desktop' => ['desktop', null],
]);
