<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Entity\OdemeDeneme;

/**
 * 3D Secure callback işleme sonucu.
 */
final readonly class CallbackHandlingResult
{
    public function __construct(
        public bool $success,
        public bool $idempotentReplay,
        public OdemeDeneme $attempt,
        public string $message,
        public ?string $redirectUrl = null,
    ) {
    }
}
