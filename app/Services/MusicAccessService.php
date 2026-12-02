<?php

namespace App\Services;

use App\Models\InstrumentType;
use App\Models\Part;
use App\Models\Piece;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MusicAccessService
{
    public function isAdmin(): bool
    {
        return in_array('admin', session('roles', []));
    }

    public function isEditor(): bool
    {
        return (bool) array_intersect(
            ['admin', 'muziekbeheer'],
            session('roles', [])
        );
    }

    public function isDirigent(): bool
    {
        return in_array('dirigent', session('roles', []));
    }

    /** @return array<int, array{orchestra_id: int, instrument_type_id: int}> */
    public function getResolvedAssignments(): array
    {
        return session('resolved_assignments', []);
    }

    /** @return int[] */
    public function getOrchestraIds(): array
    {
        return collect($this->getResolvedAssignments())
            ->pluck('orchestra_id')
            ->unique()
            ->values()
            ->toArray();
    }

    /** Editors and conductors browse the whole library; members only their orchestras. */
    public function canBrowseAllPieces(): bool
    {
        return $this->isEditor() || $this->isDirigent();
    }

    /**
     * Limits a piece query to pieces with a current speelperiode in one of the
     * user's orchestras, unless the user browses the whole library.
     *
     * @param  Builder<Piece>  $query
     * @return Builder<Piece>
     */
    public function scopeAccessiblePieces(Builder $query): Builder
    {
        if ($this->canBrowseAllPieces()) {
            return $query;
        }

        $orchestraIds = $this->getOrchestraIds();

        return $query->whereHas('orchestras', fn ($q) => $q->whereIn('orchestras.id', $orchestraIds));
    }

    public function canAccessPiece(Piece $piece): bool
    {
        if ($this->canBrowseAllPieces()) {
            return true;
        }

        return $this->scopeAccessiblePieces(Piece::withTrashed()->whereKey($piece->getKey()))->exists();
    }

    /** @return Collection<int, Part> */
    public function visibleParts(Piece $piece): Collection
    {
        $parts = $piece->parts()->with('instrumentType.instrumentFamily')->get();

        $user = auth()->user();

        if ($user?->can('download-all partijen')) {
            return $parts;
        }

        if (! $this->canAccessPiece($piece)) {
            return collect();
        }

        $visible = collect();

        if ($user?->can('download-score partijen')) {
            $visible = $parts->where('is_conductor', true);
        }

        if ($user?->can('download-assigned partijen')) {
            $pieceOrchestraIds = $piece->orchestras->pluck('id')->toArray();
            $assignments = $this->getResolvedAssignments();

            $assignedTypeIds = collect($assignments)
                ->filter(fn ($a) => in_array($a['orchestra_id'], $pieceOrchestraIds))
                ->pluck('instrument_type_id')
                ->unique();

            $familyIds = InstrumentType::whereIn('id', $assignedTypeIds)
                ->pluck('instrument_family_id')
                ->unique();

            $allowedInstrumentTypeIds = InstrumentType::whereIn('instrument_family_id', $familyIds)
                ->pluck('id')
                ->toArray();

            $visible = $visible->merge(
                $parts->whereIn('instrument_type_id', $allowedInstrumentTypeIds)
            )->unique('id');
        }

        return $visible->values();
    }
}
