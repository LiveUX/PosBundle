<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

/**
 * Banka veya aracı POS kimlik bilgileri (şifresi çözülmüş çalışma zamanı taşıyıcısı).
 */
final readonly class PosCredentials
{
    /**
     * @param array<string, string> $extra Banka özel ek parametreler (mbr_id, merchant_type, sub_merchant_id vb.)
     */
    public function __construct(
        #[\SensitiveParameter]
        public ?string $merchantId = null,
        #[\SensitiveParameter]
        public ?string $terminalId = null,
        #[\SensitiveParameter]
        public ?string $username = null,
        #[\SensitiveParameter]
        public ?string $password = null,
        #[\SensitiveParameter]
        public ?string $storeKey = null,
        #[\SensitiveParameter]
        public ?string $refundUsername = null,
        #[\SensitiveParameter]
        public ?string $refundPassword = null,
        #[\SensitiveParameter]
        public array $extra = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(#[\SensitiveParameter] array $data): self
    {
        $extra = [];
        if (isset($data['extra']) && is_array($data['extra'])) {
            foreach ($data['extra'] as $k => $v) {
                if (is_string($k) && is_scalar($v)) {
                    $trimmed = trim((string) $v);
                    if ($trimmed !== '') {
                        $extra[$k] = $trimmed;
                    }
                }
            }
        }

        return new self(
            merchantId: self::normalizeNullable($data['merchantId'] ?? null),
            terminalId: self::normalizeNullable($data['terminalId'] ?? null),
            username: self::normalizeNullable($data['username'] ?? null),
            password: self::normalizeNullable($data['password'] ?? null),
            storeKey: self::normalizeNullable($data['storeKey'] ?? null),
            refundUsername: self::normalizeNullable($data['refundUsername'] ?? null),
            refundPassword: self::normalizeNullable($data['refundPassword'] ?? null),
            extra: $extra,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'merchantId' => $this->merchantId,
            'terminalId' => $this->terminalId,
            'username' => $this->username,
            'password' => $this->password,
            'storeKey' => $this->storeKey,
            'refundUsername' => $this->refundUsername,
            'refundPassword' => $this->refundPassword,
            'extra' => $this->extra,
        ];
    }

    public function hasField(string $field): bool
    {
        return match ($field) {
            'merchantId' => $this->merchantId !== null && $this->merchantId !== '',
            'terminalId' => $this->terminalId !== null && $this->terminalId !== '',
            'username' => $this->username !== null && $this->username !== '',
            'password' => $this->password !== null && $this->password !== '',
            'storeKey' => $this->storeKey !== null && $this->storeKey !== '',
            'refundUsername' => $this->refundUsername !== null && $this->refundUsername !== '',
            'refundPassword' => $this->refundPassword !== null && $this->refundPassword !== '',
            default => isset($this->extra[$field]) && $this->extra[$field] !== '',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'merchantId' => $this->merchantId !== null ? '[GİZLİ]' : null,
            'terminalId' => $this->terminalId !== null ? '[GİZLİ]' : null,
            'username' => $this->username !== null ? '[GİZLİ]' : null,
            'password' => $this->password !== null ? '[GİZLİ]' : null,
            'storeKey' => $this->storeKey !== null ? '[GİZLİ]' : null,
            'refundUsername' => $this->refundUsername !== null ? '[GİZLİ]' : null,
            'refundPassword' => $this->refundPassword !== null ? '[GİZLİ]' : null,
            'extraKeys' => array_keys($this->extra),
        ];
    }

    private static function normalizeNullable(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
