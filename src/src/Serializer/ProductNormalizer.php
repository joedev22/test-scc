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
use BitBag\SyliusWishlistPlugin\Entity\WishlistProductInterface;
use BitBag\SyliusWishlistPlugin\Repository\WishlistRepositoryInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Dotit\SyliusAuctionPlugin\Entity\Auction;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Sylius\Bundle\CoreBundle\CatalogPromotion\Checker\ProductVariantForCatalogPromotionEligibility;
use Sylius\Bundle\MoneyBundle\Formatter\MoneyFormatterInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Exception\MissingChannelConfigurationException;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Customer\Context\CustomerContextInterface;
use Sylius\Component\Inventory\Checker\AvailabilityCheckerInterface;
use Sylius\Component\Product\Resolver\ProductVariantResolverInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Serializer\Normalizer\ContextAwareNormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Webmozart\Assert\Assert;
use Dotit\SyliusEaseOfPaymentPlugin\Service\EaseOfPaymentService;

/** @experimental */
final class ProductNormalizer implements ContextAwareNormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const ALREADY_CALLED = 'sylius_product_normalizer_already_called';

    public function __construct(
        private ProductVariantResolverInterface $defaultProductVariantResolver,
        private IriConverterInterface $iriConverter,
        private RepositoryInterface $wishlistProductRepository,
        private RepositoryInterface $wishlistRepository,
        private ProductVariantPricesCalculatorInterface $priceCalculator,
        private ChannelContextInterface $channelContext,
        private TokenStorageInterface $tokenStorage,
        private JWTTokenManagerInterface $JWTTokenManager,
        private MoneyFormatterInterface $moneyFormatter,
        private AvailabilityCheckerInterface $availabilityChecker,
        private RepositoryInterface $catalogPromotionRepository,
        private ProductVariantForCatalogPromotionEligibility $checker,
        private EaseOfPaymentService $easeOfPaymentService,
        private EntityManagerInterface $entityManager,
        private CustomerContextInterface $customerContext,
    ) {
    }

    public function normalize($object, $format = null, array $context = [])
    {
        Assert::isInstanceOf($object, ProductInterface::class);
        Assert::keyNotExists($context, self::ALREADY_CALLED);

        $context[self::ALREADY_CALLED] = true;

        $data = $this->normalizer->normalize($object, $format, $context);
        unset($data['reviews']);



        $productVariants = $object->getVariants();
        $data['inStock'] = false;

        foreach ($productVariants as $productVariant) {
            if (substr($productVariant->getCode(), -strlen('-Inventory')) === '-Inventory' && $this->availabilityChecker->isStockAvailable($productVariant)) {
                $data['inStock'] = true;
                break;
            }
        }

        $defaultVariant = $this->defaultProductVariantResolver->getVariant($object);
        //$data['defaultVariant'] = $defaultVariant === null ? null : $this->iriConverter->getIriFromItem($defaultVariant);
        try {
            $channel = $this->channelContext->getChannel();
        } catch (ChannelNotFoundException) {
            return $data;
        }

        if (isset($data['attributes'])) {
            $attributes = $data['attributes'];
            unset($data['attributes']);
            foreach ($attributes as $attribute) {
                if ($attribute['localeCode'] == $channel->getDefaultLocale()->getCode()) {
                    $data['attributes'][] = $attribute;
                }

            }
        }

        if (isset($data['auction'])  && null !== $data['auction']) {
            $auction = $this->entityManager->getRepository(Auction::class)->findOneBy(['id' => $data['auction']['id']]);
            if(null !==$this->customerContext->getCustomer()) {
                $data['auction']['isFollowed'] = $auction->hasFollower($this->customerContext->getCustomer());
            }
        }

        /** @var string $currencyCode */
        $currencyCode = $channel->getBaseCurrency()->getCode();

        $catalogPromotions = $this->catalogPromotionRepository->findActiveForChannel($channel);
        $hasCatalogPromotion = false;
        $variantCatalogPromotion = [];
        foreach ($catalogPromotions as $catalogPromotion) {
            if ($defaultVariant && $this->checker->isApplicableOnVariant($catalogPromotion, $defaultVariant)){
                $hasCatalogPromotion = true;
                $variantCatalogPromotion = [
                    'startDate' => $catalogPromotion->getStartDate()->format('Y-m-d H:i:s'),
                    'endDate' => $catalogPromotion->getEndDate()->format('Y-m-d H:i:s')
                ];
            }
        }

        if ($defaultVariant) {
            try {
                $dataVariantPrice = $this->priceCalculator->calculate($defaultVariant, ['channel' => $channel]);
                $dataVariantOriginalPrice = $this->priceCalculator->calculateOriginal($defaultVariant, ['channel' => $channel]);
                $dataOptionValues = $this->normalizer->normalize($defaultVariant->getOptionValues(), $format, $context);
                $dataFormattedVariantPrice = $this->moneyFormatter->format($dataVariantPrice, $currencyCode);
                $dataFormattedVariantOriginalPrice = $this->moneyFormatter->format($dataVariantOriginalPrice, $currencyCode);
                $dataDiscountPercentage = round((($dataVariantOriginalPrice - $dataVariantPrice)/$dataVariantOriginalPrice) * 100);

                $productEaseOfPayment=$this->easeOfPaymentService->getEaseOfPaymentForProduct($dataVariantPrice);
                $data['ProductEaseOfPayment']= $productEaseOfPayment->isHaveProductEaseOfPaymentModalities();
                $data['ProductEaseOfPaymentModalities']= $productEaseOfPayment->getEaseOfPaymentModalities();

                $data['defaultVariant'] = [
                    'id' => $defaultVariant->getId(),
                    'code' => $defaultVariant->getCode(),
                    'name' => $defaultVariant->getName(),
                    'optionValues' => $dataOptionValues,
                    'stockType' => $defaultVariant->getStockType(),
                    'price' => $dataVariantPrice,
                    'originalPrice' => $dataVariantOriginalPrice,
                    'formattedPrice' => $dataFormattedVariantPrice,
                    'formattedOriginalPrice' => $dataFormattedVariantOriginalPrice,
                    'hasDiscount' => $dataVariantPrice != $dataVariantOriginalPrice,
                    'hasCatalogPromotion' => $hasCatalogPromotion,
                    'catalogPromotion' => $variantCatalogPromotion,
                    'discountPercentage' => $dataDiscountPercentage,
                    'formattedDiscountPercentage' => (string) $dataDiscountPercentage." %",
                ];
            } catch (MissingChannelConfigurationException) {
                unset($data['defaultVariant']['price'], $data['defaultVariant']['originalPrice']);
            }
        }


        $wishList = false;
        if ($this->tokenStorage->getToken()) {
            $jwtData = $this->JWTTokenManager->decode($this->tokenStorage->getToken());

            if (isset($jwtData['wishlist'])) {
                $wishList = $this->wishlistRepository->findOneBy(['token' => $jwtData['wishlist'][0]['token']]);
            }
        }

        $wishListProduct = $this->wishlistProductRepository->findOneBy(['product' => $object, 'wishlist' => $wishList]);

        $data['wishlist'] = $wishListProduct instanceof WishlistProductInterface;

        return $data;
    }

    public function supportsNormalization($data, $format = null, $context = []): bool
    {
        if (isset($context[self::ALREADY_CALLED])) {
            return false;
        }

        return $data instanceof ProductInterface && $this->isShopOperation($context);
    }

    private function isShopOperation(array $context): bool
    {
        if (isset($context['item_operation_name'])) {
            return \str_starts_with($context['item_operation_name'], 'shop_get');
        }
        if (isset($context['collection_operation_name'])) {
            return \str_starts_with($context['collection_operation_name'], 'shop_get');
        }

        return false;
    }
}
