<?php

declare(strict_types=1);

namespace App\Entity\Product;

use Doctrine\ORM\Mapping as ORM;
use Dotit\SyliusAuctionPlugin\Entity\ProductTrait as DotitSyliusAuctionPluginProductTrait;
use Loevgaard\SyliusBrandPlugin\Model\ProductInterface as LoevgaardSyliusBrandPluginProductInterface;
use Loevgaard\SyliusBrandPlugin\Model\ProductTrait as LoevgaardSyliusBrandPluginProductTrait;
use Sylius\Component\Core\Model\Product as BaseProduct;
use Sylius\Component\Product\Model\ProductTranslationInterface;
use Doctrine\Common\Collections\Collection;
use Dedi\SyliusSEOPlugin\Domain\SEO\Adapter\ReferenceableInterface;
use Dedi\SyliusSEOPlugin\Domain\SEO\Adapter\ReferenceableTrait;
use Dedi\SyliusSEOPlugin\Entity\SEOContent;
use Dedi\SyliusSEOPlugin\Domain\SEO\Adapter\RichSnippetSubjectInterface;
use Dedi\SyliusSEOPlugin\Domain\SEO\Adapter\RichSnippetProductSubjectTrait;


/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_product")
 */
class Product extends BaseProduct implements LoevgaardSyliusBrandPluginProductInterface, ReferenceableInterface, RichSnippetSubjectInterface
{
    use LoevgaardSyliusBrandPluginProductTrait;
    use ReferenceableTrait;
    use RichSnippetProductSubjectTrait;
    use DotitSyliusAuctionPluginProductTrait;

    /**
     * @ORM\Column(type="boolean", nullable=true)
     */
    private $arriving;

    public function setArriving($arriving): void
    {
        $this->arriving = $arriving;
    }

    public function isArriving(): ?bool
    {
        return $this->arriving;
    }

    /**
     * @ORM\Column(name="new_arrival", type="boolean", nullable=true)
     */
    private $newArrival;

    public function setNewArrival($newArrival): void
    {
        $this->newArrival = $newArrival;
    }

    public function isNewArrival(): ?bool
    {
        return $this->newArrival;
    }

    public function getNbAcceptedReviews(): ?int
    {
        return count($this->getAcceptedReviews());
    }

    protected function createTranslation(): ProductTranslationInterface
    {
        return new ProductTranslation();
    }

    public function getAssociations(): Collection
    {
       return $this->associations->filter(function ($association) {
           return count($association->getAssociatedProducts()) > 0;
       });
    }

    protected function createReferenceableContent(): ReferenceableInterface
    {
        return new SEOContent();
    }

    public function getRichSnippetSubjectParent(): ?RichSnippetSubjectInterface
    {
        return $this->getMainTaxon();
    }

    public function getRichSnippetSubjectType(): string
    {
        return 'product';
    }
}
