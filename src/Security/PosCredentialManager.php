<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use LiveUX\PosBundle\Contract\CredentialEncryptorInterface;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Model\PosCredentials;

/**
 * PosHesap üzerindeki kimlik bilgilerini hesap koduna bağlı AAD ile AES-256-GCM şifreler ve çözer.
 */
final readonly class PosCredentialManager
{
    public function __construct(
        private CredentialEncryptorInterface $encryptor,
    ) {
    }

    public function encryptForAccount(PosHesap $hesap, #[\SensitiveParameter] PosCredentials $credentials): string
    {
        $json = json_encode($credentials->toArray(), \JSON_THROW_ON_ERROR);

        return $this->encryptor->encrypt($json, $this->aadForCode($hesap->getKod()));
    }

    public function decryptForAccount(PosHesap $hesap, ?string $accountCodeOverride = null): PosCredentials
    {
        $encrypted = $hesap->getKimlikBilgileriSifreli();
        if ($encrypted === null || $encrypted === '') {
            return new PosCredentials();
        }

        $aadKod = $accountCodeOverride !== null && trim($accountCodeOverride) !== '' ? $accountCodeOverride : $hesap->getKod();
        $json = $this->encryptor->decrypt($encrypted, $this->aadForCode($aadKod));
        $decoded = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            return new PosCredentials();
        }

        $clean = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $clean[$key] = $value;
            }
        }

        return PosCredentials::fromArray($clean);
    }

    /**
     * Mevcut şifreli kimlik bilgilerini bozmadan yalnızca formda doldurulan yeni alanları günceller.
     */
    public function mergeAndEncrypt(
        PosHesap $hesap,
        #[\SensitiveParameter]
        PosCredentials $incoming,
        ?string $previousAccountCode = null,
    ): string {
        $existing = $hesap->hasKimlikBilgileri() ? $this->decryptForAccount($hesap, $previousAccountCode) : new PosCredentials();

        $merged = new PosCredentials(
            merchantId: $incoming->merchantId ?? $existing->merchantId,
            terminalId: $incoming->terminalId ?? $existing->terminalId,
            username: $incoming->username ?? $existing->username,
            password: $incoming->password ?? $existing->password,
            storeKey: $incoming->storeKey ?? $existing->storeKey,
            refundUsername: $incoming->refundUsername ?? $existing->refundUsername,
            refundPassword: $incoming->refundPassword ?? $existing->refundPassword,
            extra: array_merge($existing->extra, $incoming->extra),
        );

        return $this->encryptForAccount($hesap, $merged);
    }

    private function aadForCode(string $accountCode): string
    {
        return 'pos_hesap:' . strtolower(trim($accountCode));
    }
}
