<?php

declare(strict_types=1);

use LiveUX\PosBundle\Controller\Admin\PosHesapAdminController;
use LiveUX\PosBundle\Controller\Admin\PosIslemAdminController;
use LiveUX\PosBundle\Controller\Admin\PosTaksitAdminController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Opsiyonel POS Admin Paneli rotaları (ör. /panel/pos önekiyle mount edilebilir).
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('liveux_pos_admin_hesaplar', '/hesaplar')
        ->controller([PosHesapAdminController::class, 'liste'])
        ->methods(['GET']);

    $routes->add('liveux_pos_admin_hesap_yeni', '/hesaplar/yeni')
        ->controller([PosHesapAdminController::class, 'duzenle'])
        ->methods(['GET', 'POST']);

    $routes->add('liveux_pos_admin_hesap_duzenle', '/hesaplar/{id}/duzenle')
        ->controller([PosHesapAdminController::class, 'duzenle'])
        ->requirements(['id' => '\d+'])
        ->methods(['GET', 'POST']);

    $routes->add('liveux_pos_admin_hesap_test', '/hesaplar/{id}/test')
        ->controller([PosHesapAdminController::class, 'baglantiTesti'])
        ->requirements(['id' => '\d+'])
        ->methods(['POST']);

    $routes->add('liveux_pos_admin_hesap_sil', '/hesaplar/{id}/sil')
        ->controller([PosHesapAdminController::class, 'sil'])
        ->requirements(['id' => '\d+'])
        ->methods(['POST']);

    $routes->add('liveux_pos_admin_taksitler', '/hesaplar/{id}/taksitler')
        ->controller([PosTaksitAdminController::class, 'yonet'])
        ->requirements(['id' => '\d+'])
        ->methods(['GET', 'POST']);

    $routes->add('liveux_pos_admin_taksit_sil', '/taksitler/{id}/sil')
        ->controller([PosTaksitAdminController::class, 'sil'])
        ->requirements(['id' => '\d+'])
        ->methods(['POST']);

    $routes->add('liveux_pos_admin_islemler', '/islemler')
        ->controller([PosIslemAdminController::class, 'liste'])
        ->methods(['GET']);

    $routes->add('liveux_pos_admin_islem_iade', '/islemler/{id}/iade')
        ->controller([PosIslemAdminController::class, 'iadeEt'])
        ->requirements(['id' => '[0-9a-fA-F-]{36}'])
        ->methods(['POST']);
};
