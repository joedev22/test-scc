<?php

namespace App\Command;

use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductsNewArrival extends Command
{
    protected static $defaultName = 'tbc:update:products-newarrival';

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
            ->setDescription('import new arrival products from a CSV file')
            ->setHelp('This command import new arrival products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsCodes = $this->readCodesFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->disableProductsNewArrival($output);
        $this->enableProductsNewArrival($productsCodes, $output);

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
        $last1000ProductsCodes = array_slice($productsCodes, -1000);

        return $last1000ProductsCodes;
    }

    private function disableProductsNewArrival($output)
    {
        $productCount = 0;
        $products = $this->productRepository->findBy(['enabled' => 'true']);
        foreach ($products as $product) {
            if ($product) {
                $product->setNewArrival(false);
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>New arrival has been disabled in product code.</info>');
                $output->writeln('<info> New arrival has been disabled in : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info> product does not exist.</info>');
            }
            /*if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }*/
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>New arrival has been disabled in all products.</info>');
    }

    private function enableProductsNewArrival($productsCodes, $output)
    {
        $productCount = 0;
        foreach ($productsCodes as $key => $productCode) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                $product->setNewArrival(true);
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>New arrival has been enabled in '.$key.' product.</info>');
                $output->writeln('<info> New arrival has been enabled in : '.$productCount.' products.</info>');
            } else {
                $output->writeln('<info>'.$key.' product does not exist.</info>');
            }
            if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>New arrival has been enabled in '.$productCount.' products.</info>');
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
