<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use LiveUX\PosBundle\Contract\CredentialEncryptorInterface;
use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Model\CardInput;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Yalnızca VakıfBank/Ziraat PayFlex V4 gibi 3DS tamamlama adımında kart verisini
 * protokol gereği yeniden isteyen bankalar için kısa ömürlü, tek kullanımlık,
 * AES-256-GCM şifreli uçucu önbellek kasası.
 * Veritabanına veya loglara asla yazılmaz; ilk okumada derhal silinir.
 */
final readonly class EphemeralCardVault
{
    private const string CACHE_PREFIX = 'liveux_pos_ephemeral_card_';

    public function __construct(
        private CacheItemPoolInterface $cachePool,
        private CredentialEncryptorInterface $encryptor,
        private int $ttlSeconds = 300,
    ) {
    }

    public function store(string $attemptToken, #[\SensitiveParameter] CardInput $card): void
    {
        $payload = json_encode([
            'n' => $card->number,
            'm' => $card->expireMonth,
            'y' => $card->expireYear,
            'c' => $card->cvv,
            'h' => $card->holderName,
            'b' => $card->brand->value,
        ], \JSON_THROW_ON_ERROR);

        $encrypted = $this->encryptor->encrypt($payload, 'ephemeral:' . $attemptToken);

        $item = $this->cachePool->getItem($this->cacheKey($attemptToken));
        $item->set($encrypted);
        $item->expiresAfter(max(60, min(900, $this->ttlSeconds)));
        $this->cachePool->save($item);
    }

    public function consume(string $attemptToken): ?CardInput
    {
        $key = $this->cacheKey($attemptToken);
        $item = $this->cachePool->getItem($key);
        if (!$item->isHit()) {
            return null;
        }

        $encrypted = $item->get();
        // Tek kullanımlık: şifre çözme sonucundan bağımsız olarak hemen sil
        $this->cachePool->deleteItem($key);

        if (!is_string($encrypted) || $encrypted === '') {
            return null;
        }

        $json = $this->encryptor->decrypt($encrypted, 'ephemeral:' . $attemptToken);
        $data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            return null;
        }

        $number = is_string($data['n'] ?? null) ? $data['n'] : '';
        $month = is_string($data['m'] ?? null) ? $data['m'] : '';
        $year = is_string($data['y'] ?? null) ? $data['y'] : '';
        $cvv = is_string($data['c'] ?? null) ? $data['c'] : '';
        $holder = is_string($data['h'] ?? null) ? $data['h'] : '';
        $brandRaw = is_string($data['b'] ?? null) ? $data['b'] : '';

        return new CardInput(
            number: $number,
            expireMonth: $month,
            expireYear: $year,
            cvv: $cvv,
            holderName: $holder,
            brand: CardBrand::tryFrom($brandRaw),
        );
    }

    public function purge(string $attemptToken): void
    {
        $this->cachePool->deleteItem($this->cacheKey($attemptToken));
    }

    private function cacheKey(string $attemptToken): string
    {
        return self::CACHE_PREFIX . hash('sha256', $attemptToken);
    }
}
