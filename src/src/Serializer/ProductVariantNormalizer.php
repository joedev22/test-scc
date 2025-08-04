<?php

/*
 * This file is part of the Sylius package.
 *
 * (c) Paweł Jędrzejewski
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Serializer;

use ApiPlatform\Core\Api\IriConverterInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Sylius\Bundle\ApiBundle\SectionResolver\AdminApiSection;
use Sylius\Bundle\CoreBundle\CatalogPromotion\Checker\ProductVariantForCatalogPromotionEligibility;
use Sylius\Bundle\CoreBundle\SectionResolver\SectionProviderInterface;
use Sylius\Bundle\MoneyBundle\Formatter\MoneyFormatterInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Exception\MissingChannelConfigurationException;
use Sylius\Component\Core\Model\CatalogPromotionInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Inventory\Checker\AvailabilityCheckerInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Form\Extension\Core\DataTransformer\PercentToLocalizedStringTransformer;
use Symfony\Component\Serializer\Normalizer\ContextAwareNormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Webmozart\Assert\Assert;

/** @experimental */
final class ProductVariantNormalizer implements ContextAwareNormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const ALREADY_CALLED = 'sylius_product_variant_normalizer_already_called';

    public function __construct(
        private ProductVariantPricesCalculatorInterface $priceCalculator,
        private ChannelContextInterface $channelContext,
        private AvailabilityCheckerInterface $availabilityChecker,
        private SectionProviderInterface $uriBasedSectionContext,
        private IriConverterInterface $iriConverter,
        private MoneyFormatterInterface $moneyFormatter,
        private RepositoryInterface $catalogPromotionRepository,
        private ProductVariantForCatalogPromotionEligibility $checker,
    ) {
    }

    public function normalize($object, $format = null, array $context = [])
    {
        Assert::isInstanceOf($object, ProductVariantInterface::class);
        Assert::keyNotExists($context, self::ALREADY_CALLED);

        $context[self::ALREADY_CALLED] = true;
        $data = $this->normalizer->normalize($object, $format, $context);

        $data['inStock'] = $this->availabilityChecker->isStockAvailable($object);

        try {
            $channel = $this->channelContext->getChannel();
        } catch (ChannelNotFoundException) {
            return $data;
        }


        /** @var string $currencyCode */
        $currencyCode = $channel->getBaseCurrency()->getCode();

        $catalogPromotions = $this->catalogPromotionRepository->findActiveForChannel($channel);
        $hasCatalogPromotion = false;
        $variantCatalogPromotion = [];
        foreach ($catalogPromotions as $catalogPromotion) {
            if ($this->checker->isApplicableOnVariant($catalogPromotion, $object)){
                $hasCatalogPromotion = true;
                $variantCatalogPromotion = [
                    'startDate' => $catalogPromotion->getStartDate(),
                    'endDate' => $catalogPromotion->getEndDate()
                ];
            }
        }

        try {
            $percentFormatter = new PercentToLocalizedStringTransformer();
            $data['price'] = $this->priceCalculator->calculate($object, ['channel' => $channel]);
            $data['originalPrice'] = $this->priceCalculator->calculateOriginal($object, ['channel' => $channel]);
            $data['hasDiscount'] = $data['price'] != $data['originalPrice'];
            $data['discountPercentage'] = round((($data['originalPrice'] - $data['price'])/$data['originalPrice']) * 100);
            $data['formattedDiscountPercentage'] = (string) $data['discountPercentage']." %";
            $data['formattedPrice'] = $this->moneyFormatter->format($this->priceCalculator->calculate($object, ['channel' => $channel]), $currencyCode);
            $data['formattedOriginalPrice'] = $this->moneyFormatter->format($this->priceCalculator->calculateOriginal($object, ['channel' => $channel]), $currencyCode);
            $data['hasCatalogPromotion'] = $hasCatalogPromotion;
            $data['catalogPromotion'] = $variantCatalogPromotion;
        } catch (MissingChannelConfigurationException) {
            unset($data['price'], $data['originalPrice']);
        }

        /** @var ArrayCollection $appliedPromotions */
        $appliedPromotions = $object->getAppliedPromotionsForChannel($channel);
        if (!$appliedPromotions->isEmpty()) {
            $data['appliedPromotions'] = array_map(
                fn (CatalogPromotionInterface $catalogPromotion) => $this->iriConverter->getIriFromItem($catalogPromotion),
                $appliedPromotions->toArray(),
            );
        }

        return $data;
    }

    public function supportsNormalization($data, $format = null, $context = []): bool
    {
        if (isset($context[self::ALREADY_CALLED])) {
            return false;
        }

        return $data instanceof ProductVariantInterface && $this->isNotAdminApiSection();
    }

    private function isNotAdminApiSection(): bool
    {
        return !$this->uriBasedSectionContext->getSection() instanceof AdminApiSection;
    }
}
