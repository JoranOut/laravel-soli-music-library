<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['piece_id', 'orchestra_id', 'recorded_on', 'occasion', 'track_number', 'title', 'file_path', 'file_size', 'source_url'])]
class Recording extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recorded_on' => 'date',
        ];
    }

    /** @return BelongsTo<Piece, $this> */
    public function piece(): BelongsTo
    {
        return $this->belongsTo(Piece::class)->withTrashed();
    }

    /** @return BelongsTo<Orchestra, $this> */
    public function orchestra(): BelongsTo
    {
        return $this->belongsTo(Orchestra::class)->withTrashed();
    }
}
