<?php

namespace App\Command;

use Exception;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCDownloadProductImages extends Command
{
    protected static $defaultName = 'tbc:download:product-images';

    public function __construct(
        SluggerInterface $slugger,
    ) {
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
        $products = $this->readFromCsvProducts($csvFileProducts, $output, $totalProducts);

        return Command::SUCCESS;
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
                if($productCount < 200){
                    $productCount++;continue;
                }
                $productCode = $data[0];
                $imageLinks =  $data[15];

                $productImageLinks = explode(';', $imageLinks);
                $output->writeln('<info>'.count($productImageLinks).' images of product code : '.$productCode.'.</info>');

                $this->downloadImagesInFolderOfProducts($productCode, $productImageLinks, $output);
                $productCount++;
                $output->writeln('<info>'.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return true;
    }

    private function downloadImagesInFolderOfProducts($productCode, $imageLinks, $output)
    {
        // Create a folder for each product based on its code
        $folderPath = '/srv/sylius/TBCProductImages/' . $productCode;
        if (!file_exists($folderPath)) {
            mkdir($folderPath, 0777, true);
        }

        foreach ($imageLinks as $key => $imageLink) {
            // Extract the image file name from the URL
            $fileName = basename($imageLink);

            // Set the path where the image will be saved
            $imagePath = $folderPath . '/' . $fileName;

            // Download the image using file_get_contents and save it to the folder
            try {
            $imageData = file_get_contents($imageLink);
            } catch (Exception $e){
                $output->writeln('<error> Error: '.$e->getMessage().' ('.$e->getCode().').</error>');
                $imageData = false;
            }
            if ($imageData !== false) {
                file_put_contents($imagePath, $imageData);
            } else {
                $output->writeln('<error> Error: '.$productCode.' image number('.$key.').</error>');
            }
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

}
