<?php

namespace App\Http\Controllers\Muziekstukken;

use App\Http\Controllers\Controller;
use App\Models\Genre;
use App\Models\InstrumentType;
use App\Models\MusicType;
use App\Models\Orchestra;
use App\Models\Piece;
use App\Services\MusicAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PieceController extends Controller
{
    public function index(Request $request): Response
    {
        $access = app(MusicAccessService::class);
        $canEdit = $access->isEditor();

        $query = $access->scopeAccessiblePieces(Piece::with('orchestras')->withCount('parts'));

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('composer', 'like', "%{$search}%")
                    ->orWhere('archive_number', 'like', "%{$search}%");
            });
        }

        if ($orchestraId = $request->input('orchestra')) {
            if ($request->boolean('include_past_speelperiodes')) {
                $query->whereHas('speelperiodes', fn ($q) => $q->where('orchestra_id', $orchestraId));
            } else {
                $query->whereHas('orchestras', fn ($q) => $q->where('orchestras.id', $orchestraId));
            }
        }

        if ($instruments = $request->input('instruments')) {
            // Format: "ID:VOICE,ID:VOICE" or legacy "ID,ID,ID"
            foreach (explode(',', $instruments) as $entry) {
                $parts = explode(':', $entry);
                $typeId = (int) $parts[0];
                $minVoice = isset($parts[1]) ? (int) $parts[1] : 1;

                $query->whereHas('parts', function ($q) use ($typeId, $minVoice) {
                    $q->where('instrument_type_id', $typeId);
                    if ($minVoice > 1) {
                        $q->where('voice', '>=', $minVoice);
                    }
                });
            }
        }

        if ($composer = $request->input('composer')) {
            $query->where('composer', $composer);
        }

        if ($arranger = $request->input('arranger')) {
            $query->where('arranger', $arranger);
        }

        if ($publisher = $request->input('publisher')) {
            $query->where('publisher', $publisher);
        }

        if ($musicType = $request->input('music_type')) {
            $query->where('music_type', $musicType);
        }

        if ($genre = $request->input('genre')) {
            $query->whereJsonContains('genre', $genre);
        }

        if ($difficulty = $request->input('difficulty')) {
            $query->where('difficulty', $difficulty);
        }

        if ($boughtFor = $request->input('bought_for')) {
            $query->where('bought_for', $boughtFor);
        }

        if ($boughtForOccasion = $request->input('bought_for_occasion')) {
            $query->where('bought_for_occasion', $boughtForOccasion);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        // A piece has audio when it has an uploaded mp3 or a YouTube link.
        $audio = $request->input('audio');
        if ($audio === 'with') {
            $query->where(fn ($q) => $q->whereNotNull('audio_file_path')->orWhere(fn ($q) => $q->whereNotNull('audio_youtube_url')->where('audio_youtube_url', '!=', '')));
        } elseif ($audio === 'without') {
            $query->whereNull('audio_file_path')->where(fn ($q) => $q->whereNull('audio_youtube_url')->orWhere('audio_youtube_url', ''));
        }

        if ($buyDateFrom = $request->input('buy_date_from')) {
            $query->where('buy_date', '>=', $buyDateFrom);
        }

        if ($buyDateTo = $request->input('buy_date_to')) {
            $query->where('buy_date', '<=', $buyDateTo);
        }

        [$sort, $direction] = $this->applySort($query, $request);

        $perPage = in_array((int) $request->input('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->input('per_page') : self::PER_PAGE_OPTIONS[0];

        $pieces = $query->paginate($perPage)->withQueryString()->through(fn ($piece) => array_merge(
            $piece->toArray(),
            [
                'audio_url' => $piece->audio_file_path
                    ? URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHours(2), ['piece' => $piece->id])
                    : null,
            ],
        ));

        return Inertia::render('muziekstukken/index', [
            'pieces' => $pieces,
            'orchestras' => Orchestra::where('is_active', true)->orderBy('sort_order')->get(),
            'instrumentTypes' => InstrumentType::with('instrumentFamily')->orderBy('sort_order')->get(),
            'filterOptions' => [
                'composers' => Piece::whereNotNull('composer')->where('composer', '!=', '')->distinct()->pluck('composer')->sort()->values(),
                'arrangers' => Piece::whereNotNull('arranger')->where('arranger', '!=', '')->distinct()->pluck('arranger')->sort()->values(),
                'publishers' => Piece::whereNotNull('publisher')->where('publisher', '!=', '')->distinct()->pluck('publisher')->sort()->values(),
                'musicTypes' => MusicType::orderBy('sort_order')->pluck('name'),
                'genres' => Genre::orderBy('sort_order')->pluck('name'),
                'difficulties' => Piece::whereNotNull('difficulty')->where('difficulty', '!=', '')->distinct()->pluck('difficulty')->sort()->values(),
                'boughtFors' => Piece::whereNotNull('bought_for')->where('bought_for', '!=', '')->distinct()->pluck('bought_for')->sort()->values(),
                'boughtForOccasions' => Piece::whereNotNull('bought_for_occasion')->where('bought_for_occasion', '!=', '')->distinct()->pluck('bought_for_occasion')->sort()->values(),
                'statuses' => Piece::whereNotNull('status')->where('status', '!=', '')->distinct()->pluck('status')->sort()->values(),
            ],
            'sort' => ['column' => $sort, 'direction' => $direction],
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'filters' => $request->only(['search', 'orchestra', 'include_past_speelperiodes', 'instruments', 'composer', 'arranger', 'publisher', 'music_type', 'genre', 'difficulty', 'bought_for', 'bought_for_occasion', 'status', 'audio', 'buy_date_from', 'buy_date_to']),
            'canEdit' => $canEdit,
            'canEditSpeelperiodes' => auth()->user()?->can('edit speelperiode') ?? false,
        ]);
    }

    private const PER_PAGE_OPTIONS = [20, 50, 100];

    private const SORTABLE = ['archive_number', 'title', 'composer', 'arranger', 'publisher', 'music_type', 'difficulty', 'buy_date', 'audio'];

    /**
     * Empty values sort last in both directions, and id breaks ties so paging stays stable.
     *
     * @return array{0: string, 1: string}
     */
    private function applySort(Builder $query, Request $request): array
    {
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'title';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        // Ascending puts pieces with audio first; title orders each group.
        if ($sort === 'audio') {
            $query->orderByRaw("(audio_file_path IS NOT NULL OR COALESCE(audio_youtube_url, '') != '') ".($direction === 'asc' ? 'desc' : 'asc'))
                ->orderBy('title')
                ->orderBy('id');

            return [$sort, $direction];
        }

        $query->orderByRaw($sort === 'buy_date' ? 'buy_date IS NULL' : "{$sort} IS NULL OR {$sort} = ''");
        if ($sort === 'archive_number') {
            $query->orderByRaw("archive_number NOT REGEXP '^[0-9]+$'")
                ->orderByRaw("CAST(archive_number AS UNSIGNED) {$direction}");
        }
        $query->orderBy($sort, $direction)->orderBy('id', $direction);

        return [$sort, $direction];
    }

    public function show(Piece $piece): Response
    {
        $access = app(MusicAccessService::class);
        abort_unless($access->canAccessPiece($piece), 403);

        $piece->load(['orchestras', 'speelperiodes.orchestra']);

        $downloadableIds = $access->visibleParts($piece)->pluck('id')->toArray();
        $allParts = $piece->parts()->with('instrumentType.instrumentFamily')->get();
        // Conductors see every part so they know what is available, but only download what visibleParts allows.
        $displayParts = $access->isDirigent()
            ? $allParts
            : $allParts->where('is_conductor', true)
                ->merge($allParts->whereIn('id', $downloadableIds))
                ->unique('id');

        $parts = $displayParts->values()->map(fn ($part) => [
            ...$part->toArray(),
            'download_url' => in_array($part->id, $downloadableIds) && $part->file_path
                ? URL::temporarySignedRoute('parts.download', now()->addHours(2), ['part' => $part->id])
                : null,
            'view_url' => in_array($part->id, $downloadableIds) && $part->file_path
                ? URL::temporarySignedRoute('parts.view', now()->addHours(2), ['part' => $part->id, 'filename' => PartController::displayName($part)])
                : null,
        ]);

        $audioUrl = $piece->audio_file_path
            ? URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHours(2), ['piece' => $piece->id])
            : null;

        $canEdit = $access->isEditor() || $access->isDirigent();

        return Inertia::render('muziekstukken/show', [
            'piece' => $piece,
            'parts' => $parts,
            'audioUrl' => $audioUrl,
            'instrumentTypes' => InstrumentType::with('instrumentFamily')->orderBy('sort_order')->get(),
            'canEdit' => $canEdit,
            'canEditSpeelperiodes' => auth()->user()?->can('edit speelperiode') ?? false,
            'canCreateSpeelperiodes' => auth()->user()?->can('create speelperiode') ?? false,
            'orchestras' => Orchestra::where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function suggestions(): JsonResponse
    {
        return response()->json([
            'genres' => Genre::orderBy('sort_order')->pluck('name'),
            'musicTypes' => MusicType::orderBy('sort_order')->pluck('name'),
        ]);
    }

    public function create(): Response
    {
        $suggestions = $this->getSuggestions();

        $lastNumber = (int) Piece::withTrashed()
            ->whereNotNull('archive_number')
            ->whereRaw('archive_number REGEXP "^[0-9]+$"')
            ->max(DB::raw('CAST(archive_number AS UNSIGNED)'));

        $nextArchiveNumber = (string) ($lastNumber + 1);

        return Inertia::render('muziekstukken/create', [
            'orchestras' => Orchestra::where('is_active', true)->orderBy('sort_order')->get(),
            'nextArchiveNumber' => $nextArchiveNumber,
            'genreSuggestions' => $suggestions['genres'],
            'musicTypeSuggestions' => $suggestions['musicTypes'],
            'composerSuggestions' => $suggestions['composers'],
            'arrangerSuggestions' => $suggestions['arrangers'],
            'publisherSuggestions' => $suggestions['publishers'],
            'difficultySuggestions' => $suggestions['difficulties'],
            'boughtForSuggestions' => $suggestions['boughtFors'],
            'boughtForOccasionSuggestions' => $suggestions['boughtForOccasions'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'composer' => ['nullable', 'string', 'max:255'],
            'arranger' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'difficulty' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'bought_for' => ['nullable', 'string', 'max:255'],
            'bought_for_occasion' => ['nullable', 'string', 'max:255'],
            'buy_date' => ['nullable', 'date'],
            'genre' => ['nullable', 'array'],
            'genre.*' => ['string', 'max:255'],
            'music_type' => ['nullable', 'string', 'max:255'],
            'archive_number' => ['nullable', 'string', 'max:255', 'unique:pieces,archive_number'],
            'status' => ['nullable', 'string', 'max:255'],
            'audio_youtube_url' => ['nullable', 'url', 'max:500'],
            'orchestras' => ['nullable', 'array'],
            'orchestras.*' => ['integer', 'exists:orchestras,id'],
        ], [
            'archive_number.unique' => __('This archive number is already in use.'),
        ]);

        $piece = Piece::create(collect($validated)->except('orchestras')->toArray());

        foreach ($validated['orchestras'] ?? [] as $orchestraId) {
            $piece->speelperiodes()->create(['orchestra_id' => $orchestraId, 'van' => now()]);
        }

        return redirect("/muziekstukken/{$piece->id}/edit");
    }

    public function edit(Piece $piece): Response
    {
        $access = app(MusicAccessService::class);
        abort_unless($access->canAccessPiece($piece), 403);

        $canEditAllFields = $access->isEditor();

        $piece->load(['orchestras', 'speelperiodes.orchestra', 'parts.instrumentType.instrumentFamily']);

        $piece->parts->transform(function ($part) {
            $part->view_url = $part->file_path
                ? URL::temporarySignedRoute('parts.view', now()->addHours(2), ['part' => $part->id, 'filename' => PartController::displayName($part)])
                : null;

            return $part;
        });

        $suggestions = $this->getSuggestions();

        $audioUrl = $piece->audio_file_path
            ? URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHours(2), ['piece' => $piece->id])
            : null;

        $props = [
            'piece' => $piece,
            'audioUrl' => $audioUrl,
            'orchestras' => Orchestra::where('is_active', true)->orderBy('sort_order')->get(),
            'canEditAllFields' => $canEditAllFields,
            'isAdmin' => $access->isAdmin(),
            'canEditSpeelperiodes' => auth()->user()?->can('edit speelperiode') ?? false,
            'canArchive' => $canEditAllFields,
            'genreSuggestions' => $suggestions['genres'],
            'musicTypeSuggestions' => $suggestions['musicTypes'],
            'composerSuggestions' => $suggestions['composers'],
            'arrangerSuggestions' => $suggestions['arrangers'],
            'publisherSuggestions' => $suggestions['publishers'],
            'difficultySuggestions' => $suggestions['difficulties'],
            'boughtForSuggestions' => $suggestions['boughtFors'],
            'boughtForOccasionSuggestions' => $suggestions['boughtForOccasions'],
        ];

        if ($canEditAllFields) {
            $props['instrumentTypes'] = InstrumentType::with('instrumentFamily')
                ->orderBy('sort_order')
                ->get();
        }

        return Inertia::render('muziekstukken/edit', $props);
    }

    public function update(Request $request, Piece $piece): RedirectResponse
    {
        $access = app(MusicAccessService::class);
        abort_unless($access->canAccessPiece($piece), 403);

        if ($access->isEditor()) {
            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'composer' => ['nullable', 'string', 'max:255'],
                'arranger' => ['nullable', 'string', 'max:255'],
                'publisher' => ['nullable', 'string', 'max:255'],
                'difficulty' => ['nullable', 'string', 'max:255'],
                'notes' => ['nullable', 'string'],
                'bought_for' => ['nullable', 'string', 'max:255'],
                'bought_for_occasion' => ['nullable', 'string', 'max:255'],
                'buy_date' => ['nullable', 'date'],
                'genre' => ['nullable', 'array'],
                'genre.*' => ['string', 'max:255'],
                'music_type' => ['nullable', 'string', 'max:255'],
                'archive_number' => ['nullable', 'string', 'max:255', "unique:pieces,archive_number,{$piece->id}"],
                'status' => ['nullable', 'string', 'max:255'],
                'audio_youtube_url' => ['nullable', 'url', 'max:500'],
                'speelperiodes' => ['nullable', 'array'],
                'speelperiodes.*.id' => ['nullable', 'integer'],
                'speelperiodes.*.orchestra_id' => ['required', 'integer', 'exists:orchestras,id'],
                'speelperiodes.*.van' => ['nullable', 'date'],
                'speelperiodes.*.tot' => ['nullable', 'date'],
                'speelperiodes.*.details' => ['nullable', 'string'],
                'parts' => ['nullable', 'array'],
                'parts.*.id' => ['required', 'integer'],
                'parts.*.instrument_type_id' => ['required', 'integer', 'exists:instrument_types,id'],
                'parts.*.is_conductor' => ['required', 'boolean'],
                'parts.*.voice' => ['nullable', 'integer', 'min:1'],
                'parts.*.amount_bought' => ['nullable', 'integer', 'min:0'],
                'parts.*.note' => ['nullable', 'string', 'max:20'],
                'matrix_parts' => ['nullable', 'array'],
                'matrix_parts.*.instrument_type_id' => ['required', 'integer', 'exists:instrument_types,id'],
                'matrix_parts.*.is_conductor' => ['required', 'boolean'],
                'matrix_parts.*.voice' => ['nullable', 'integer', 'min:1'],
                'matrix_parts.*.note' => ['nullable', 'string', 'max:20'],
                'matrix_parts.*.amount_bought' => ['required', 'integer', 'min:0'],
            ], [
                'archive_number.unique' => __('This archive number is already in use.'),
            ]);

            $piece->update(collect($validated)->except('speelperiodes', 'parts', 'matrix_parts')->toArray());

            if (auth()->user()?->can('edit speelperiode')) {
                $this->syncSpeelperiodes($piece, $validated['speelperiodes'] ?? []);
            }

            foreach ($validated['parts'] ?? [] as $partData) {
                $piece->parts()->where('id', $partData['id'])->firstOrFail()->update([
                    'instrument_type_id' => $partData['instrument_type_id'],
                    'is_conductor' => $partData['is_conductor'],
                    'voice' => $partData['voice'] ?? null,
                    'amount_bought' => $partData['amount_bought'] ?? null,
                    'note' => $partData['note'] ?? null,
                ]);
            }

            // Sync matrix parts (fileless) — only when status is not digitaal
            $status = $validated['status'] ?? $piece->status;
            if ($status !== 'digitaal' && ! empty($validated['matrix_parts'])) {
                $this->syncMatrixParts($piece, $validated['matrix_parts']);
            }
        } elseif (auth()->user()?->can('edit speelperiode')) {
            // Non-editor with speelperiode permission: can only update speelperiodes
            $validated = $request->validate([
                'speelperiodes' => ['nullable', 'array'],
                'speelperiodes.*.id' => ['nullable', 'integer'],
                'speelperiodes.*.orchestra_id' => ['required', 'integer', 'exists:orchestras,id'],
                'speelperiodes.*.van' => ['nullable', 'date'],
                'speelperiodes.*.tot' => ['nullable', 'date'],
                'speelperiodes.*.details' => ['nullable', 'string'],
            ]);

            $this->syncSpeelperiodes($piece, $validated['speelperiodes'] ?? []);
        }

        return redirect()->route('muziekstukken.show', $piece);
    }

    public function storeSpeelperiode(Request $request, Piece $piece): RedirectResponse
    {
        abort_unless(app(MusicAccessService::class)->canAccessPiece($piece), 403);

        $validated = $request->validate([
            'orchestra_id' => ['required', 'integer', 'exists:orchestras,id'],
            'van' => ['nullable', 'date'],
            'tot' => ['nullable', 'date'],
            'details' => ['nullable', 'string'],
        ]);

        $piece->speelperiodes()->create($validated);

        return back();
    }

    public function archive(Piece $piece): RedirectResponse
    {
        $piece->delete();

        return redirect('/muziekstukken');
    }

    public function restore(int $piece): RedirectResponse
    {
        $piece = Piece::withTrashed()->findOrFail($piece);
        $piece->restore();

        return redirect("/muziekstukken/{$piece->id}/edit");
    }

    public function destroy(Piece $piece): RedirectResponse
    {
        if ($piece->audio_file_path) {
            Storage::disk('sheets')->delete($piece->audio_file_path);
        }

        foreach ($piece->parts as $part) {
            if ($part->file_path) {
                Storage::disk('sheets')->delete($part->file_path);
            }
        }

        $piece->forceDelete();

        return redirect('/muziekstukken');
    }

    public function updateAudio(Request $request, Piece $piece): RedirectResponse
    {
        $request->validate([
            'audio' => ['required', 'file', 'mimes:mp3', 'max:51200'],
        ]);

        $path = "pieces/{$piece->id}/audio.mp3";

        $request->file('audio')->storeAs(dirname($path), basename($path), 'sheets');

        $piece->update([
            'audio_file_path' => $path,
        ]);

        return back();
    }

    public function deleteAudio(Piece $piece): RedirectResponse
    {
        if ($piece->audio_file_path) {
            Storage::disk('sheets')->delete($piece->audio_file_path);
        }

        $piece->update([
            'audio_file_path' => null,
        ]);

        return back();
    }

    public function streamAudio(Request $request, Piece $piece): StreamedResponse
    {
        abort_unless(app(MusicAccessService::class)->canAccessPiece($piece), 403);
        abort_unless($piece->audio_file_path && Storage::disk('sheets')->exists($piece->audio_file_path), 404);

        $disk = Storage::disk('sheets');
        $size = $disk->size($piece->audio_file_path);
        $headers = [
            'Content-Type' => 'audio/mpeg',
            'Accept-Ranges' => 'bytes',
        ];

        $range = $request->header('Range');
        if ($range && preg_match('/bytes=(\d+)-(\d*)/', $range, $matches)) {
            $start = (int) $matches[1];
            $end = $matches[2] !== '' ? (int) $matches[2] : $size - 1;
            $end = min($end, $size - 1);
            $length = $end - $start + 1;

            $stream = $disk->readStream($piece->audio_file_path);
            fseek($stream, $start);

            return response()->stream(function () use ($stream, $length) {
                $remaining = $length;
                while ($remaining > 0 && ! feof($stream)) {
                    $chunk = fread($stream, min(8192, $remaining));
                    if ($chunk === false) {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
                fclose($stream);
            }, 206, array_merge($headers, [
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
                'Content-Length' => $length,
            ]));
        }

        return $disk->response($piece->audio_file_path, 'audio.mp3', array_merge($headers, [
            'Content-Length' => $size,
        ]));
    }

    /** @param array<int, array{id?: int|null, orchestra_id: int, van?: string|null, tot?: string|null, details?: string|null}> $speelperiodes */
    private function syncSpeelperiodes(Piece $piece, array $speelperiodes): void
    {
        $incomingIds = collect($speelperiodes)->pluck('id')->filter()->toArray();

        if (auth()->user()?->can('delete speelperiode')) {
            $piece->speelperiodes()->whereNotIn('id', $incomingIds)->delete();
        }

        foreach ($speelperiodes as $speelperiodeData) {
            if (! empty($speelperiodeData['id'])) {
                // Update existing
                $piece->speelperiodes()->where('id', $speelperiodeData['id'])->update([
                    'orchestra_id' => $speelperiodeData['orchestra_id'],
                    'van' => $speelperiodeData['van'] ?? null,
                    'tot' => $speelperiodeData['tot'] ?? null,
                    'details' => $speelperiodeData['details'] ?? null,
                ]);
            } else {
                // Create new
                $piece->speelperiodes()->create([
                    'orchestra_id' => $speelperiodeData['orchestra_id'],
                    'van' => $speelperiodeData['van'] ?? null,
                    'tot' => $speelperiodeData['tot'] ?? null,
                    'details' => $speelperiodeData['details'] ?? null,
                ]);
            }
        }
    }

    /**
     * The editor sends a placeholder instrument type for the conductor part, so conductor
     * parts are resynced as one group whatever type they were stored under.
     *
     * @param  array<int, array{instrument_type_id: int, is_conductor: bool, voice: int|null, note?: string|null, amount_bought: int}>  $matrixParts
     */
    private function syncMatrixParts(Piece $piece, array $matrixParts): void
    {
        $grouped = collect($matrixParts)->groupBy(fn ($entry) => $entry['is_conductor'] ? 'conductor' : 'type_'.$entry['instrument_type_id']);

        foreach ($grouped as $key => $entries) {
            $query = $piece->parts()->whereNull('file_path');
            $key === 'conductor'
                ? $query->where('is_conductor', true)
                : $query->where('is_conductor', false)->where('instrument_type_id', $entries->first()['instrument_type_id']);
            $query->delete();

            // Recreate parts with amount > 0
            foreach ($entries as $entry) {
                if ($entry['amount_bought'] > 0) {
                    $piece->parts()->create([
                        'instrument_type_id' => $entry['instrument_type_id'],
                        'is_conductor' => $entry['is_conductor'],
                        'voice' => $entry['voice'] ?? null,
                        'note' => $entry['note'] ?? null,
                        'amount_bought' => $entry['amount_bought'],
                        'file_path' => null,
                        'original_filename' => null,
                    ]);
                }
            }
        }
    }

    private function getSuggestions(): array
    {
        $genres = Genre::orderBy('sort_order')->pluck('name');

        $musicTypes = MusicType::orderBy('sort_order')->pluck('name');

        $composers = Piece::whereNotNull('composer')->where('composer', '!=', '')
            ->distinct()->pluck('composer')->sort()->values();

        $arrangers = Piece::whereNotNull('arranger')->where('arranger', '!=', '')
            ->distinct()->pluck('arranger')->sort()->values();

        $publishers = Piece::whereNotNull('publisher')->where('publisher', '!=', '')
            ->distinct()->pluck('publisher')->sort()->values();

        $difficulties = Piece::whereNotNull('difficulty')->where('difficulty', '!=', '')
            ->distinct()->pluck('difficulty')->sort()->values();

        $boughtFors = Piece::whereNotNull('bought_for')->where('bought_for', '!=', '')
            ->distinct()->pluck('bought_for')->sort()->values();

        $boughtForOccasions = Piece::whereNotNull('bought_for_occasion')->where('bought_for_occasion', '!=', '')
            ->distinct()->pluck('bought_for_occasion')->sort()->values();

        return [
            'genres' => $genres,
            'musicTypes' => $musicTypes,
            'composers' => $composers,
            'arrangers' => $arrangers,
            'publishers' => $publishers,
            'difficulties' => $difficulties,
            'boughtFors' => $boughtFors,
            'boughtForOccasions' => $boughtForOccasions,
        ];
    }
}
