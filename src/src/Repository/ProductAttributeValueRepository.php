<?php

declare(strict_types=1);

namespace App\Repository;

use Sylius\Bundle\ProductBundle\Doctrine\ORM\ProductAttributeValueRepository as BaseProductAttributeValueRepository;

class ProductAttributeValueRepository extends BaseProductAttributeValueRepository
{
    public function findTextValueByAttribute($attribute)
    {
        $qb = $this->createQueryBuilder('p');
        $qb->select('p.text')
            ->andWhere('p.attribute = :attribute')
            ->setParameter('attribute', $attribute)
            ->groupBy('p.text')
            ->orderBy('p.text', 'ASC');

        return $qb->getQuery()->getResult();
    }
}
