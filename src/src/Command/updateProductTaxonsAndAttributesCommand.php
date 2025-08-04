<?php

namespace App\Command;

use App\Entity\Product\Product;
use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeTranslation;
use App\Entity\Product\ProductAttributeValue;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use App\Entity\Product\ProductTaxon;
use Sylius\Component\Core\Model\ProductInterface;

ini_set("default_socket_timeout", 1000);

class updateProductTaxonsAndAttributesCommand extends Command
{
    protected static $defaultName = 'update:products:attributes:taxons';

    private $productRepository;
    private $entityManager;
    private $taxonRepository;
    private $productAttributeRepository;
    private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/ProductCatalog/';
    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        RepositoryInterface $taxonRepository,
        RepositoryInterface $productAttributeRepository,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->taxonRepository = $taxonRepository;
        $this->productAttributeRepository = $productAttributeRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Update products from API to Sylius')
            ->setHelp('This command update products to Sylius from an API.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        // Fetch products from the API
        $products = $this->fetchProductsFromApi();

        if (count($products) < 2) {
            dump(count($products));die;
        }
        //$this->deleteProductTaxons($products, $output);
        echo "Deleting Attributes...\n";
        $this->deleteProductAttributes($products, $output);
        echo "Deleting Brands...\n";
        $this->deleteProductsBrand($products, $output);

        //$this->updateProductTaxons($products, $output);
        echo "Updating products...\n";
        $this->updateProductAttributes($products, $output);

        return Command::SUCCESS;
    }

