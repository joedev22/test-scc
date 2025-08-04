<?php

declare(strict_types=1);

namespace App\Entity\Product;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Product\Model\ProductAssociation as BaseProductAssociation;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_product_association")
 */
class ProductAssociation extends BaseProductAssociation
{
    public function getAssociatedProducts(): Collection
    {
        return $this->associatedProducts->filter(function ($product) {
            return $product->isEnabled() === true;


        });
    }
}
