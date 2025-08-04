<?php

/*
 * This file is part of the Sylius package.
 *
 * (c) Sylius Sp. z o.o.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Filter\Doctrine;

use ApiPlatform\Core\Bridge\Doctrine\Common\Filter\OrderFilterInterface;
use ApiPlatform\Core\Bridge\Doctrine\Orm\Filter\AbstractContextAwareFilter;
use ApiPlatform\Core\Bridge\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use Doctrine\ORM\QueryBuilder;
use Sylius\Bundle\ApiBundle\Serializer\ContextKeys;
use Sylius\Component\Core\Model\ProductInterface;
use Webmozart\Assert\Assert;

/** @experimental */
final class ProductPriceOrderFilter extends AbstractContextAwareFilter
{
    protected function filterProperty(
        string $property,
        $value,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        string $operationName = null,
        array $context = [],
    ): void {
        if ('order' !== $property || !isset($value['price'])) {
            return;
        }

        Assert::keyExists($context, ContextKeys::CHANNEL);
        $channel = $context[ContextKeys::CHANNEL];

        $entityRepository = $queryBuilder->getEntityManager()->getRepository(ProductInterface::class);

        $productIdParameterName = $queryNameGenerator->generateParameterName('productId');
        $enabledParameterName = $queryNameGenerator->generateParameterName('enabled');

        $subQuery = $entityRepository->createQueryBuilder('mForOrderByPrice')
            ->select('min(vForOrderByPrice.position)')
            ->innerJoin('mForOrderByPrice.variants', 'vForOrderByPrice')
            ->andWhere(sprintf('mForOrderByPrice.id = :%s', $productIdParameterName))
            ->andWhere(sprintf('vForOrderByPrice.enabled = :%s', $enabledParameterName))
        ;

        $rootAlias = $queryBuilder->getRootAliases()[0];

        $queryBuilder
            ->addSelect('variantForOrderByPrice')
            ->addSelect('channelPricingForOrderByPrice')
            ->innerJoin(sprintf('%s.variants', $rootAlias), 'variantForOrderByPrice')
            ->innerJoin('variantForOrderByPrice.channelPricings', 'channelPricingForOrderByPrice')
            ->andWhere(
                $queryBuilder->expr()->in(
                    'variantForOrderByPrice.position',
                    str_replace(sprintf(':%s', $productIdParameterName), sprintf('%s.id', $rootAlias), $subQuery->getDQL()),
                ),
            )
            ->andWhere('channelPricingForOrderByPrice.channelCode = :channelCode')
            ->orderBy('channelPricingForOrderByPrice.price', $value['price'])
            ->setParameter($enabledParameterName, true)
            ->setParameter('channelCode', $channel->getCode())
        ;
    }

    public function getDescription(string $resourceClass): array
    {
        return [
            'order[price]' => [
                'type' => 'string',
                'required' => false,
                'property' => 'price',
                'schema' => [
                    'type' => 'string',
                    'enum' => [
                        strtolower(OrderFilterInterface::DIRECTION_ASC),
                        strtolower(OrderFilterInterface::DIRECTION_DESC),
                    ],
                ],
            ],
        ];
    }
}
