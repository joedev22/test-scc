<?php

/*
 * This file is part of the Sylius package.
 *
 * (c) Paweł Jędrzejewski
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
final class ProductPriceRangeFilter extends AbstractContextAwareFilter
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
        if (!isset($value['max']) || !isset($value['min'])) {
            return;
        }

        Assert::keyExists($context, ContextKeys::CHANNEL);
        $channel = $context[ContextKeys::CHANNEL];

        $entityRepository = $queryBuilder->getEntityManager()->getRepository(ProductInterface::class);

        $productIdParameterName = $queryNameGenerator->generateParameterName('productId');
        $enabledParameterName = $queryNameGenerator->generateParameterName('enabled');

        $subQuery = $entityRepository->createQueryBuilder('m')
            ->select('min(v.position)')
            ->innerJoin('m.variants', 'v')
            ->andWhere(sprintf('m.id = :%s', $productIdParameterName))
            ->andWhere(sprintf('v.enabled = :%s', $enabledParameterName))
        ;

        $rootAlias = $queryBuilder->getRootAliases()[0];

        $queryBuilder
            ->addSelect('variant')
            ->addSelect('channelPricing')
            ->innerJoin(sprintf('%s.variants', $rootAlias), 'variant')
            ->innerJoin('variant.channelPricings', 'channelPricing')
            ->andWhere(
                $queryBuilder->expr()->in(
                    'variant.position',
                    str_replace(sprintf(':%s', $productIdParameterName), sprintf('%s.id', $rootAlias), $subQuery->getDQL()),
                ),
            )
            ->andWhere('channelPricing.channelCode = :channelCode')
            ->andWhere('channelPricing.price BETWEEN :pMin AND :pMax')
            ->setParameter($enabledParameterName, true)
            ->setParameter('channelCode', $channel->getCode())
            ->setParameter('pMin', $value['min'])
            ->setParameter('pMax', $value['max'])
        ;
    }

    public function getDescription(string $resourceClass): array
    {
        return [
            'price[min]' => [
                'type' => 'string',
                'required' => false,
                'property' => 'max',
            ],
            'price[max]' => [
                'type' => 'string',
                'required' => false,
                'property' => 'min',
            ],
        ];
    }
}
