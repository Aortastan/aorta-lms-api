<?php
namespace App\Traits\Payment;

use App\Models\Transaction;
use App\Models\ClaimedCoupon;
use App\Models\DetailTransaction;
use Illuminate\Support\Facades\DB;

trait SettleTransactionTrait
{
    public function settlePaidTransaction($transactionUuid)
    {
        return DB::transaction(function () use ($transactionUuid) {
            $transaction = Transaction::where('uuid', $transactionUuid)->lockForUpdate()->first();

            if ($transaction == null) {
                return 'not_found';
            }

            if ($transaction->transaction_status == 'settled') {
                return 'already_settled';
            }

            if ($transaction->transaction_status == 'cancelled') {
                ClaimedCoupon::where('transaction_uuid', $transaction->uuid)->update([
                    'is_used' => 1,
                ]);
            }

            $lifetimePackages = [];
            $membershipPackages = [];

            foreach (DetailTransaction::where('transaction_uuid', $transaction->uuid)->get() as $package) {
                if ($package->type_of_purchase == 'lifetime') {
                    $lifetimePackages[] = [
                        'package_uuid' => $package->package_uuid,
                    ];
                } else {
                    $membershipPackages[] = [
                        'package_uuid' => $package->package_uuid,
                        'type_of_purchase' => $package->type_of_purchase,
                    ];
                }
            }

            if (count($lifetimePackages) > 0) {
                $this->purchasedPackages($transaction->uuid, $transaction->user_uuid, $lifetimePackages);
            }

            if (count($membershipPackages) > 0) {
                $this->membershipPackages($transaction->uuid, $transaction->user_uuid, $membershipPackages);
            }

            $transaction->transaction_status = 'settled';
            $transaction->save();

            return 'settled';
        });
    }
}
