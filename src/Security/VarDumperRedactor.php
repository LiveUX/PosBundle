<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosCredentials;
use Symfony\Component\VarDumper\Cloner\AbstractCloner;

/**
 * Symfony VarDumper çıktılarını (dump(), Web Profiler, hata sayfaları) maskeleyerek
 * kart verisi, şifreleme anahtarı ve POS kimlik bilgilerinin sızmasını engeller.
 *
 * @internal
 */
final class VarDumperRedactor
{
    /** @var list<class-string> */
    private const array REDACTED_CLASSES = [
        CardInput::class,
        PosCredentials::class,
        PosAccountConfig::class,
        PosHesap::class,
        Aes256GcmEncryptor::class,
        CallbackSignatureService::class,
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        if (!class_exists(AbstractCloner::class)) {
            return;
        }

        $caster = static function (object $object): array {
            if (method_exists($object, '__debugInfo')) {
                /** @var array<string, mixed> $info */
                $info = $object->__debugInfo();

                return $info;
            }

            return [];
        };

        foreach (self::REDACTED_CLASSES as $class) {
            AbstractCloner::$defaultCasters[$class] = $caster;
        }
    }
}
