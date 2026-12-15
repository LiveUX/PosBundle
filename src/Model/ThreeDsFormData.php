<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\ThreeDsMode;

/**
 * Banka 3D Secure yönlendirme form verisi veya hazır HTML çıktısı.
 */
final readonly class ThreeDsFormData
{
    /**
     * @param array<string, string> $inputs
     */
    public function __construct(
        public string $attemptToken,
        public ThreeDsMode $resolvedMode,
        public ?string $gatewayUrl = null,
        public string $method = 'POST',
        public array $inputs = [],
        public ?string $rawHtml = null,
        public ?string $fallbackReason = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'attemptToken' => $this->attemptToken,
            'resolvedMode' => $this->resolvedMode->value,
            'gatewayUrl' => $this->gatewayUrl,
            'method' => $this->method,
            'inputs' => $this->inputs,
            'rawHtml' => $this->rawHtml,
            'fallbackReason' => $this->fallbackReason,
        ];
    }
}
