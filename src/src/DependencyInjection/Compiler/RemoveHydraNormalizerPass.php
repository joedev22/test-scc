<?php

namespace App\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RemoveHydraNormalizerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // Supprime la définition si elle existe
        if ($container->hasDefinition('Sylius\Bundle\ApiBundle\Serializer\HydraErrorNormalizer')) {
            $container->removeDefinition('Sylius\Bundle\ApiBundle\Serializer\HydraErrorNormalizer');
        }

        if ($container->hasAlias('Sylius\Bundle\ApiBundle\Serializer\HydraErrorNormalizer')) {
            $container->removeAlias('Sylius\Bundle\ApiBundle\Serializer\HydraErrorNormalizer');
        }
    }
}
