<?php

declare(strict_types=1);

namespace App\Entity\Customer;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\Customer as BaseCustomer;
use Dotit\SyliusAuctionPlugin\Entity\CustomerTrait as DotitSyliusAuctionPluginCustomerTrait;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_customer")
 */
class Customer extends BaseCustomer
{
    use DotitSyliusAuctionPluginCustomerTrait;
    /**
     * @var string|null
     *
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    protected $customerNoErp;

    public function getCustomerNoErp(): ?string
    {
        return $this->customerNoErp;
    }

    public function setCustomerNoErp(?string $customerNoErp): void
    {
        $this->customerNoErp = $customerNoErp;
    }
}
