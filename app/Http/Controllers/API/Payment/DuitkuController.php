<?php

namespace App\Http\Controllers\API\Payment;

use App\Http\Controllers\Controller;
use App\Models\PaymentApiLog;
use App\Models\PaymentGatewaySetting;
use App\Models\Transaction;
use App\Services\Duitku;
use App\Traits\Package\PackageTrait;
use App\Traits\Payment\SettleTransactionTrait;
use Illuminate\Http\Request;

class DuitkuController extends Controller
{
    use PackageTrait, SettleTransactionTrait;

    public function callback(Request $request)
    {
        $merchantCode = (string) $request->input('merchantCode');
        $amount = (string) $request->input('amount');
        $merchantOrderId = (string) $request->input('merchantOrderId');
        $resultCode = (string) $request->input('resultCode');
        $signature = (string) $request->input('signature');

        $transaction = $merchantOrderId !== ''
            ? Transaction::where('external_id', $merchantOrderId)->first()
            : null;

        if ($transaction == null) {
            return $this->respond($request, 404, 'Transaction not found: ' . $merchantOrderId);
        }

        $gateway = $this->gatewayFor($transaction, $merchantCode);
        if ($gateway == null) {
            return $this->respond($request, 400, 'Duitku gateway not configured for merchant ' . $merchantCode);
        }

        $duitku = new Duitku($gateway);
        if (!$duitku->isValidCallback($merchantCode, $amount, $merchantOrderId, $signature)) {
            return $this->respond($request, 400, 'Invalid signature for order ' . $merchantOrderId);
        }

        if ((int) $amount !== Duitku::amount($transaction->transaction_amount)) {
            return $this->respond($request, 400, 'Amount mismatch for order ' . $merchantOrderId . ': ' . $amount . ' vs ' . $transaction->transaction_amount);
        }

        if ($resultCode !== Duitku::STATUS_SUCCESS) {
            return $this->respond($request, 200, 'Callback ignored, resultCode ' . $resultCode . ' for order ' . $merchantOrderId);
        }

        try {
            $result = $this->settlePaidTransaction($transaction->uuid);
        } catch (\Exception $e) {
            return $this->respond($request, 500, 'Settle failed for order ' . $merchantOrderId . ': ' . $e->getMessage());
        }

        if ($result == 'already_settled') {
            return $this->respond($request, 200, 'Already updated data');
        }

        return $this->respond($request, 200, 'Transaction success (reference ' . $request->input('reference') . ')');
    }

    private function gatewayFor(Transaction $transaction, $merchantCode)
    {
        $gateway = $transaction->payment;
        if ($gateway && $gateway->isDuitku()) {
            return $gateway;
        }

        return PaymentGatewaySetting::where('secret', $merchantCode)->get()->first(function ($row) {
            return $row->isDuitku();
        });
    }

    private function respond(Request $request, $status, $message)
    {
        PaymentApiLog::create([
            'endpoint_url' => $request->path(),
            'method' => $request->method(),
            'status' => $message,
        ]);

        return response()->json([
            'message' => $message,
        ], $status);
    }
}
