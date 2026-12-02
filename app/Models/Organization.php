<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'email', 'phone', 'is_active', 'sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sms_enabled' => 'boolean', 'call_transfer_enabled' => 'boolean', 'caller_memory_enabled' => 'boolean'];
    }

    public function agents()
    {
        return $this->hasMany(Agent::class);
    }

    public function purchases()
    {
        return $this->hasMany(PackagePurchase::class);
    }

    public function callTransactions()
    {
        return $this->hasMany(CallTransaction::class);
    }
}
