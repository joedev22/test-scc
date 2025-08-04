<?php

namespace App\Command;

use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeTranslation;
use App\Entity\Product\ProductAttributeValue;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductsAttributes extends Command
{
    protected static $defaultName = 'tbc:set:products-attributes';

    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        RepositoryInterface $productAttributeRepository,
        SluggerInterface $slugger,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->productAttributeRepository = $productAttributeRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import attributes products from a CSV file')
            ->setHelp('This command import attributes products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsAttributes = $this->readAttributesFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->removeProductsAttributes($productsAttributes, $output);
        $this->setProductsAttributes($productsAttributes, $output);

        return Command::SUCCESS;
    }

    private function readAttributesFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $productsAttributes = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productsAttributes[$productCode]['material'] = $data[6];
                $productsAttributes[$productCode]['color'] = $data[7];
                $productsAttributes[$productCode]['shipping_cost'] = $data[11];
                $productsAttributes[$productCode]['shipping_deliverytime'] = $data[13];
                $productsAttributes[$productCode]['condition'] = $data[14];

                $productCount++;
                $output->writeln('<info> Readed from CSV : '.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return $productsAttributes;
    }

    private function removeProductsAttributes($productsAttributes, $output)
    {
        $productCount = 0;
        foreach ($productsAttributes as $productCode => $productAttributes) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                foreach ($product->getAttributes() as $productAttribute) {
                    $product->removeAttribute($productAttribute);
                }
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Attributes was removed from '.$productCode.' product.</info>');
                $output->writeln('<info> Removed : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info>'.$productCode.' product does not exist.</info>');
            }
            if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Attributes are removed from products.</info>');
    }

    private function setProductsAttributes($productsAttributes, $output)
    {
        $productCount = 0;
        foreach ($productsAttributes as $productCode => $productAttributes) {
            $productAttributesFromDB = [];
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                foreach ($productAttributes as $productAttributeName => $productAttributeValue) {
                    $productAttributeCode = $this->convertToCode($productAttributeName);
                    if(!isset($productAttributesFromDB[$productAttributeCode])){
                        $productAttribute = $this->productAttributeRepository->findOneBy(['code' => $productAttributeCode]);
                        if(!$productAttribute) {
                            $productAttributesFromDB[$productAttributeCode] = $this->createProductAttribute($productAttributeName);
                        } else {
                            $productAttributesFromDB[$productAttributeCode] = $productAttribute;
                        }
                    }

                    $attributeValueFr = new ProductAttributeValue();
                    $attributeValueFr->setAttribute($productAttributesFromDB[$productAttributeCode]);
                    $attributeValueFr->setValue($productAttributeValue);
                    $attributeValueFr->setLocaleCode("fr_FR");
                    $attributeValueFr->setProduct($product);
                    $product->addAttribute($attributeValueFr);

                    $attributeValueEn = new ProductAttributeValue();
                    $attributeValueEn->setAttribute($productAttributesFromDB[$productAttributeCode]);
                    $attributeValueEn->setValue($productAttributeValue);
                    $attributeValueEn->setLocaleCode("en_US");
                    $attributeValueEn->setProduct($product);
                    $product->addAttribute($attributeValueEn);
                }
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Attributes was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info>'.$productCode.' product does not exist.</info>');
            }
            if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Attributes are added from products.</info>');
    }

    private function createProductAttribute($attributeName): ProductAttribute
    {
        $productAttribute = new ProductAttribute();
        $attributeCode = $this->convertToCode($attributeName);
        $productAttribute->setCode($attributeCode);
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

    private function getTotalProducts($csvFile)
    {
        $totalProducts = 0;

        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            // Count the remaining rows
            while (($data = fgetcsv($handle, 0, ',')) !== false) {
                $totalProducts++;
            }

            fclose($handle);
        }

        return $totalProducts;
    }

    function convertToCode($input) {
        $output = strtolower($input);
        $output = trim($output);

        $output = str_replace(' ', '', $output);

        $output = preg_replace('/[Ééèêë]/u', 'e', $output);
        $output = preg_replace('/[àâä]/u', 'a', $output);
        $output = preg_replace('/[ôö]/u', 'o', $output);
        $output = preg_replace('/[ûü]/u', 'u', $output);
        $output = preg_replace('/[îï]/u', 'i', $output);
        $output = preg_replace('/[,().]/u', '', $output);
        $output = preg_replace('/[_&]/u', '-', $output);
        $output = preg_replace('/[Œ]/u', 'oe', $output);
        $output = preg_replace('/[ç]/u', 'c', $output);
        $output = preg_replace('/[\'‘’]/u', '', $output);

        return $output;
    }

}
