<?php


namespace App\Command;

use App\Entity\Channel\Channel;
use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeTranslation;
use App\Entity\Product\ProductAttributeValue;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Channel\ChannelPricing;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;


class UpdateProductsPriceCommand extends Command
{
    protected static $defaultName = 'update:product-price';

    private $entityManager;
    private $channelRepository;
    private $productAttributeRepository;
    private $apiUrl = 'http://41.227.23.195:8048/ServiceManageTech.svc/ProductPricing/';

    public function __construct(
        EntityManagerInterface $entityManager,
        RepositoryInterface $channelRepository,
        RepositoryInterface $productAttributeRepository,
    )
    {
        $this->entityManager = $entityManager;
        $this->channelRepository = $channelRepository;
        $this->productAttributeRepository = $productAttributeRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Update the price of products.')
            ->setHelp('This command updates the price of products in Sylius.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $numberOfUpdatedProducts = 0;

        // Fetch all products
        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $products = $productRepository->findBy(['arriving' => 0]);

        // Set the prices for products
        $prices = $this->fetchProductsPriceFromApi();

        if (count($prices) < 2) {
            dump(count($prices));die;
        }

        $promoDescExist=false;
        $attributePromoDesc = $this->productAttributeRepository->findOneBy(['code' => 'promoDesc']);
        if($attributePromoDesc){
            $promoDescExist=true;
        }else{
            $promoDescExist=$this->createProductAttributePromoDescription();
            $attributePromoDesc = $this->productAttributeRepository->findOneBy(['code' => 'promoDesc']);
        }

        $promoPercExist=false;
        $attributePromoPerc = $this->productAttributeRepository->findOneBy(['code' => 'promoPerc']);
        if($attributePromoPerc){
            $promoPercExist=true;
        }else{
            $promoPercExist=$this->createProductAttributePromoPercentage();
            $attributePromoPerc = $this->productAttributeRepository->findOneBy(['code' => 'promoPerc']);
        }

        $promoFlagExist=false;
        $attributePromoFlag = $this->productAttributeRepository->findOneBy(['code' => 'promoFlag']);
        if($attributePromoFlag){
            $promoFlagExist=true;
        }else{
            $promoFlagExist=$this->createProductAttributePromoFlag();
            $attributePromoFlag = $this->productAttributeRepository->findOneBy(['code' => 'promoFlag']);
        }

        // Get the default channel
        $defaultChannel = $this->channelRepository->findOneByCode('FASHION_WEB');

        $batchSize = 100;
        foreach ($products as $product) {
            // Retrieve the existing variant of the product
            $productVariant = $product->getVariants()->first();
            if (!$productVariant) {
                continue;
            }
            $productVariant->setProduct($product);

            // Find the corresponding price value based on the product code (BarcodeNo)
            $productCode = $product->getCode();
            $matchingPrice = array_filter($prices, function ($item) use ($productCode) {
                return $item['No'] === $productCode;
            });

            // Reset the array keys
            $matchingPrice = array_values($matchingPrice);
            $product->setEnabled(false);
            // Update the price if a matching price is found
            if (!empty($matchingPrice)) {
                $price = (float) str_replace(',', '.', $matchingPrice[0]['UnitPriceDiscounted']);
                $discountPercentage = $matchingPrice[0]['DiscountPercentage'];
                $priceDiscounted = (float) str_replace('.', ',', $matchingPrice[0]['UnitPrice']);
                $discountDescription = $matchingPrice[0]['DiscountDescription'];

                // Find the channel pricing for the product variant and default channel
                $channelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);

                if (!$channelPricing) {
                    continue;
                }

                // Set the price for the channel pricing
                $promo = false;
                if ($price > $priceDiscounted) {
                    $channelPricing->setOriginalPrice($price * 100);
                    $channelPricing->setPrice($price * 100);
                    $channelPricing->setMinimumPrice($price * 100);
                }else {
                    $promo = true;
                    $channelPricing->setOriginalPrice($priceDiscounted * 100);
                    $channelPricing->setPrice($price * 100);
                    $channelPricing->setMinimumPrice($price * 100);
                }

                /*$channelPricing->setPrice($priceDiscounted*100);
                $channelPricing->setMinimumPrice($priceDiscounted*100);

                if($discountPercentage!=="" && $discountPercentage!=="0") {
                    if($priceDiscounted!=="") {
                        $priceDiscounted=(int)$priceDiscounted;
                    }else{
                        $priceDiscounted=(100-((int)$discountPercentage))*$price;
                    }
                    $channelPricing->setPrice($priceDiscounted*100);
                    $channelPricing->setMinimumPrice($priceDiscounted*100);
                }

                if($priceDiscounted!=="" && $priceDiscounted!=="0" && $priceDiscounted!==$price) {
                    $channelPricing->setPrice((int)$priceDiscounted*100);
                    $channelPricing->setMinimumPrice((int)$priceDiscounted*100);
                }*/

                // Add or update the channel pricing
                $productVariant->addChannelPricing($channelPricing);

                if($promo){
                    $existingValue = $product->getAttributeByCodeAndLocale('promoDesc'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                    $attributeValue = new ProductAttributeValue();
                    $attributeValue->setAttribute($attributePromoDesc);
                    $attributeValue->setValue($discountDescription);
                    $product->addAttribute($attributeValue);
                } elseif($discountDescription===""&&$promoDescExist){
                    $existingValue = $product->getAttributeByCodeAndLocale('promoDesc'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                }

                if(($promo && $promoPercExist)){
                    $existingValue = $product->getAttributeByCodeAndLocale('promoPerc'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                    $attributeValue = new ProductAttributeValue();
                    $attributeValue->setAttribute($attributePromoPerc);
                    $attributeValue->setValue($discountPercentage);
                    $product->addAttribute($attributeValue);

                    $existingValue = $product->getAttributeByCodeAndLocale('promoFlag'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                    $attributeValue = new ProductAttributeValue();
                    $attributeValue->setAttribute($attributePromoFlag);
                    $attributeValue->setValue("En promo");
                    $product->addAttribute($attributeValue);
                } elseif(!$promo){
                    $existingValue = $product->getAttributeByCodeAndLocale('promoPerc'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                    $existingValue = $product->getAttributeByCodeAndLocale('promoFlag'); // Replace 'attribute_code' with the actual attribute code
                    if ($existingValue !== null) {
                        $product->removeAttribute($existingValue);
                    }
                }

                $numberOfUpdatedProducts++;
                $product->setEnabled(true);
            }

            $product->addVariant($productVariant);


            // Persist the changes
            $this->entityManager->persist($product);
            $channelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
            $product=$this->updatePriceOfProductVariant($product, $channelPricing, $defaultChannel);

            // Flush and clear the entity manager periodically to release memory
            if ($numberOfUpdatedProducts % $batchSize === 0) {
                $this->entityManager->flush();
                //$this->entityManager->clear();
            }
        }

        // Flush the changes to the database
        $this->entityManager->flush();
        $this->entityManager->clear();

        $output->writeln('<info>'.$numberOfUpdatedProducts.' Products price has been updated successfully.</info>');

        return Command::SUCCESS;
    }

    private function fetchProductsPriceFromApi()
    {
        $httpClient = HttpClient::create();
        $response = $httpClient->request('POST', $this->apiUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'itemNo' => '',
                'company' => 'fnac',
                'startRecord' => 0,
                'maxRecords' => -1
            ]),
        ]);

        if ($response->getStatusCode() === 200) {
            $content = $response->toArray();
            $results = $content['ProductPricingResult'];

            // Extract "BarcodeNo" and "UnitPrice" from each result
            $filteredResults = [];
            foreach ($results as $result) {
                $filteredResults[] = [
                    'No' => $result['No'],
                    'UnitPrice' => $result['UnitPrice'],
                    'DiscountDescription' => $result['Description'],
                    'DiscountPercentage' => $result['DiscountPercentage'],
                    'UnitPriceDiscounted' => $result['UnitPriceDiscounted'],
                ];
            }

            return $filteredResults;
        }

        return [];
    }

    private function fetchProductsFromFile()
    {
        // Replace with the actual file path to your JSON data
        $jsonFilePath = '/home/dotit/Bureau/dotit/Sylius/Api/darty_api/ProductPricing.txt';

        // Read JSON data from the file
        $jsonString = file_get_contents($jsonFilePath);

        if ($jsonString === false) {
            throw new \RuntimeException('Unable to read JSON data from the file.');
        }

        $jsonData = json_decode($jsonString, true);

        if ($jsonData === null) {
            throw new \RuntimeException('Invalid JSON data in the file.');
        }

        // Extract "ProductPricingResult" from the JSON data
        $results = $jsonData['ProductPricingResult'];

        // Extract specific fields and format the data as needed
        $filteredResults = [];
        foreach ($results as $result) {
            $filteredResults[] = [
                'No' => $result['No'],
                'UnitPrice' => $result['UnitPrice'],
                'DiscountDescription' => $result['Description'],
                'DiscountPercentage' => $result['DiscountPercentage'],
                'UnitPriceDiscounted' => $result['UnitPriceDiscounted'],
            ];
        }

        return $filteredResults;
    }

    private function createProductAttributePromoDescription(): bool
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode('promoDesc');
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Discount description');
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Description promo');
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(false);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            $this->entityManager->flush();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function createProductAttributePromoPercentage(): bool
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode('promoPerc');
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Discount percentage');
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Pourcentage promo');
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(false);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            $this->entityManager->flush();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function createProductAttributePromoFlag(): bool
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode('promoFlag');
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Discount flag');
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Drapeau promo');
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(false);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            $this->entityManager->flush();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function updatePriceOfProductVariant
    (
        ProductInterface $product,
        ChannelPricing $channelPricing,
        Channel $defaultChannel
    ): ProductInterface
    {
        // Get the first variant as a template for duplication
        $templateVariant = $product->getVariants()->first();
        $productVariantCode = $templateVariant->getCode();
        $productVariantTunisExist=false;
        if (substr($productVariantCode, -strlen('-Inventory')) === '-Inventory') {
            $productVariantTunisExist=true;
        }

        $productVariants = $product->getVariants();
        if($productVariantTunisExist){
        foreach ($productVariants as $variant){
            $productVariantCode = $variant->getCode();
            if (substr($productVariantCode, -strlen('-Inventory')) === '-Inventory') {
                continue;
            }
            $VariantChannelPricing = $variant->getChannelPricingForChannel($defaultChannel);
            $VariantChannelPricing->setPrice($channelPricing->getPrice());
            $VariantChannelPricing->setOriginalPrice($channelPricing->getOriginalPrice());
            $VariantChannelPricing->setMinimumPrice($channelPricing->getMinimumPrice());
            $variant->addChannelPricing($VariantChannelPricing);
            $product->addVariant($variant);
        }
        }

        return $product;
    }
}
