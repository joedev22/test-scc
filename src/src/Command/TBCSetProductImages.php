<?php

namespace App\Command;

use App\Entity\Product\ProductImage;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use Sylius\Component\Core\Uploader\ImageUploaderInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductImages extends Command
{
    protected static $defaultName = 'tbc:set:products-images';

    private $pathToImages = '/srv/sylius/TBCProductImages/';

    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        ImageUploaderInterface $imageUploader,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->imageUploader = $imageUploader;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import images products from a CSV file')
            ->setHelp('This command import images products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsCodes = $this->readCodesFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->removeProductsImages($productsCodes, $output);
        $this->setProductsImages($productsCodes, $output);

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

    private function setProductsImages($productsCodes, $output)
    {
        $productCount = 0;
        foreach ($productsCodes as $productCode) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {

                if(!$product->hasImages()) {
                    $images = array_merge(glob($this->pathToImages . $product->getCode() . '/' . '*.jpg'), glob($this->pathToImages . $product->getCode() . '/' . '*.png'), glob($this->pathToImages . $product->getCode() . '/' . '*.jpeg'), glob($this->pathToImages . $product->getCode() . '/' . '*.webp'), glob($this->pathToImages . $product->getCode() . '/' . '*.jfif'));
                    if (count($images) > 0) {
                        foreach ($images as $imagePath) {
                            // Create an UploadedFile object for the image
                            $uploadedImage = new UploadedFile($imagePath, basename($imagePath));
                            // Create a new instance of the ProductImage class
                            $productImage = new ProductImage();
                            $productImage->setFile($uploadedImage);

                            $this->imageUploader->upload($productImage);
                            // Add the image to the product's collection of images
                            $product->addImage($productImage);
                        }

                    }
                }

                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Images was added to '.$productCode.' product.</info>');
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
        $output->writeln('<info>Images are added from products.</info>');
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
