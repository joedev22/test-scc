<?php

namespace App\Command;

use App\Entity\Product\ProductImage;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductImagesUrl extends Command
{
    protected static $defaultName = 'tbc:set:product-images-url';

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
            ->setDescription('import images of products from links in a CSV file')
            ->setHelp('This command import images of products from links in a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsCodes = $this->readCodesFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->removeProductsImages($productsCodes, $output);
        $products = $this->readFromCsvProducts($csvFileProducts, $output, $totalProducts);

        return Command::SUCCESS;
    }

    private function readCodesFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $productsCodes = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productsCodes[$productCode] = $productCode;

                $productCount++;
                $output->writeln('<info> Readed from CSV : '.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return $productsCodes;
    }

    private function removeProductsImages($productsCodes, $output)
    {
        $productCount = 0;
        foreach ($productsCodes as $productCode) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                foreach ($product->getImages() as $productImage) {
                    $product->removeImage($productImage);
                }
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Images was removed from '.$productCode.' product.</info>');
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
        $output->writeln('<info>Images are removed from products.</info>');
    }

    private function readFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $imageLinks = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            $i=0;
            while (($data = fgetcsv($handle, 0, ',')) !== false) {
                $productCode = $data[0];
                $imageLinks =  $data[16];

                $productImageLinks = explode(';', $imageLinks);
                $output->writeln('<info>'.count($productImageLinks).' images of product code : '.$productCode.'.</info>');

                $this->setImagesToProducts($productCode, $productImageLinks, $output);
                $productCount++;
                $output->writeln('<info>'.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return true;
    }

    private function setImagesToProducts($productCode, $imageLinks, $output)
    {
        $product = $this->productRepository->findOneBy(['code' => $productCode]);
        $imageData = true;
        foreach ($imageLinks as $key => $imageLink) {

            try {
                $productImage = new ProductImage();
                $productImage->setPath($imageLink);
                $productImage->setType('link');
                $product->addImage($productImage);
            } catch (Exception $e){
                $output->writeln('<error> Error: '.$e->getMessage().' ('.$e->getCode().').</error>');
                $imageData = false;
            }
            if ($imageData !== false) {
                $output->writeln('<info> Added: '.$productCode.' image number('.$key.').</info>');
            } else {
                $output->writeln('<error> Error: '.$productCode.' image number('.$key.').</error>');
            }
        }
        $this->entityManager->persist($product);
        $this->entityManager->flush();
        $this->entityManager->clear();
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

}
