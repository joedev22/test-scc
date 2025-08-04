<?php

namespace App\Command;

use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCImportVirginProducts extends Command
{
    protected static $defaultName = 'tbc:import:virgin-products';

    public function __construct(
        ProductRepository $productRepository,
        ProductFactoryInterface $productFactory,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        RepositoryInterface $channelRepository,
    ) {
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->channelRepository = $channelRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import virgin products from a CSV file')
            ->setHelp('This command import virgin products from a CSV file.')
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
        $defaultChannel = $this->channelRepository->findOneBy(['code' => 'FASHION_WEB']);

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);
		

		$products = $this->productRepository->findAll();
            foreach ($products as $product) {

                 $product->setEnabled(false);
             }
            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productTitle = $data[3];
                $productDescription = $data[8];

                $product = $this->productRepository->findOneBy(['code' => $productCode]);

                if (!$product) {
                    $product = $this->productFactory->createNew();
                    $product->setCode($productCode);
                }

                $product->setName($productTitle);
                $product->setDescription($productDescription);
                $slug = $this->slugger->slug($product)->lower();
                $slug = $slug.'-'.$productCode;
                $product->setSlug($slug);
                $product->addChannel($defaultChannel);
                $product->setCurrentLocale('fr_FR');
                $product->setFallbackLocale('fr_FR');
                $translation = $product->getTranslation('fr_FR');
                $translation->setName($productTitle);
                $translation->setDescription($productDescription);
                $translation->setSlug($slug);

                $this->entityManager->persist($product);

                $productCount++;
                $output->writeln('<info>'.$productCount.' / '.$totalProducts.' products.</info>');
            }
            $this->entityManager->flush();
            fclose($handle);
        }

        return true;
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
