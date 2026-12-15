<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * mews/pos ve alt HTTP istemcilerinin ürettiği PSR-3 log kayıtlarını maskeleyerek
 * kart numarası, CVV, StoreKey ve parolaların log dosyalarına sızmasını engeller.
 */
final class RedactingPsrLogger extends AbstractLogger
{
    public function __construct(
        private readonly LoggerInterface $inner,
    ) {
    }

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $cleanMessage = SensitiveDataSanitizer::sanitizeString((string) $message);
        $cleanContext = SensitiveDataSanitizer::sanitizeArray($context);

        $this->inner->log($level, $cleanMessage, $cleanContext);
    }
}
