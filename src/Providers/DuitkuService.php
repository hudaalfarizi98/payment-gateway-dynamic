<?php

namespace PaymentGatewayManager\Providers;

use PaymentGatewayManager\Contracts\PaymentGatewayInterface;
use Duitku\Config;
use Duitku\Pop;
use Duitku\Api;

class DuitkuService implements PaymentGatewayInterface
{
    protected $config;

    public function __construct(array $config)
    {
        // The config array must contain 'merchant_key', 'merchant_code', and 'sandbox_mode'
        $this->config = $config;

        // Initialize Duitku configuration
        $duitkuConfig = new Config($config['merchant_key'], $config['merchant_code']);
        $duitkuConfig->setSandboxMode($config['sandbox_mode']); // true for sandbox, false for production
        $duitkuConfig->setSanitizedMode(true);
        $duitkuConfig->setDuitkuLogs(false); // Set to true to enable logging
    }

    /**
     * Create a transaction or invoice using Duitku POP.
     *
     * @param array $data
     * @return array
     */
    public function createTransaction(array $data)
    {
        // This method can be an alias for createPaymentLink as Duitku's primary flow is generating a payment link/invoice.
        return $this->createPaymentLink($data);
    }

    /**
     * Create a payment link (invoice) using Duitku.
     *
     * @param array $data Requires: paymentAmount, productDetails, merchantOrderId, customerVaName, email
     * @return array
     */
    public function createPaymentLink(array $data)
    {
        try {
            $params = [
                'paymentAmount'     => $data['paymentAmount'],
                'productDetails'    => $data['productDetails'],
                'merchantOrderId'   => $data['merchantOrderId'],
                'customerVaName'    => $data['customerVaName'],
                'email'             => $data['email'],
                'phoneNumber'       => $data['phoneNumber'] ?? null,
                'itemDetails'       => $data['itemDetails'] ?? null,
                'returnUrl'         => $this->config['return_url'],
                'callbackUrl'       => $this->config['callback_url'],
                'expiryPeriod'      => $this->config['expiry_period'] ?? 60, // in minutes
            ];

            $response = Pop::createInvoice($params);

            if ($response->isSuccess()) {
                return ['payment_link' => $response->getPaymentUrl(), 'reference' => $response->getReference()];
            } else {
                return ['error' => $response->getMessage()];
            }

        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Handle incoming callback from Duitku.
     *
     * @param array $request
     * @return array
     */
    public function handleCallback(array $request)
    {
        try {
            // The Duitku SDK does not seem to have a built-in notification handler.
            // Callback validation must be done manually.
            //
            // 1. Get the merchant code, amount, merchant order id, and signature from the request.
            // 2. Concatenate merchant code + amount + merchant order id + merchant key.
            // 3. Hash the concatenated string using MD5.
            // 4. Compare the generated signature with the signature from the request.

            $merchantCode = $request['merchantCode'] ?? null;
            $amount = $request['amount'] ?? null;
            $merchantOrderId = $request['merchantOrderId'] ?? null;
            $signature = $request['signature'] ?? null;
            $resultCode = $request['resultCode'] ?? null;

            if (!$merchantCode || !$amount || !$merchantOrderId || !$signature) {
                return ['error' => 'Invalid callback data.'];
            }

            $params = $merchantCode . $amount . $merchantOrderId . $this->config['merchant_key'];
            $calculatedSignature = md5($params);

            if ($signature !== $calculatedSignature) {
                return ['error' => 'Invalid signature.'];
            }

            // Signature is valid, proceed with processing the order status.
            if ($resultCode == '00') {
                // Success
                return ['status' => 'success', 'order_id' => $merchantOrderId, 'reference' => $request['reference']];
            } else {
                // Failed
                return ['status' => 'failed', 'order_id' => $merchantOrderId, 'reference' => $request['reference']];
            }

        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
}
