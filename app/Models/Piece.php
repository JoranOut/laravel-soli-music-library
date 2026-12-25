<?php

namespace App\Models;

use Database\Factories\PieceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

#[Fillable(['title', 'composer', 'arranger', 'publisher', 'difficulty', 'notes', 'bought_for', 'bought_for_occasion', 'buy_date', 'genre', 'music_type', 'archive_number', 'status', 'audio_youtube_url', 'audio_file_path'])]
class Piece extends Model
{
    /** @use HasFactory<PieceFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'genre' => 'array',
            'buy_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsToMany<Orchestra, $this> */
    public function orchestras(): BelongsToMany
    {
        return $this->belongsToMany(Orchestra::class, 'speelperiodes')
            ->where(function ($query) {
                $query->whereNull('speelperiodes.van')
                    ->orWhere('speelperiodes.van', '<=', now()->toDateString());
            })
            ->where(function ($query) {
                $query->whereNull('speelperiodes.tot')
                    ->orWhere('speelperiodes.tot', '>=', now()->toDateString());
            });
    }

    /** @return HasMany<Speelperiode, $this> */
    public function speelperiodes(): HasMany
    {
        return $this->hasMany(Speelperiode::class);
    }

    /** @return HasMany<Recording, $this> */
    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class)->orderByDesc('recorded_on')->orderBy('track_number')->orderBy('id');
    }

    /**
     * The uploaded mp3 first, then the concert recordings. Load recordings.orchestra first.
     *
     * @return list<array{url: string, title: string|null, recorded_on: string|null, occasion: string|null, orchestra: string|null}>
     */
    public function audioTracks(): array
    {
        $tracks = [];
        if ($this->audio_file_path) {
            $tracks[] = [
                'url' => URL::temporarySignedRoute('muziekstukken.audio.stream', now()->addHours(2), ['piece' => $this->id]),
                'title' => null,
                'recorded_on' => null,
                'occasion' => null,
                'orchestra' => null,
            ];
        }

        foreach ($this->recordings as $recording) {
            $tracks[] = [
                'url' => URL::temporarySignedRoute('recordings.stream', now()->addHours(2), ['recording' => $recording->id]),
                'title' => $recording->title,
                'recorded_on' => $recording->recorded_on?->toDateString(),
                'occasion' => $recording->occasion,
                'orchestra' => $recording->orchestra?->name,
            ];
        }

        return $tracks;
    }

    /** @return HasMany<Part, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }
}
