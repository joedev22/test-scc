<?php

declare(strict_types=1);

namespace App\Entity\Order;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\Order as BaseOrder;
use Dotit\SyliusStorePlugin\Entity\StoreInterface;
use Sylius\Bundle\MoneyBundle\Templating\Helper\MoneyHelper;
use Sylius\Bundle\MoneyBundle\Formatter\MoneyFormatter;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_order")
 */
class Order extends BaseOrder
{
  /**
     * @var StoreInterface|null
     *
     * @ORM\ManyToOne(targetEntity="Dotit\SyliusStorePlugin\Entity\StoreInterface", inversedBy="orders")
     * @ORM\JoinColumn(name="store_id", referencedColumnName="id", onDelete="SET NULL")
     */
    private $store;

    /**
     * @var string|null
     *
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    protected string $orderNoErp;

    public function getOrderNoErp(): ?string
    {
        return $this->orderNoErp;
    }

    public function setOrderNoErp(?string $orderNoErp): void
    {
        $this->orderNoErp = $orderNoErp;
    }

    /**
     * @return StoreInterface|null
     */
    public function getStore(): ?StoreInterface
    {
        return $this->store;
    }

    /**
     * @param StoreInterface|null $store
     */
    public function setStore(?StoreInterface $store): void
    {
        $this->store = $store;
    }

    public function getOrderPromotionTotal(): int
    {
        $totalwithoutpromotion = 0  ;
        $totalwithpromotion = 0  ;
        foreach($this->getItems() as $item){
            $totalwithoutpromotion +=($item->getOriginalUnitPrice()*$item->getQuantity());
            $totalwithpromotion +=($item->getUnitPrice()*$item->getQuantity());
        }
        return $totalwithoutpromotion-$totalwithpromotion+$this->getOrderCouponPromotionTotal();
    }

    public function getFormattedTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $total = $this->getTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($total,$currencyCode,$locale);

    }
    public function getFormattedOrderPromotionTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $orderpromotiontotal = $this->getOrderPromotionTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($orderpromotiontotal,$currencyCode,$locale);

    }
    public function getFormattedTaxTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $taxtotal = $this->getTaxTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($taxtotal,$currencyCode,$locale);

    }
    public function getFormattedTaxExcludedTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $excludedtaxtotal = $this->getTaxExcludedTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($excludedtaxtotal,$currencyCode,$locale);

    }
    public function getFormattedTaxIncludedTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $includedtaxtotal = $this->getTaxIncludedTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($includedtaxtotal,$currencyCode,$locale);

    }
    public function getFormattedShippingTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $shippingtotal = $this->getShippingTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($shippingtotal,$currencyCode,$locale);

    }
    public function getFormattedItemsTotal(): string
    {
        $moneyFormatter = new MoneyFormatter;
        $itemstotal = $this->getItemsTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($itemstotal,$currencyCode,$locale);

    }

    public function getTotalWithoutPromotion () : int
    {
        $totalwithoutpromotion = 0  ;
        foreach($this->getItems() as $item){
            $totalwithoutpromotion +=($item->getOriginalUnitPrice()*$item->getQuantity());
        }
        return ($totalwithoutpromotion);
    }
    public function getFormattedTotalWithoutPromotion () : string
    {
        $moneyFormatter = new MoneyFormatter;
        $totalwithoutpromotion = $this->getTotalWithoutPromotion();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($totalwithoutpromotion,$currencyCode,$locale);


    }

    public function getTotal(): int
    {
        return $this->total-$this->getOrderCouponPromotionTotal();
    }

    public function getOrderCouponPromotionTotal(): int
    {
        $couponPromotionTotal=0;
        $couponPromotionProductsCode=[];
        if($this->getPromotionCoupon()!==null &&
            $this->getPromotionCoupon()->getPromotion()->getRules()->first()->getType() === 'contains_product'){
            foreach ($this->getPromotionCoupon()->getPromotion()->getRules() as $rule){
                if($rule->getType() === 'contains_product'){
                    $productCode = $rule->getConfiguration()['product_code'];
                    $couponPromotionProductsCode[$productCode] = $productCode;
                }
            }
        }
        if($this->getPromotionCoupon()!==null &&
            $this->getPromotionCoupon()->getPromotion()->getRules()->first()->getType() === 'contains_product' &&
            $this->getPromotionCoupon()->getPromotion()->getActions()->first()->getType() === 'unit_fixed_discount') {
            foreach ($this->getItems() as $orderItem) {
                foreach ($orderItem->getUnits()->first()->getAdjustments() as $adjustment) {
                    if ($adjustment->getType() === 'order_unit_promotion' &&
                        isset($couponPromotionProductsCode[$orderItem->getProduct()->getCode()])
                    ) {
                        $promotion = $this->getPromotionCoupon()->getPromotion();
                        $couponPromotionTotal += $promotion->getActions()->first()->getConfiguration()[$this->getChannel()->getCode()]['amount']*$orderItem->getQuantity();
                    }
                }
            }
        }elseif($this->getPromotionCoupon()!==null &&
            $this->getPromotionCoupon()->getPromotion()->getRules()->first()->getType() === 'contains_product' &&
            $this->getPromotionCoupon()->getPromotion()->getActions()->first()->getType() === 'unit_percentage_discount') {
            foreach ($this->getItems() as $orderItem) {
                foreach ($orderItem->getUnits()->first()->getAdjustments() as $adjustment) {
                    if ($adjustment->getType() === 'order_unit_promotion' &&
                        isset($couponPromotionProductsCode[$orderItem->getProduct()->getCode()])
                    ) {
                        $promotion = $this->getPromotionCoupon()->getPromotion();
                        $couponPromotionTotal += $orderItem->getUnitPrice()*$promotion->getActions()->first()->getConfiguration()['percentage']*$orderItem->getQuantity();
                    }
                }
            }
        }
        $couponPromotionTotal=round($couponPromotionTotal/100)*100;
        return (int)$couponPromotionTotal;
    }

    public function getFormattedOrderCouponPromotionTotal () : string
    {
        $moneyFormatter = new MoneyFormatter;
        $orderCouponPromotionTotal = $this->getOrderCouponPromotionTotal();
        $currencyCode = $this-> getCurrencyCode() ;
        $locale = $this-> getLocaleCode();
        return $moneyFormatter->format($orderCouponPromotionTotal,$currencyCode,$locale);
    }

    public function __toString()
    {
        return (string) $this->getId();
    }
}
