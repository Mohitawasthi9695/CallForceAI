<?php

namespace App\Actions\Payments;

use App\Enums\PurchaseStatus;
use App\Models\Organization;
use App\Models\PackagePurchase;
use Illuminate\Support\Facades\DB;

class CompletePurchaseAction
{
    public function execute(string $sessionId, int $amountTotal): void
    {
        DB::transaction(function () use ($sessionId, $amountTotal) {
            // Row lock: repeated webhook deliveries cannot credit the wallet twice
            $purchase = PackagePurchase::where('stripe_session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            if (! $purchase
                || $purchase->status === PurchaseStatus::Paid
                || $amountTotal < $purchase->price_cents) {
                return;
            }

            $purchase->update([
                'status' => PurchaseStatus::Paid,
                'paid_at' => now(),
            ]);

            Organization::withTrashed()
                ->whereKey($purchase->organization_id)
                ->increment('wallet_credits', $purchase->credits);
        });
    }
}