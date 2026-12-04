<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The latest AI quality review of one page (docs/09 Faz 7, AI-1): a score, a short verdict and findings, each with why
 * it matters and a concrete suggestion. It reaches the client report only when someone ticks "in report".
 */
class AiReview extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['findings' => 'array', 'in_report' => 'boolean', 'score' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, int> findings per severity */
    public function counts(): array
    {
        return collect($this->findings ?? [])->countBy('severity')->all();
    }
}
