<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\DependencyInjection\Compiler;

use LiveUX\PosBundle\DataCollector\LiveUXHubDataCollector;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Tüm kurulu LiveUX paketleri arasında ortak "liveux" Web Profiler Hub sekmesini kaydeder.
 */
final class LiveUXProfilerHubPass implements CompilerPassInterface
{
    public const string HUB_SERVICE_ID = 'liveux.profiler.hub_collector';
    public const string PANEL_TAG = 'liveux.profiler_panel';

    public function __construct(
        private readonly string $hubTemplate = '@LiveUXPos/profiler/liveux_hub.html.twig',
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('profiler')) {
            return;
        }

        $panels = $this->collectPanels($container);
        if ($panels === []) {
            return;
        }

        if ($container->hasDefinition(self::HUB_SERVICE_ID)) {
            $existing = $container->getDefinition(self::HUB_SERVICE_ID);
            $arguments = $existing->getArguments();
            $existingPanels = is_array($arguments[0] ?? null) ? $arguments[0] : [];
            $existing->setArgument(0, $this->mergePanels($existingPanels, $panels));

            return;
        }

        $definition = new Definition(LiveUXHubDataCollector::class, [$panels]);
        $definition->addTag('data_collector', [
            'id' => 'liveux',
            'template' => $this->hubTemplate,
            'priority' => 250,
        ]);

        $container->setDefinition(self::HUB_SERVICE_ID, $definition);
    }

    /**
     * @return list<array{id: string, label: string, template: string, priority: int}>
     */
    private function collectPanels(ContainerBuilder $container): array
    {
        $byId = [];
        foreach ($container->findTaggedServiceIds(self::PANEL_TAG, true) as $tags) {
            foreach ($tags as $attrs) {
                if (!is_array($attrs)) {
                    continue;
                }
                $id = is_string($attrs['id'] ?? null) ? trim($attrs['id']) : '';
                $template = is_string($attrs['template'] ?? null) ? trim($attrs['template']) : '';
                if ($id === '' || $template === '') {
                    continue;
                }
                $label = is_string($attrs['label'] ?? null) && trim($attrs['label']) !== '' ? trim($attrs['label']) : $id;
                $priority = is_int($attrs['priority'] ?? null) ? $attrs['priority'] : 0;

                $byId[$id] = [
                    'id' => $id,
                    'label' => $label,
                    'template' => $template,
                    'priority' => $priority,
                ];
            }
        }

        $panels = array_values($byId);
        self::sortPanels($panels);

        return $panels;
    }

    /**
     * @param array<mixed>                                                            $existingPanels
     * @param list<array{id: string, label: string, template: string, priority: int}> $discoveredPanels
     *
     * @return list<array{id: string, label: string, template: string, priority: int}>
     */
    private function mergePanels(array $existingPanels, array $discoveredPanels): array
    {
        $byId = [];
        foreach ($existingPanels as $entry) {
            if (
                is_array($entry)
                && is_string($entry['id'] ?? null)
                && $entry['id'] !== ''
                && is_string($entry['template'] ?? null)
                && $entry['template'] !== ''
            ) {
                $byId[$entry['id']] = [
                    'id' => $entry['id'],
                    'label' => is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : $entry['id'],
                    'template' => $entry['template'],
                    'priority' => is_int($entry['priority'] ?? null) ? $entry['priority'] : 0,
                ];
            }
        }

        foreach ($discoveredPanels as $panel) {
            $byId[$panel['id']] = $panel;
        }

        $merged = array_values($byId);
        self::sortPanels($merged);

        return $merged;
    }

    /**
     * @param list<array{id: string, label: string, template: string, priority: int}> $panels
     */
    private static function sortPanels(array &$panels): void
    {
        usort($panels, static function (array $a, array $b): int {
            if ($a['priority'] !== $b['priority']) {
                return $b['priority'] <=> $a['priority'];
            }

            return strcmp($a['label'], $b['label']);
        });
    }
}
