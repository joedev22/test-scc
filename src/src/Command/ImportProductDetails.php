<?php

namespace App\Command;

use App\Repository\ProductRepository;
use MonsieurBiz\SyliusMenuPlugin\Entity\MenuItemInterface;
use MonsieurBiz\SyliusMenuPlugin\Factory\MenuItemFactoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuItemRepositoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuRepositoryInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\Console\Input\InputOption;

class ImportProductDetails extends Command
{
    protected static $defaultName = 'import:product-details';

    private $productRepository;
    private $productFactory;
    private $entityManager;

    public function __construct(
        ProductRepository $productRepository,
        ProductFactoryInterface $productFactory,
        EntityManagerInterface $entityManager,
    ) {
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->entityManager = $entityManager;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Add categories from CSV file')
            ->setHelp('This command adds categories to Sylius from a CSV file.')
            ->addArgument('product-details-file', InputArgument::REQUIRED, 'The path to the CSV file containing product details.')
            ->addArgument('product-file', InputArgument::REQUIRED, 'The path to the CSV file containing products.')
            ->addOption('check-products', 'c', InputOption::VALUE_NONE, 'Check product details');

    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $productDetailsFile = $input->getArgument('product-details-file');
        $productFile = $input->getArgument('product-file');
        $productDetails = $this->readProductsFromCsv($productDetailsFile, $productFile, true);
        $i = 0;

        if ($input->getOption('check-products')) {
            $this->checkProducts($productDetails);
            return Command::SUCCESS;
        }

        foreach ($productDetails as $productDetail) {
            if ($this->addProductDetails($productDetail, $input, $output)) {
                $i++;
            }

        }

        $output->writeln("<info>{$i} product details have been updated successfully.</info>");
        return Command::SUCCESS;
    }

    private function readProductsFromCsv($csvFile, $fullProducts, $code = false)
    {
        $productDetails = [];
        $productCodes = [];
        if ($code) {
            if (($handle = fopen($csvFile, "r")) !== false) {
                // Skip the header row
                fgetcsv($handle);

                while (($data = fgetcsv($handle, 0, ';')) !== false) {


                        $productDetail = [
                            'productCode' => $data[1],
                            'longDescription' => $data[2],
                            'metaTitle' => $data[3],
                            'metaDescription' => $data[4]
                        ];
                        $productDetails [] = $productDetail;

                }

                fclose($handle);
            }
            return $productDetails;
        }

        if (($handle = fopen($fullProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {
                $productCodes[$data[2]] = $data[0];

            }

            fclose($handle);
        }

        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {

                if (isset($productCodes[$data[1]])) {
                    $productDetail = [
                        'productCode' => $productCodes[$data[1]],
                        'shortDescription' => $data[2],
                        'longDescription' => $data[3],
                        'metaTitle' => $data[4],
                        'metaDescription' => $data[5]
                    ];
                    $productDetails [] = $productDetail;
                }
            }

            fclose($handle);
        }

        return $productDetails;
    }

    private function addProductDetails($productDetail, $input, $output)
    {
        $product = $this->productRepository->findOneBy(['code' => $productDetail['productCode']]);

        dump($productDetail['productCode']);
        if ($product) {
            $translation = $product->getTranslation('fr_FR');
            $translation->setDescription($productDetail['longDescription']);
            $translation->setMetaKeywords($productDetail['metaTitle']);
            $translation->setMetaDescription($productDetail['metaDescription']);
            $translation = $product->getTranslation('en_US');
            $translation->setDescription($productDetail['longDescription']);
            $translation->setMetaKeywords($productDetail['metaTitle']);
            $translation->setMetaDescription($productDetail['metaDescription']);
            $this->entityManager->persist($product);
            $this->entityManager->flush();
            return true;
        }
        return false;

    }

    private function checkProducts($productDetails) {
        $products = $this->productRepository->findAll();
        $productsToCheck = [];
        foreach ($productDetails as $pd) {
            $productsToCheck [] = $pd['productCode'];
        }
        foreach ($products as $p) {
            if (!in_array($p->getCode(), $productsToCheck)) {
                echo $p->getCode().";".$p->getTranslation('fr_FR')->getName()."\n";
            }
        }
    }


}
