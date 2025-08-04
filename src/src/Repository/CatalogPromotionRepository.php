<?php
declare(strict_types=1);

namespace App\Repository;

use Sylius\Bundle\PromotionBundle\Doctrine\ORM\CatalogPromotionRepository as BaseCatalogPromotionRepository;
use Sylius\Component\Core\Model\ChannelInterface;

class CatalogPromotionRepository extends BaseCatalogPromotionRepository
{

    public function findActiveForChannel(ChannelInterface $channel, \DateTime $date = null)
    {
        return $this->createQueryBuilder('o')
            ->where('o.startDate IS NULL OR o.startDate < :date')
            ->andWhere('o.endDate IS NULL OR o.endDate > :date')
            ->andWhere(':channel MEMBER OF o.channels')
            ->setParameter('channel', $channel)
            ->setParameter('date', $date ?: new \DateTime())
            ->addOrderBy('o.priority', 'DESC')
            ->getQuery()
            ->getResult()
            ;
    }

}
