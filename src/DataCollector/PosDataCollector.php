<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\DataCollector;

use LiveUX\PosBundle\PosBundle;
use LiveUX\PosBundle\Profiler\PosProfilerRecorder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;

/**
 * Web Profiler üzerinde BIN sorgusu, POS yönlendirme ve işlem sürelerini maskeli olarak gösterir.
 */
final class PosDataCollector extends DataCollector
{
    public function __construct(
        private readonly PosProfilerRecorder $recorder,
    ) {
        $this->data = ['events' => []];
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $this->data = [
            'events' => $this->recorder->getEvents(),
        ];
    }

    public function getName(): string
    {
        return 'liveux_pos';
    }

    public function reset(): void
    {
        $this->data = ['events' => []];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getEvents(): array
    {
        /** @var list<array<string, mixed>> $events */
        $events = is_array($this->data['events'] ?? null) ? array_values($this->data['events']) : [];

        return $events;
    }

    public function getEventCount(): int
    {
        return count($this->getEvents());
    }

    public function getFailureCount(): int
    {
        $failures = 0;
        foreach ($this->getEvents() as $event) {
            if (($event['success'] ?? true) === false) {
                ++$failures;
            }
        }

        return $failures;
    }

    /**
     * @return array<string, mixed>
     */
    public function getLiveuxProfilerSummary(): array
    {
        $count = $this->getEventCount();
        $failures = $this->getFailureCount();

        return [
            'label' => 'Sanal POS',
            'shortLabel' => 'POS',
            'version' => PosBundle::VERSION,
            'count' => $count,
            'badge' => $failures > 0 ? sprintf('%d hata', $failures) : ($count > 0 ? sprintf('%d işlem', $count) : 'Hazır'),
            'status' => $failures > 0 ? 'error' : ($count > 0 ? 'success' : 'normal'),
            'metrics' => [
                ['label' => 'Kayıtlı Hareket', 'value' => (string) $count],
                ['label' => 'Başarısız', 'value' => (string) $failures, 'status' => $failures > 0 ? 'red' : 'green'],
            ],
        ];
    }
}
