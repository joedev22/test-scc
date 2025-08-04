<?php

namespace App\Command;

use App\Entity\Channel\ChannelPricing;
use App\Entity\Product\ProductVariantTranslation;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductsInventory extends Command
{
    protected static $defaultName = 'tbc:set:products-inventory';

    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        RepositoryInterface $channelRepository,
        ProductVariantFactoryInterface $productVariantFactory,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->channelRepository = $channelRepository;
        $this->productVariantFactory = $productVariantFactory;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import inventory products from a CSV file')
            ->setHelp('This command import inventory products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsInventory = $this->readInventoryFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->setProductsInventory($productsInventory, $output);

        return Command::SUCCESS;
    }

    private function readInventoryFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $productsInventory = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productsInventory[$productCode] = $data[9];

                $productCount++;
                $output->writeln('<info> Readed from CSV : '.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return $productsInventory;
    }

    private function setProductsInventory($productsInventory, $output)
    {
        $productCount = 0;
        $defaultChannel = $this->channelRepository->findOneBy(['code' => 'FASHION_WEB']);

        foreach ($productsInventory as $productCode => $productInventory) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                $productVariant = $product->getVariants()->first();
                if (!$productVariant) {
                    $productVariant = $this->productVariantFactory->createNew();
                    $productVariant->setCode($productCode);
                    $productVariant->setName('default');
                    $frenchTranslation = new ProductVariantTranslation();
                    $frenchTranslation->setLocale('fr_FR');
                    $frenchTranslation->setName('default');
                    $productVariant->addTranslation($frenchTranslation);
                    $productVariant->setProduct($product);
                    $channelPricing = new ChannelPricing();
                    $channelPricing->setChannelCode($defaultChannel->getCode());
                    $productVariant->addChannelPricing($channelPricing);
                    $product->addVariant($productVariant);
                }

                $productVariant->setOnHand($productInventory);
                $productVariant->setTracked(true);

                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Inventory was added to '.$productCode.' product.</info>');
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
        $output->writeln('<info>Inventory are added from products.</info>');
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
