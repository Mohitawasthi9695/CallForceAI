<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallTransaction extends Model
{
    use HasFactory;

    protected $fillable = ['organization_id', 'agent_id', 'cost_cents', 'revenue_cents', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function agent()
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }
}
