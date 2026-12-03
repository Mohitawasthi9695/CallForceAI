<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignContact extends Model
{
    protected $fillable = [
        'campaign_id', 'name', 'phone', 'context', 'custom_fields', 'status',
        'attempts', 'duration_seconds', 'called_at', 'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'custom_fields' => 'array',
            'attempts' => 'integer',
            'duration_seconds' => 'integer',
            'called_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
