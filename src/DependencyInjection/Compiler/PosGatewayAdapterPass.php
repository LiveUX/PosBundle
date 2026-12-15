<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\DependencyInjection\Compiler;

use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Etiketlenmiş tüm PosGatewayAdapterInterface servislerini öncelik sırasıyla PosGatewayRegistry'ye bağlar.
 */
final class PosGatewayAdapterPass implements CompilerPassInterface
{
    public const string TAG = 'liveux_pos.gateway_adapter';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(PosGatewayRegistry::class)) {
            return;
        }

        $items = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $serviceId => $tags) {
            $priority = 0;
            foreach ($tags as $attrs) {
                if (is_array($attrs) && is_int($attrs['priority'] ?? null)) {
                    $priority = $attrs['priority'];
                }
            }
            $items[] = ['id' => $serviceId, 'priority' => $priority];
        }

        usort($items, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        $references = array_map(
            static fn (array $item): Reference => new Reference($item['id']),
            $items,
        );

        $container->getDefinition(PosGatewayRegistry::class)->setArgument('$adapters', $references);
    }
}
