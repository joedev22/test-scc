<?php
# src/Doctrine/ORM/ProductRepository.php

declare(strict_types=1);

namespace App\Repository;

use Loevgaard\SyliusBrandPlugin\Doctrine\ORM\ProductRepositoryInterface as LoevgaardSyliusBrandPluginProductRepositoryInterface;
use Loevgaard\SyliusBrandPlugin\Doctrine\ORM\ProductRepositoryTrait as LoevgaardSyliusBrandPluginProductRepositoryTrait;
use Sylius\Bundle\CoreBundle\Doctrine\ORM\ProductRepository as BaseProductRepository;
use Sylius\Component\Core\Model\TaxonInterface;

class ProductRepository extends BaseProductRepository implements LoevgaardSyliusBrandPluginProductRepositoryInterface
{
    use LoevgaardSyliusBrandPluginProductRepositoryTrait;

    // ...

    public function findByTaxonAndEnabled(TaxonInterface $taxon): array
    {
        return $this
            ->createQueryBuilder('product')
            ->distinct()
            ->addSelect('productTaxon')
            ->innerJoin('product.productTaxons', 'productTaxon')
            ->andWhere('productTaxon.taxon = :taxon')
            ->andWhere('product.enabled = :enabled')
            ->setParameter('taxon', $taxon)
            ->setParameter('enabled', 1)
            ->getQuery()
            ->getResult();
    }

    public function countByTaxonAndEnabled(TaxonInterface $taxon): int
    {
        return (int) $this
            ->createQueryBuilder('product')
            ->select('COUNT(product.id)')
            ->innerJoin('product.productTaxons', 'productTaxon')
            ->andWhere('productTaxon.taxon = :taxon')
            ->andWhere('product.enabled = :enabled')
            ->setParameter('taxon', $taxon)
            ->setParameter('enabled', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findAllPricesByTaxon(TaxonInterface $taxon)
    {
        $query = $this->createQueryBuilder('p')
            ->select('p.code as productCode', 'vcp.price as price')
            ->leftJoin('p.variants', 'v')
            ->leftJoin('v.channelPricings', 'vcp')
            ->leftJoin('p.productTaxons', 'productTaxon')
            ->andWhere('productTaxon.taxon = :taxon')
            ->andWhere('p.enabled = :enabled')
            ->setParameter('taxon', $taxon)
            ->setParameter('enabled', 1)
            ->getQuery();

        $results = $query->getResult();

        $prices = [];
        foreach ($results as $result) {
            $productId = $result['productCode'];
            $price = $result['price'];

            $prices[$productId] = $price;
        }

        return $prices;
    }

    public function findCustomProductPrices($products)
    {
        $query = $this->createQueryBuilder('p')
            ->select('p.code as productCode', 'vcp.price as price')
            ->leftJoin('p.variants', 'v')
            ->leftJoin('v.channelPricings', 'vcp')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $products)
            ->getQuery();

        $results = $query->getResult();

        $prices = [];
        foreach ($results as $result) {
            $productId = $result['productCode'];
            $price = $result['price'];

            $prices[$productId] = $price;
        }

        return $prices;
    }
    public function findByEnabled(): array
    {
        return $this
            ->createQueryBuilder('product')
            ->addSelect('product')
            ->andWhere('product.enabled = :enabled')
            ->setParameter('enabled', 1)
            ->getQuery()
            ->getResult();
    }

    public function findProductsByTaxonWithMinPriceAndLimit(TaxonInterface $taxon, int $minPrice, int $limit): array
    {
        $query = $this->createQueryBuilder('p')
            ->leftJoin('p.variants', 'v')
            ->leftJoin('v.channelPricings', 'vcp')
            ->leftJoin('p.productTaxons', 'productTaxon')
            ->andWhere('productTaxon.taxon = :taxon')
            ->andWhere('p.enabled = :enabled')
            ->andWhere('vcp.price > :minPrice')
            ->setParameter('taxon', $taxon)
            ->setParameter('enabled', 1)
            ->setParameter('minPrice', $minPrice)
            ->addOrderBy('vcp.price', 'ASC')
            ->setMaxResults($limit)
            ->getQuery();

        return $query->getResult();
    }

}
