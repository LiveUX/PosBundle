<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Profiler;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Web Profiler paneli için tek istek boyunca gerçekleşen BIN, yönlendirme ve POS çağrılarını kaydeder.
 * Hassas kart/kimlik bilgisi asla kaydedilmez.
 */
final class PosProfilerRecorder implements ResetInterface
{
    /** @var list<array<string, mixed>> */
    private array $events = [];

    /**
     * @param array<string, mixed> $details
     */
    public function record(string $type, string $summary, bool $success, int $durationMs = 0, array $details = []): void
    {
        if (count($this->events) >= 100) {
            return;
        }

        $this->events[] = [
            'type' => $type,
            'summary' => $summary,
            'success' => $success,
            'durationMs' => max(0, $durationMs),
            'details' => $details,
            'timestamp' => (new \DateTimeImmutable())->format('H:i:s.v'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    public function reset(): void
    {
        $this->events = [];
    }
}
