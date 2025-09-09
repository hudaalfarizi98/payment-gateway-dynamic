<?php

namespace PaymentGatewayManager\Providers;

use PaymentGatewayManager\Contracts\PaymentGatewayInterface;
use Tripay\Main as Tripay;

class TripayService implements PaymentGatewayInterface
{
    protected $tripay;
    protected $privateKey;

    public function __construct(array $config)
    {
        // The config array must contain 'api_key', 'private_key', 'merchant_code', and 'mode'
        // 'mode' can be 'sandbox' or 'production'
        $this->privateKey = $config['private_key'];
        $this->tripay = new Tripay(
            $config['api_key'],
            $config['private_key'],
            $config['merchant_code'],
            $config['mode']
        );
    }

    /**
     * Create a transaction using Tripay.
     *
     * @param array $data
     * @return array
     */
    public function createTransaction(array $data)
    {
        // NOTE: The Tripay SDK documentation is unclear on how to create a transaction.
        // This implementation is based on common payment gateway patterns and may need to be adjusted.
        // The `initTransaction` method and its parameters are assumed.

        try {
            $merchantRef = 'INV-' . time();
            $amount = $data['amount'];

            $transaction = $this->tripay->initTransaction($amount, [
                'method'            => $data['method_code'], // e.g., 'BRIVA'
                'merchant_ref'      => $merchantRef,
                'customer_name'     => $data['customer_name'],
                'customer_email'    => $data['customer_email'],
                'customer_phone'    => $data['customer_phone'] ?? null,
                'order_items'       => $data['order_items'],
                'return_url'        => $data['return_url'],
                'callback_url'      => $data['callback_url'],
                'expired_time'      => (time() + (24 * 60 * 60)), // 24 hours
                'signature'         => hash_hmac('sha256', $this->tripay->merchantCode . $merchantRef . $amount, $this->privateKey)
            ]);

            $response = $transaction->getResponse();

            if (isset($response->success) && $response->success) {
                 return ['payment_link' => $response->data->payment_url, 'reference' => $response->data->reference];
            } else {
                return ['error' => $response->message ?? 'Failed to create transaction.'];
            }

        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Create a payment link using Tripay.
     * This is an alias for createTransaction as the flow is the same.
     *
     * @param array $data
     * @return array
     */
    public function createPaymentLink(array $data)
    {
        return $this->createTransaction($data);
    }

    /**
     * Handle incoming callback from Tripay.
     *
     * @param array $request
     * @return array
     */
    public function handleCallback(array $request)
    {
        // NOTE: The Tripay documentation does not specify how to validate callbacks.
        // This implementation assumes a common pattern using HMAC-SHA256 signature validation.
        // The signature is expected to be in the 'X-Callback-Signature' header.
        // This may need to be adjusted based on the actual implementation by Tripay.

        $callbackSignature = $_SERVER['HTTP_X_CALLBACK_SIGNATURE'] ?? '';
        $json = file_get_contents("php://input");

        if (!$callbackSignature) {
            return ['error' => 'Missing callback signature.'];
        }

        $signature = hash_hmac('sha256', $json, $this->privateKey);

        if ($signature !== $callbackSignature) {
            return ['error' => 'Invalid signature.'];
        }

        $data = json_decode($json, true);

        if ($data['status'] == 'PAID') {
            return ['status' => 'success', 'order_id' => $data['merchant_ref'], 'reference' => $data['reference']];
        } else {
            return ['status' => 'failed', 'order_id' => $data['merchant_ref'], 'reference' => $data['reference']];
        }
    }
}