    private function fetchProductsFromApi()
    {
        $httpClient = HttpClient::create();
        $response = $httpClient->request('POST', $this->apiUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'itemNo' => '',
                'company' => 'fnac'
            ]),
        ]);

        if ($response->getStatusCode() === 200) {
            $content = $response->toArray();
            return $content['ProductCatalogResult'];
        }

        return [];
    }

    private function fetchProductsFromFile()
    {
        // Replace with the actual file path to your JSON data
        $jsonFilePath = '/home/dotit/Bureau/dotit/Sylius/Api/darty_api/ProductCatalog.txt';

        // Read JSON data from the file
        $jsonString = file_get_contents($jsonFilePath);

        if ($jsonString === false) {
            throw new \RuntimeException('Unable to read JSON data from the file.');
        }

        $jsonData = json_decode($jsonString, true);

        if ($jsonData === null) {
            throw new \RuntimeException('Invalid JSON data in the file.');
        }

        // Process the JSON data as needed
        return $jsonData['ProductCatalogResult'];
    }

    private function updateProductTaxons($products, $output)
    {
        $updatedProductsNumber=0;
        $fetchedProducts = [];
        foreach ($products as $productData) {

            if (in_array($productData['No'], $fetchedProducts)) {
                continue;
            }
            $fetchedProducts [] =$productData['No'];

            $barcode = $productData['BarcodeNo'];
            $description = $productData['Description'];
            //$price = $productData['UnitPrice'];
            //$inventory = $productData['Inventory'];
            $no = $productData['No'];
            $fistLevel = $productData['FistLevelId'];
            $secondLevel = $productData['SecondLevelId'];
            $thirdLevel = $productData['ThirdLevelId'];
            $attributes = $productData['Attributes'];
            $fourthLevel = $productData['FourthLevelId'];
            //$output->writeln('<info>'.$no.' product have been added successfully.'.'</info>');
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                dump($description);
                $product->setName($description);
                // Determine the taxon code based on the product level
                $taxonCode = '';
                if ($fourthLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel.$thirdLevel.$fourthLevel;
                } elseif ($thirdLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel.$thirdLevel;
                } elseif ($secondLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel;
                } elseif ($fistLevel !== '') {
                    $taxonCode = $fistLevel;
                }

                // Skip the product if no valid taxon code is found
                if (!$taxonCode) {
                    continue;
                }
                // Set the taxon for the product
                $productTaxon = $this->setTaxonToProduct($product, $taxonCode);

                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
        $output->writeln('<info>'.$updatedProductsNumber.'/'.count($products).' products taxons have been updated successfully.'.'</info>');
    }

    private function setTaxonToProduct(ProductInterface $product, string $taxonCode)
    {
        $taxon = $this->taxonRepository->findOneBy(['code' => $taxonCode]);
        if ($taxon) {
            $productTaxon = new ProductTaxon();
            $productTaxon->setProduct($product);
            $productTaxon->setTaxon($taxon);
            $product->addProductTaxon($productTaxon);
            $taxonParent = $taxon->getParent();
            while ($taxonParent != null) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($taxonParent);
                $product->addProductTaxon($productTaxon);
                $taxonParent = $taxonParent->getParent();
            }
            // Set the main taxon
            $product->setMainTaxon($taxon);
            return $productTaxon;
        }
        return null;
    }

    private function updateProductAttributes(mixed $products, OutputInterface $output)
    {
        $updatedProductsNumber=0;
        $fetchedProducts = [];
        $attributeBarCode = $this->productAttributeRepository->findOneBy(['code' => 'barcode']);
        foreach ($products as $productData) {

            if (in_array($productData['No'], $fetchedProducts)) {
                continue;
            }
            $fetchedProducts [] =$productData['No'];

            $barcode = $productData['BarcodeNo'];
            $description = $productData['Description'];
            //$price = $productData['UnitPrice'];
            //$inventory = $productData['Inventory'];
            $no = $productData['No'];
            $fistLevel = $productData['FistLevelId'];
            $secondLevel = $productData['SecondLevelId'];
            $thirdLevel = $productData['ThirdLevelId'];
            $attributes = $productData['Attributes'];
            $fourthLevel = $productData['FourthLevelId'];
            //$output->writeln('<info>'.$no.' product have been added successfully.'.'</info>');
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                $attributeValue = new ProductAttributeValue();
                $attributeValue->setAttribute($attributeBarCode);
                $attributeValue->setValue($barcode);
                $attributeValue->setLocaleCode('fr_FR');
                $product->addAttribute($attributeValue);
                $product=$this->setProductAttributeAndBrand($product, $attributes);

                echo "Persisting product {$product}\n";
                $this->entityManager->persist($product);
                $this->entityManager->flush();
            }
        }
        $this->entityManager->flush();
        $output->writeln('<info>'.$updatedProductsNumber.'/'.count($products).' products attributes have been updated successfully.'.'</info>');
    }

    private function setProductAttributeAndBrand(ProductInterface $product, $attributes): ProductInterface
    {
        $brandRepository = $this->entityManager->getRepository(Brand::class);
        $attributesList = "";
        $nbAttributes = 0;
        foreach ($attributes as $attribute) {
            $attributeName=$attribute['AttributeName'];
            $attributeRealValue=$attribute['AttributeValue'];
            $attributeNameID=$attribute['AttributeNameID'];
            if (strtolower($attributeRealValue) == "nd" || $attributeName == "N° code barre") {
                continue;
            }
            if(strtolower($attributeName)!=="marque" && $attributeName!=="N° code barre") {
                $existingAttribute = $product->getAttributeByCodeAndLocale($attributeName);
                $productAttribute = $this->productAttributeRepository->findOneBy(['code' => $attributeNameID.'_att']);
                if(!$productAttribute) {
                    $productAttribute=$this->createProductDynamicAttribute($attributeName, $attributeNameID.'_att');
                }
                $attributeValue = new ProductAttributeValue();
                $attributeValue->setAttribute($productAttribute);
                $attributeValue->setValue($attributeRealValue);
                $attributeValue->setLocaleCode("fr_FR");
                $product->addAttribute($attributeValue);
                if (strtolower($attributeName)!=="garantie" && strtolower($attributeRealValue) !== "nd") {
                    $nbAttributes ++;
                    if ($nbAttributes < 6) {
                        $attributesList .= "- ".$attributeName." : ".$attributeRealValue."\n";
                    }
                }
            }else{
                $brand = $brandRepository->findOneBy(['name' => trim($attributeRealValue)]);
                if(!$brand) {
                    $brand = new Brand();
                    $brand->setName($attributeRealValue);
                    $brand->setCode($attributeRealValue);
                    $this->entityManager->persist($brand);
                    $this->entityManager->flush();
                }
                // Associate the brand with the product

                $product->setBrand($brand);

            }
            // update short Description

        }

        $translation = $product->getTranslation('fr_FR');
        $translation->setShortDescription($attributesList);
        $translation = $product->getTranslation('en_US');
        $translation->setShortDescription($attributesList);

        if ($nbAttributes == 0) {
            echo $product->getCode().";".$product->getName().";".$product->getShortDescription()."\n";
        }

        return $product;
    }

    private function createProductDynamicAttribute($attributeName, $attributeNameID): ProductAttribute
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode($attributeNameID);
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName($attributeName);
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName($attributeName);
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(true);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            $this->entityManager->flush();

            return $productAttribute;
        } catch (\Exception $e) {
            return $productAttribute;
        }
    }

    private function deleteProductTaxons(mixed $products, OutputInterface $output)
    {
        foreach ($products as $productData) {
            $no = $productData['No'];
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                foreach ($product->getProductTaxons() as $productTaxon) {
                    $product->removeProductTaxon($productTaxon);
                }
                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
    }

    private function deleteProductAttributes(mixed $products, OutputInterface $output)
    {
        foreach ($products as $productData) {
            $no = $productData['No'];
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                foreach ($product->getAttributes() as $productAttribute) {
                    $product->removeAttribute($productAttribute);
                }
                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
    }

    private function deleteProductsBrand(mixed $products, OutputInterface $output)
    {
        foreach ($products as $productData) {
            $no = $productData['No'];
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                $product->setBrand(null);
                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
    }
}
