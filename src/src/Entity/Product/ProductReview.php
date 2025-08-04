<?php

declare(strict_types=1);

namespace App\Entity\Product;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\ProductReview as BaseProductReview;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_product_review")
 */
class ProductReview extends BaseProductReview
{
    /**
     * @var bool|null
     *
     * @ORM\Column(type="boolean", nullable=false)
     */
    protected bool $iRecommend;

    public function getIRecommend(): bool
    {
        return $this->iRecommend;
    }

    public function setIRecommend(bool $iRecommend): void
    {
        $this->iRecommend = $iRecommend;
    }
}
