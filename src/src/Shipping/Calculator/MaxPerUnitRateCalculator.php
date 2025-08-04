<?php
# src/ShippingCalculator/ParcelCalculator.php

declare(strict_types=1);

namespace App\Shipping\Calculator;

use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;
use Sylius\Component\Shipping\Calculator\CalculatorInterface;
use Sylius\Component\Shipping\Model\ShipmentInterface;

final class MaxPerUnitRateCalculator implements CalculatorInterface
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }
    public function calculate(ShipmentInterface $subject, array $configuration): int
    {

        $shippingCostAttribute = $this->entityManager->getRepository(ProductAttributeInterface::class)->findOneBy(['code' => 'shipping-cost']);
        $maxShippingCost = 0;

        foreach ($subject->getUnits() as $orderItemUnit) {
            $productCode = $orderItemUnit->getOrderItem()->getVariant()->getProduct()->getCode();
            $product = $this->entityManager->getRepository(ProductInterface::class)->findOneBy(['code' => $productCode]);
            $shippingCostAttributeValue = (int) $this->entityManager->getRepository(ProductAttributeValueInterface::class)
                ->findOneBy([
                    'attribute' => $shippingCostAttribute,
                    'subject' => $product
                    ])
                ->getValue();

            if( $shippingCostAttributeValue > $maxShippingCost){
                $maxShippingCost = $shippingCostAttributeValue;
            }
        }


        return (int) ($maxShippingCost * 100);
    }

    public function getType(): string
    {
        return 'max_per_unit_rate';
    }
}
