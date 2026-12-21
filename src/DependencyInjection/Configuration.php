<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\DependencyInjection;

use LiveUX\PosBundle\Enum\ThreeDsMode;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * liveux_pos yapılandırma şeması.
 */
final class Configuration implements ConfigurationInterface
{
    public const string ALIAS = 'liveux_pos';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(self::ALIAS);
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $treeBuilder->getRootNode();
        $this->configureRootNode($rootNode);

        return $treeBuilder;
    }

    public function configureRootNode(ArrayNodeDefinition $rootNode): void
    {
        $children = $rootNode->children();

        $children->scalarNode('encryption_key')
            ->defaultValue('%kernel.secret%')
            ->info('POS kimlik bilgilerini AES-256-GCM ile şifrelemek için anahtar (varsayılan: APP_SECRET).');

        $children->scalarNode('callback_secret')
            ->defaultValue('%kernel.secret%')
            ->info('Session/cookie bağımsız 3D Secure callback HMAC-SHA256 imza anahtarı.');

        $children->scalarNode('cache_pool')
            ->defaultValue('cache.app')
            ->info('BIN önbelleği ve PayFlex V4 uçucu şifreli kart kasası için PSR-6 önbellek havuzu.');

        $children->scalarNode('lock_factory')
            ->defaultValue('lock.default.factory')
            ->info('Callback ve iptal/iade idempotency kilidi için Symfony LockFactory servis kimliği.');

        $children->scalarNode('http_client')
            ->defaultValue('http_client')
            ->info('mews/pos PSR-18 sarmalayıcısı için kullanılacak Symfony HttpClient servis kimliği.');

        $children->scalarNode('rate_limiter')
            ->defaultNull()
            ->info('BIN sorgulama ve ödeme başlatma uç noktaları için isteğe bağlı Symfony RateLimiterFactory servis kimliği.');

        $children->scalarNode('order_context_provider')
            ->defaultNull()
            ->info('Sipariş referansını yetkili tutar/para birimine çözen OrderContextProviderInterface servis kimliği.');

        $children->scalarNode('account_provider')
            ->defaultNull()
            ->info('Özel PosAccountProviderInterface servis kimliği (varsayılan: Doctrine ORM PosHesap deposu).');

        $children->scalarNode('admin_role')
            ->defaultValue('ROLE_ADMIN')
            ->info('Opsiyonel POS Admin Paneli rotaları için gereken Symfony güvenlik rolü.');

        $doctrine = $children->arrayNode('doctrine')->addDefaultsIfNotSet()->children();
        $doctrine->booleanNode('auto_mapping')
            ->defaultTrue()
            ->info('Doctrine ORM 3.8 için LiveUX\PosBundle\Entity varlık eşlemesini otomatik kaydeder.');

        $intermediaries = $children->arrayNode('intermediaries')->addDefaultsIfNotSet()->children();
        $intermediaries->booleanNode('enabled')
            ->defaultFalse()
            ->info('Opsiyonel aracı POS adaptörlerini (PayTR, iyzico, ParamPOS) yedek (fallback) olarak etkinleştirir.');

        $children->booleanNode('enable_mock_adapter')
            ->defaultValue('%kernel.debug%')
            ->info('Yerel test simülatörü adaptörünü (mock) etkinleştirir.');

        $installments = $children->arrayNode('installments')->addDefaultsIfNotSet()->children();
        $installments->booleanNode('enabled')
            ->defaultTrue()
            ->info('Taksit motorunun genel açık/kapalı durumu.');
        $installments->booleanNode('commercial_enabled')
            ->defaultTrue()
            ->info('B2B ticari kart (is_commercial) taksit kurallarını genel olarak etkinleştirir.');

        $threeDs = $children->arrayNode('three_ds')->addDefaultsIfNotSet()->children();
        $threeDs->enumNode('default_mode')
            ->values(ThreeDsMode::values())
            ->defaultValue(ThreeDsMode::AUTO->value);
        $threeDs->integerNode('attempt_ttl')
            ->defaultValue(900)
            ->min(120)
            ->max(3600)
            ->info('3D Secure ödeme denemesinin geçerlilik süresi (saniye).');
        $threeDs->integerNode('ephemeral_card_ttl')
            ->defaultValue(960)
            ->min(60)
            ->max(3660)
            ->info('PayFlex V4 için uçucu şifreli önbellek kart kasası ömrü (saniye).');
        $threeDs->integerNode('mobile_breakpoint_px')
            ->defaultValue(640)
            ->min(320)
            ->max(1280);
        $threeDs->integerNode('iframe_timeout_ms')
            ->defaultValue(15000)
            ->min(3000)
            ->max(60000);

        $settlement = $children->arrayNode('settlement')->addDefaultsIfNotSet()->children();
        $settlement->scalarNode('timezone')
            ->defaultValue('Europe/Istanbul');
        $settlement->scalarNode('cutoff_time')
            ->defaultValue('23:55')
            ->info('Aynı gün iptal (Void) için gün sonu kesim saati (SS:DD).');

        $bin = $children->arrayNode('bin')->addDefaultsIfNotSet()->children();
        $bin->integerNode('cache_ttl')
            ->defaultValue(3600)
            ->min(60)
            ->max(86400);

        $widget = $children->arrayNode('widget')->addDefaultsIfNotSet()->children();
        $widget->enumNode('skin')
            ->values(['shadcn', 'default', 'minimal', 'unstyled'])
            ->defaultValue('shadcn');
        $widget->enumNode('theme')
            ->values(['auto', 'light', 'dark'])
            ->defaultValue('auto');
    }
}
