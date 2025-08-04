<?php

declare(strict_types=1);

namespace App\Entity\Order;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\OrderItem as BaseOrderItem;
use Sylius\Bundle\MoneyBundle\Formatter\MoneyFormatter;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_order_item")
 */
class OrderItem extends BaseOrderItem
{
    public function getFormattedTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $order = $this->getOrder();
        $total = $this->getTotal();

        $currencyCode = $order-> getCurrencyCode()  ;
        $locale = $order-> getLocaleCode();
        return $moneyFormatter->format($total,$currencyCode,$locale);

    }
    public function getFormattedUnitPrice(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $order = $this->getOrder();
        $unitprice = $this->getUnitPrice();

        $currencyCode = $order-> getCurrencyCode()  ;
        $locale = $order-> getLocaleCode();
        return $moneyFormatter->format($unitprice,$currencyCode,$locale);

    }
    public function getFormattedOriginalUnitPrice(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $order = $this->getOrder();
        $originalunitprice = $this->getOriginalUnitPrice();

        $currencyCode = $order-> getCurrencyCode()  ;
        $locale = $order-> getLocaleCode();
        return $moneyFormatter->format($originalunitprice,$currencyCode,$locale);

    }
    public function getFormattedDiscountedUnitPrice(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $order = $this->getOrder();
        $discountedunitprice = $this->getDiscountedUnitPrice();

        $currencyCode = $order-> getCurrencyCode()  ;
        $locale = $order-> getLocaleCode();
        return $moneyFormatter->format($discountedunitprice,$currencyCode,$locale);

    }
    public function getFormattedSubtotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $order = $this->getOrder();
        $subtotal = $this->getSubTotal();

        $currencyCode = $order-> getCurrencyCode()  ;
        $locale = $order-> getLocaleCode();
        return $moneyFormatter->format($subtotal,$currencyCode,$locale);

    }

    public function getOriginalTotal() : int
    {
        return $this->getQuantity() * $this->getUnitPrice();
    }
    public function setQuantity(int $quantity): void
        {
            parent::setQuantity($quantity);
        }
}
