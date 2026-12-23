<?php

use App\Http\Controllers\Admin\AppUpdateController;
use App\Http\Controllers\Admin\DownloadLogController;
use App\Http\Controllers\Admin\GenreController;
use App\Http\Controllers\Admin\InstrumentAliasController;
use App\Http\Controllers\Admin\InstrumentTypeController;
use App\Http\Controllers\Admin\MusicTypeController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Muziekstukken\PartController;
use App\Http\Controllers\Muziekstukken\PieceController;
use App\Http\Middleware\EnsureLegalAgreementAccepted;
use App\Http\Middleware\EnsureUserCanEditPiece;
use App\Http\Middleware\EnsureUserHasMusicAccess;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsEditor;
use App\Http\Middleware\EnsureUserIsEditorOrDirigent;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->middleware('auth');

Route::middleware('throttle:10,1')->group(function () {
    Route::get('/auth/redirect', [AuthController::class, 'redirect'])->name('login');
    Route::get('/auth/callback', [AuthController::class, 'callback']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::post('/legal-agreement/accept', function () {
    $user = request()->user();
    $user->legal_agreement_accepted_at = now();
    $user->save();

    return back();
})->middleware('auth')->name('legal-agreement.accept');

Route::post('locale/{locale}', function (string $locale) {
    if (in_array($locale, ['nl', 'en'])) {
        session()->put('locale', $locale);
    }

    return back();
})->name('locale.switch');

Route::middleware(['auth', 'can:manage-genres'])->group(function () {
    Route::get('/admin/genres', [GenreController::class, 'index'])->name('admin.genres');
    Route::post('/admin/genres', [GenreController::class, 'store'])->name('admin.genres.store');
    Route::put('/admin/genres/{genre}', [GenreController::class, 'update'])->name('admin.genres.update');
    Route::delete('/admin/genres/{genre}', [GenreController::class, 'destroy'])->name('admin.genres.destroy');
});

Route::middleware(['auth', 'can:manage-music-types'])->group(function () {
    Route::get('/admin/music-types', [MusicTypeController::class, 'index'])->name('admin.music-types');
    Route::post('/admin/music-types', [MusicTypeController::class, 'store'])->name('admin.music-types.store');
    Route::put('/admin/music-types/{musicType}', [MusicTypeController::class, 'update'])->name('admin.music-types.update');
    Route::delete('/admin/music-types/{musicType}', [MusicTypeController::class, 'destroy'])->name('admin.music-types.destroy');
});

// Editor-only routes (CRUD) — registered first so /create matches before {piece}.
// The role check is the coarse gate; each route also needs its permission from the role matrix.
Route::middleware(['auth', EnsureUserIsEditor::class])->group(function () {
    Route::get('/muziekstukken/create', [PieceController::class, 'create'])->name('muziekstukken.create')->can('create muziekstukken');
    Route::post('/muziekstukken', [PieceController::class, 'store'])->name('muziekstukken.store')->can('create muziekstukken');
    Route::post('/muziekstukken/{piece}/archive', [PieceController::class, 'archive'])->name('muziekstukken.archive')->can('delete muziekstukken');
    Route::post('/muziekstukken/{piece}/restore', [PieceController::class, 'restore'])->name('muziekstukken.restore')->withTrashed()->can('delete muziekstukken');
    Route::delete('/muziekstukken/{piece}', [PieceController::class, 'destroy'])->name('muziekstukken.destroy')->withTrashed()->can('delete muziekstukken');
    Route::post('/muziekstukken/{piece}/parts', [PartController::class, 'store'])->name('muziekstukken.parts.store')->can('create partijen');
    Route::put('/muziekstukken/{piece}/parts/{part}', [PartController::class, 'update'])->name('muziekstukken.parts.update')->can('edit partijen');
    Route::post('/muziekstukken/{piece}/parts/{part}/duplicate', [PartController::class, 'duplicate'])->name('muziekstukken.parts.duplicate')->can('create partijen');
    Route::delete('/muziekstukken/{piece}/parts/{part}', [PartController::class, 'destroy'])->name('muziekstukken.parts.destroy')->can('delete partijen');
    Route::post('/muziekstukken/{piece}/audio', [PieceController::class, 'updateAudio'])->name('muziekstukken.audio.update')->can('edit muziekstukken');
    Route::delete('/muziekstukken/{piece}/audio', [PieceController::class, 'deleteAudio'])->name('muziekstukken.audio.destroy')->can('edit muziekstukken');
});

// Edit/update — editors AND dirigent (field restrictions enforced in controller)
Route::middleware(['auth', EnsureUserIsEditorOrDirigent::class, EnsureUserCanEditPiece::class])->group(function () {
    Route::get('/muziekstukken/{piece}/edit', [PieceController::class, 'edit'])->name('muziekstukken.edit')->withTrashed();
    Route::put('/muziekstukken/{piece}', [PieceController::class, 'update'])->name('muziekstukken.update')->withTrashed();
});

Route::middleware(['auth', 'can:create speelperiode'])->group(function () {
    Route::post('/muziekstukken/{piece}/speelperiodes', [PieceController::class, 'storeSpeelperiode'])->name('muziekstukken.speelperiodes.store');
});

// Read routes (editors + dirigent + members with assignments)
Route::middleware(['auth', EnsureUserHasMusicAccess::class])->group(function () {
    Route::get('/muziekstukken/suggestions', [PieceController::class, 'suggestions'])->name('muziekstukken.suggestions');
    Route::get('/muziekstukken', [PieceController::class, 'index'])->name('muziekstukken.index');
    Route::get('/muziekstukken/{piece}', [PieceController::class, 'show'])->name('muziekstukken.show');
    Route::get('/parts/{part}/download', [PartController::class, 'download'])
        ->name('parts.download')
        ->middleware(EnsureLegalAgreementAccepted::class)
        ->middleware('signed');
    Route::get('/parts/{part}/download-url', [PartController::class, 'downloadUrl'])
        ->name('parts.download-url')
        ->middleware(EnsureLegalAgreementAccepted::class);
    Route::get('/parts/{part}/view/{filename?}', [PartController::class, 'view'])
        ->name('parts.view')
        ->middleware(EnsureLegalAgreementAccepted::class)
        ->middleware('signed');
    Route::get('/parts/{part}/view-url', [PartController::class, 'viewUrl'])
        ->name('parts.view-url')
        ->middleware(EnsureLegalAgreementAccepted::class);
    Route::get('/muziekstukken/{piece}/audio', [PieceController::class, 'streamAudio'])
        ->name('muziekstukken.audio.stream')
        ->middleware(EnsureLegalAgreementAccepted::class)
        ->middleware('signed');
    Route::get('/recordings/{recording}/audio', [PieceController::class, 'streamRecording'])
        ->name('recordings.stream')
        ->middleware(EnsureLegalAgreementAccepted::class)
        ->middleware('signed');
});

Route::middleware(['auth', EnsureUserIsAdmin::class])->group(function () {
    Route::get('/admin/roles', [RolePermissionController::class, 'index'])->name('admin.roles');
    Route::put('/admin/roles/{role}', [RolePermissionController::class, 'update'])->name('admin.roles.update');
    Route::delete('/muziekstukken/{piece}/parts', [PartController::class, 'destroyAll'])->name('muziekstukken.parts.destroy-all')->can('delete partijen');
    Route::get('/admin/updates', [AppUpdateController::class, 'index'])->name('admin.updates');
    Route::post('/admin/updates', [AppUpdateController::class, 'store'])->name('admin.updates.store');
});

Route::middleware(['auth', 'can:manage-instrument-aliases'])->group(function () {
    Route::get('/admin/instrument-aliases', [InstrumentAliasController::class, 'index'])->name('admin.instrument-aliases');
    Route::put('/admin/instrument-aliases/{instrumentType}', [InstrumentAliasController::class, 'update'])->name('admin.instrument-aliases.update');
});

Route::middleware(['auth', 'can:view-download-logs'])->group(function () {
    Route::get('/admin/download-logs', [DownloadLogController::class, 'index'])->name('admin.download-logs');
});

Route::middleware(['auth', 'can:manage-instrument-types'])->group(function () {
    Route::get('/admin/instrument-types', [InstrumentTypeController::class, 'index'])->name('admin.instrument-types');
    Route::post('/admin/instrument-types', [InstrumentTypeController::class, 'store'])->name('admin.instrument-types.store');
    Route::put('/admin/instrument-types/{instrumentType}', [InstrumentTypeController::class, 'update'])->name('admin.instrument-types.update');
    Route::delete('/admin/instrument-types/{instrumentType}', [InstrumentTypeController::class, 'destroy'])->name('admin.instrument-types.destroy');
    Route::post('/admin/instrument-types/families', [InstrumentTypeController::class, 'storeFamily'])->name('admin.instrument-types.families.store');
    Route::put('/admin/instrument-types/families/{instrumentFamily}', [InstrumentTypeController::class, 'updateFamily'])->name('admin.instrument-types.families.update');
    Route::delete('/admin/instrument-types/families/{instrumentFamily}', [InstrumentTypeController::class, 'destroyFamily'])->name('admin.instrument-types.families.destroy');
});
