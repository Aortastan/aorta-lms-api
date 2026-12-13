<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Duitku
{
    const POP_SANDBOX = 'https://api-sandbox.duitku.com';
    const POP_PRODUCTION = 'https://api-prod.duitku.com';
    const WEBAPI_SANDBOX = 'https://sandbox.duitku.com';
    const WEBAPI_PRODUCTION = 'https://passport.duitku.com';
    const STATUS_SUCCESS = '00';
    const STATUS_PROCESS = '01';
    const STATUS_FAILED = '02';

    protected $gateway;

    public function __construct(PaymentGatewaySetting $gateway)
    {
        $this->gateway = $gateway;
    }

    public function merchantCode()
    {
        return trim($this->gateway->secret);
    }

    public function apiKey()
    {
        return trim($this->gateway->api_key);
    }

    public function isSandbox()
    {
        $configured = config('services.duitku.sandbox');
        if ($configured !== null && $configured !== '') {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return stripos($this->merchantCode(), 'DS') === 0;
    }

    public static function amount($amount)
    {
        return (int) round($amount);
    }

    public static function callbackUrl()
    {
        return rtrim(config('app.url'), '/') . '/api/v1/payments/webhook/duitku/callback';
    }

    public function createInvoice($merchantOrderId, $amount, $user, $returnUrl)
    {
        $timestamp = (string) round(microtime(true) * 1000);
        $expiryMinutes = (int) config('services.duitku.expiry_minutes');
        $name = trim($user->name) ?: 'Aorta Edu';

        $payload = [
            'paymentAmount' => self::amount($amount),
            'merchantOrderId' => $merchantOrderId,
            'productDetails' => 'Pembelian paket Aorta Edu',
            'email' => $user->email,
            'phoneNumber' => $user->mobile_number,
            'customerVaName' => mb_substr($name, 0, 20),
            'customerDetail' => [
                'firstName' => mb_substr($name, 0, 50),
                'email' => $user->email,
                'phoneNumber' => $user->mobile_number,
            ],
            'callbackUrl' => self::callbackUrl(),
            'returnUrl' => $returnUrl,
            'expiryPeriod' => $expiryMinutes,
        ];

        $response = Http::timeout(30)->withHeaders([
            'Accept' => 'application/json',
            'x-duitku-signature' => hash('sha256', $this->merchantCode() . $timestamp . $this->apiKey()),
            'x-duitku-timestamp' => $timestamp,
            'x-duitku-merchantcode' => $this->merchantCode(),
        ])->post($this->popBaseUrl() . '/api/merchant/createInvoice', $payload);

        $body = $response->json();

        if (!$response->successful() || ($body['statusCode'] ?? null) !== self::STATUS_SUCCESS || empty($body['paymentUrl'])) {
            $message = $body['Message'] ?? $body['statusMessage'] ?? $response->body();
            throw new RuntimeException('Duitku createInvoice failed (' . $response->status() . '): ' . $message);
        }

        return [
            'id' => $merchantOrderId,
            'reference' => $body['reference'] ?? null,
            'invoice_url' => $body['paymentUrl'],
            'expiry_date' => date('Y-m-d H:i:s', time() + $expiryMinutes * 60),
        ];
    }

    public function transactionStatus($merchantOrderId)
    {
        $response = Http::timeout(30)->asForm()->post($this->webApiBaseUrl() . '/webapi/api/merchant/transactionStatus', [
            'merchantCode' => $this->merchantCode(),
            'merchantOrderId' => $merchantOrderId,
            'signature' => md5($this->merchantCode() . $merchantOrderId . $this->apiKey()),
        ]);

        if ($response->status() == 404) {
            return ['statusCode' => null, 'statusMessage' => 'NOT_FOUND'];
        }

        if (!$response->successful()) {
            throw new RuntimeException('Duitku transactionStatus failed (' . $response->status() . '): ' . $response->body());
        }

        return $response->json();
    }

    public function isValidCallback($merchantCode, $amount, $merchantOrderId, $signature)
    {
        if ($merchantCode !== $this->merchantCode() || !$signature) {
            return false;
        }

        $expected = md5($merchantCode . $amount . $merchantOrderId . $this->apiKey());

        return hash_equals($expected, strtolower($signature));
    }

    protected function popBaseUrl()
    {
        return $this->isSandbox() ? self::POP_SANDBOX : self::POP_PRODUCTION;
    }

    protected function webApiBaseUrl()
    {
        return $this->isSandbox() ? self::WEBAPI_SANDBOX : self::WEBAPI_PRODUCTION;
    }
}
