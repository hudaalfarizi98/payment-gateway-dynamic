<?php

namespace PaymentGatewayManager;

use PaymentGatewayManager\Contracts\PaymentGatewayInterface;
use PaymentGatewayManager\Providers\MidtransService;
use PaymentGatewayManager\Providers\XenditService;
use PaymentGatewayManager\Providers\DuitkuService;
use PaymentGatewayManager\Providers\TripayService;

class PaymentGatewayManager
{
    protected $provider;

    public function __construct(string $provider, array $config)
    {
        switch ($provider) {
            case 'midtrans':
                $this->provider = new MidtransService($config);
                break;
            case 'xendit':
                $this->provider = new XenditService($config);
                break;
            case 'duitku':
                $this->provider = new DuitkuService($config);
                break;
            case 'tripay':
                $this->provider = new TripayService($config);
                break;
            default:
                throw new \Exception("Provider not supported");
        }
    }

    public function createTransaction(array $data)
    {
        return $this->provider->createTransaction($data);
    }

    public function createPaymentLink(array $data)
    {
        return $this->provider->createPaymentLink($data);
    }

    public function handleCallback(array $request)
    {
        return $this->provider->handleCallback($request);
    }
}
