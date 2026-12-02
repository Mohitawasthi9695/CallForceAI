<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignContact extends Model
{
    protected $fillable = ['campaign_id', 'name', 'phone', 'status', 'called_at'];

    protected function casts(): array
    {
        return ['called_at' => 'datetime'];
    }
}