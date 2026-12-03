<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewaySetting extends Model
{
    protected $fillable = ['stripe_secret', 'webhook_secret', 'updated_by'];

    protected $hidden = ['stripe_secret', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'stripe_secret' => 'encrypted',
            'webhook_secret' => 'encrypted',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
