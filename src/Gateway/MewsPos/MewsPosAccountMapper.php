<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\MewsPos;

use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Model\PosAccountConfig;
use Mews\Pos\Factory\AccountFactory;
use Mews\Pos\Model\Account\AbstractPosAccount;
use Mews\Pos\PosInterface;

/**
 * PosAccountConfig nesnesini mews/pos 2.0 AbstractPosAccount modeline dönüştürür.
 */
final readonly class MewsPosAccountMapper
{
    /**
     * @param class-string<PosInterface> $gatewayClass
     */
    public function map(PosAccountConfig $account, string $gatewayClass): AbstractPosAccount
    {
        $bankKey = $account->provider->mewsConfigKey($account->environment);
        if ($bankKey === null || $bankKey === '') {
            throw new PosConfigurationException(sprintf('"%s" hesabı için mews/pos banka anahtarı tanımlı değil.', $account->code));
        }

        $missing = [];
        foreach ($account->provider->requiredCredentialFields() as $field) {
            if (!$account->credentials->hasField($field)) {
                $missing[] = $field;
            }
        }

        if ($missing !== []) {
            throw new PosConfigurationException(sprintf('"%s" (%s) POS hesabında zorunlu kimlik bilgileri eksik: %s', $account->code, $account->provider->label(), implode(', ', $missing)));
        }

        $creds = $account->credentials;

        /** @var array<non-empty-string, non-empty-string> $flat */
        $flat = [];
        self::putIfNonEmpty($flat, 'merchant_id', $creds->merchantId);
        self::putIfNonEmpty($flat, 'terminal_id', $creds->terminalId);
        self::putIfNonEmpty($flat, 'user_name', $creds->username);
        self::putIfNonEmpty($flat, 'user_password', $creds->password);
        self::putIfNonEmpty($flat, 'secret_key', $creds->storeKey);
        self::putIfNonEmpty($flat, 'refund_user_name', $creds->refundUsername);
        self::putIfNonEmpty($flat, 'refund_user_password', $creds->refundPassword);

        foreach (['sub_merchant_id', 'merchant_type', 'mbr_id'] as $extraKey) {
            self::putIfNonEmpty($flat, $extraKey, $creds->extra[$extraKey] ?? null);
        }

        try {
            return AccountFactory::createForGateway($gatewayClass, $bankKey, $flat);
        } catch (\Throwable $e) {
            throw new PosConfigurationException(sprintf('"%s" POS hesabı için mews/pos hesap nesnesi oluşturulamadı: %s', $account->code, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @param array<non-empty-string, non-empty-string> $target
     * @param non-empty-string                          $key
     */
    private static function putIfNonEmpty(array &$target, string $key, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            $target[$key] = $value;
        }
    }
}
