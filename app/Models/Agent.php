<?php

namespace App\Models;

use App\Enums\AgentDirection;
use App\Enums\CallType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
   use HasFactory, SoftDeletes;

    protected $fillable = ['organization_id', 'name', 'phone_number', 'voice', 'languages', 'direction', 'call_type', 'is_active', 'call_transfer_enabled', 'transfer_number'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'direction' => AgentDirection::class, 'call_type' => CallType::class, 'is_active' => 'boolean', 'call_transfer_enabled' => 'boolean'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function callTransactions()
    {
        return $this->hasMany(CallTransaction::class);
    }
}
