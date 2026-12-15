<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Exception;

final class PosGatewayException extends \RuntimeException implements PosExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?string $gatewayCode = null,
        public readonly ?string $providerCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
