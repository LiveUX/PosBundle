<?php

declare(strict_types=1);

use LiveUX\PosBundle\Controller\BinLookupController;
use LiveUX\PosBundle\Controller\PaymentInitiateController;
use LiveUX\PosBundle\Controller\PayTrWebhookController;
use LiveUX\PosBundle\Controller\ThreeDsCallbackController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Genel ödeme uç noktaları (BIN sorgulama, 3DS başlatma ve session/cookie bağımsız 3DS callback).
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('liveux_pos_bin_sorgula', '/bin-sorgula')
        ->controller(BinLookupController::class)
        ->methods(['POST', 'GET']);

    $routes->add('liveux_pos_odeme_baslat', '/baslat')
        ->controller(PaymentInitiateController::class)
        ->methods(['POST']);

    $routes->add('liveux_pos_3ds_callback', '/callback/{token}/{imza}')
        ->controller(ThreeDsCallbackController::class)
        ->requirements([
            'token' => '[0-9a-fA-F-]{36}',
            'imza' => '[0-9a-fA-F]{64}',
        ])
        ->methods(['POST', 'GET'])
        ->stateless();

    $routes->add('liveux_pos_paytr_webhook', '/webhook/paytr')
        ->controller(PayTrWebhookController::class)
        ->methods(['POST'])
        ->stateless();
};
