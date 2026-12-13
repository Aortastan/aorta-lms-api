<?php

namespace App\Http\Controllers\API\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Xendit\Xendit;
use App\Models\Transaction;
use App\Models\Package;
use App\Models\DetailTransaction;
use App\Models\User;
use App\Models\PaymentApiLog;
use App\Models\Coupon;
use App\Models\ClaimedCoupon;
use App\Models\PurchasedPackage;
use App\Models\MembershipHistory;
use App\Models\PaymentGatewaySetting;
use App\Services\Duitku;
use Illuminate\Http\JsonResponse;
use Ramsey\Uuid\Uuid;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use DateTime;
use DateInterval;

use App\Traits\Payment\XenditPaymentTrait;
use App\Traits\Payment\SettleTransactionTrait;
use App\Traits\Package\PackageTrait;

class XenditController extends Controller
{
    use XenditPaymentTrait, PackageTrait, SettleTransactionTrait;

    public function create(Request $request): JsonResponse
    {
        $validate = [
            // 'payment_method_uuid' => 'required|string',
            'packages' => 'required|array',
            'packages.*.package_uuid' => 'required|string',
            'packages.*.type_of_purchase' => 'required|string|in:lifetime,one month,three months,six months,one year',
        ];

        $validator = Validator::make($request->all(), $validate);

        if ($validator->fails()) {
            PaymentApiLog::create([
                'endpoint_url' => $request->path(),
                'method' => $request->method(),
                'status' => json_encode($validator->errors()),
            ]);
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = JWTAuth::parseToken()->authenticate();

        $phone_status = $user->mobile_number ? true : false;

        if (!$phone_status) {
            return response()->json([
                'message' => 'Validation failed!',
                'errors' => 'Silahkan lengkapi nomor telepon anda terlebih dahulu sebelum checkout',
            ], 422);
        }

        return $this->buyPackages($request, $user);
    }

    public function expired(Request $request, $transaction_uuid)
    {
        $get_transaction = Transaction::where([
            'uuid' => $transaction_uuid,
            "transaction_status" => 'pending',
        ])->first();

        if ($get_transaction == null) {
            return response()->json([
                'message' => "Transaction not found"
            ], 404);
        }
        $user = JWTAuth::parseToken()->authenticate();
        $this->paymentGateway = PaymentGatewaySetting::active();
        if (!$this->paymentGateway) {
            return response()->json([
                'message' => 'Payment gateway not found',
            ], 422);
        }

        $amount = $get_transaction->transaction_amount;
        if ($this->paymentGateway->isDuitku()) {
            $amount = Duitku::amount($amount);
        }

        $paymentError = $this->payment($request, $amount);
        if ($paymentError != null) {
            return $paymentError;
        }

        $formattedDatetime = date('Y-m-d H:i:s', strtotime($this->invoice['expiry_date']));
        Transaction::where([
            'uuid' => $transaction_uuid,
        ])->update([
            'external_id' => $this->invoice['id'],
            'url' => $this->invoice['invoice_url'],
            'expiry_date' => $formattedDatetime,
            'payment_method_uuid' => $this->paymentGateway->uuid,
            'transaction_amount' => $amount,
        ]);

        return response()->json([
            'message' => 'Success extend invoice',
            'url' => $this->invoice['invoice_url'],
        ], 200);
    }

    public function webhook(Request $request)
    {
        try {
            $transaction = Transaction::where('external_id', $request->id)->first();

            if ($transaction == null) {
                PaymentApiLog::create([
                    'endpoint_url' => $request->path(),
                    'method' => $request->method(),
                    'status' => "Transaction not found",
                ]);
                return response()->json([
                    'message' => 'Transaction not found',
                ], 404);
            }

            $paymentStatus = strtoupper($request->status ?? '');
            if (!in_array($paymentStatus, ['PAID', 'SETTLED'])) {
                PaymentApiLog::create([
                    'endpoint_url' => $request->path(),
                    'method' => $request->method(),
                    'status' => "Webhook ignored, payment status: " . $paymentStatus,
                ]);
                return response()->json([
                    'message' => 'Webhook ignored, payment not completed',
                ], 200);
            }

            if ($this->settlePaidTransaction($transaction->uuid) == 'already_settled') {
                PaymentApiLog::create([
                    'endpoint_url' => $request->path(),
                    'method' => $request->method(),
                    'status' => "Already updated data",
                ]);
                return response()->json([
                    'message' => 'Already updated data',
                ], 200);
            }

            PaymentApiLog::create([
                'endpoint_url' => $request->path(),
                'method' => $request->method(),
                'status' => "Transaction success",
            ]);
            return response()->json([
                'message' => 'Transaction success',
            ], 200);
        } catch (\Exception $e) {
            PaymentApiLog::create([
                'endpoint_url' => "tes",
                'method' => "tes",
                'status' => $e,
            ]);
            return response()->json([
                'message' => $e,
            ], 404);
        }
    }
}
