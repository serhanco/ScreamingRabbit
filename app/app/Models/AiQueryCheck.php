<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One AI answer to a watched question: was the site cited as a source, was the brand named, who else was cited. */
class AiQueryCheck extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cited' => 'boolean', 'mentioned' => 'boolean', 'sources' => 'array', 'competitors' => 'array', 'checked_at' => 'datetime'];
    }

    public function aiQuery(): BelongsTo
    {
        return $this->belongsTo(AiQuery::class, 'ai_query_id');
    }
}
