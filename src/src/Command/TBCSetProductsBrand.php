<?php

namespace App\Command;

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

class TBCSetProductsBrand extends Command
{
    protected static $defaultName = 'tbc:set:products-brand';

    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import brand products from a CSV file')
            ->setHelp('This command import brand products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsBrand = $this->readBrandsFromCsvProducts($csvFileProducts, $output, $totalProducts);
       // $this->removeProductsBrand($productsBrand, $output);
        $this->setProductsBrand($productsBrand, $output);

        return Command::SUCCESS;
    }

    private function readBrandsFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $productsBrand = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productsBrand[$productCode] = $data[1];

                $productCount++;
                $output->writeln('<info> Readed from CSV : '.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return $productsBrand;
    }

    private function removeProductsBrand($productsBrand, $output)
    {
        $productCount = 0;
        foreach ($productsBrand as $productCode => $productBrand) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                $product->setBrand(null);
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Brand was removed from '.$productCode.' product.</info>');
                $output->writeln('<info> Removed : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info>'.$productCode.' product does not exist.</info>');
            }
/*
            if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
*/
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Brands are removed from products.</info>');
    }

    private function setProductsBrand($productsBrand, $output)
    {
        $productCount = 0;
        $brandRepository = $this->entityManager->getRepository(Brand::class);
        foreach ($productsBrand as $productCode => $productBrand) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            $brandCode = $this->convertToCode($productBrand);
            if ($product) {
                $brand = $brandRepository->findOneBy(['code' => $brandCode]);
                if(!$brand) {
                    $brand = new Brand();
                    $brand->setName($productBrand);
                    $brand->setCode($brandCode);
 	            $brand->setPosition(0);
                    $this->entityManager->persist($brand);
                    $this->entityManager->flush();
                }

                $product->setBrand($brand);
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Brand was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info>'.$productCode.' product does not exist.</info>');
            }

            if( 0 === $productCount % 10000){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Brands are added from products.</info>');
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
