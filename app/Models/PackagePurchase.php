<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PackagePurchase extends Model
{
    use HasFactory;

    protected $fillable = ['organization_id', 'package_id', 'price_cents', 'credits', 'status', 'stripe_session_id', 'paid_at'];

    protected function casts(): array
    {
        return ['status' => PurchaseStatus::class, 'paid_at' => 'datetime'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function package()
    {
        return $this->belongsTo(Package::class)->withTrashed();
    }
}
