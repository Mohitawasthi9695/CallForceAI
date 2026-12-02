<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $fillable = ['organization_id', 'agent_id', 'name', 'status'];

    public function organization() { return $this->belongsTo(Organization::class); }
    public function agent() { return $this->belongsTo(Agent::class); }
    public function contacts() { return $this->hasMany(CampaignContact::class); }
}