<?php

namespace App\Command;

use App\Entity\Product\ProductTaxon;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Sylius\Bundle\TaxonomyBundle\Doctrine\ORM\TaxonRepository;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetProductsTaxon extends Command
{
    protected static $defaultName = 'tbc:set:products-taxon';

    public function __construct(
        FactoryInterface $taxonFactory,
        ProductRepository $productRepository,
        TaxonRepository $taxonRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
    ) {
        $this->taxonFactory = $taxonFactory;
        $this->productRepository = $productRepository;
        $this->taxonRepository = $taxonRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import taxon products from a CSV file')
            ->setHelp('This command import taxon products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsTaxon = $this->readTaxonsFromCsvProducts($csvFileProducts, $output, $totalProducts);
       // $this->removeProductsTaxon($productsTaxon, $output);
        $this->setProductsTaxon($productsTaxon, $output);

        return Command::SUCCESS;
    }

    private function readTaxonsFromCsvProducts($csvFileProducts, $output, $totalProducts)
    {
        $productCount = 0;
        $productsTaxon = [];

        if (($handle = fopen($csvFileProducts, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $productsTaxon[$productCode]['firstTaxon'] = $data[4];
                $productsTaxon[$productCode]['secondTaxon'] = $data[5];

                $productCount++;
                $output->writeln('<info> Readed from CSV : '.$productCount.' / '.$totalProducts.' products.</info>');
            }

            fclose($handle);
        }

        return $productsTaxon;
    }

    private function removeProductsTaxon($productsTaxon, $output)
    {
        $productCount = 0;
        foreach ($productsTaxon as $productCode => $productTaxon) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            if ($product) {
                foreach ($product->getProductTaxons() as $currentProductTaxon) {
                    $product->removeProductTaxon($currentProductTaxon);
                }
                $product->setMainTaxon(null);
                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Taxons was removed from '.$productCode.' product.</info>');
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
        $output->writeln('<info>Taxons are removed from products.</info>');
    }

    private function setProductsTaxon($productsTaxon, $output)
    {
        $productCount = 0;
        foreach ($productsTaxon as $productCode => $productTaxon) {

            $firstTaxon = $this->taxonRepository->findOneBy(['code' => $productTaxon['firstTaxon']]);
            $secondTaxon = $this->taxonRepository->findOneBy(['code' => $productTaxon['secondTaxon']]);
            $product = $this->productRepository->findOneBy(['code' => $productCode]);

            if(!$firstTaxon){
                $firstTaxon = $this->createTaxon($productTaxon['firstTaxon'], null);
            }
            if(!$secondTaxon){
                $secondTaxon = $this->createTaxon($productTaxon['secondTaxon'], $firstTaxon);
            }
            if ( $product && $secondTaxon ) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($secondTaxon);
                $product->addProductTaxon($productTaxon);
                $taxonParent = $secondTaxon->getParent();
                while ($taxonParent != null) {
                    $productTaxon = new ProductTaxon();
                    $productTaxon->setProduct($product);
                    $productTaxon->setTaxon($taxonParent);
                    $product->addProductTaxon($productTaxon);
                    $taxonParent = $taxonParent->getParent();
                }
                $product->setMainTaxon($secondTaxon);

                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Taxons was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$productCount.' products.</info>');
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
        $output->writeln('<info>Taxons are added to products.</info>');
    }

    private function createTaxon($childTaxonName, $parentTaxon)
    {
        $childTaxon = $this->taxonFactory->createNew();
        $childTaxon->setCode(strtolower($childTaxonName));
        $childTaxon->setName($childTaxonName);

        $slug = $this->slugger->slug($childTaxonName)->lower();
        if( null !== $parentTaxon ){
            $slug = $parentTaxon->getSlug() . '/' . $slug;
            $childTaxon->setParent($parentTaxon);
        }
        $childTaxon->setSlug($slug);

        $childTaxon->setCurrentLocale('fr_FR');
        $childTaxon->setFallbackLocale('fr_FR');
        $translation = $childTaxon->getTranslation('fr_FR');
        $translation->setName($childTaxonName);
        $translation->setSlug($slug);

        $this->entityManager->persist($childTaxon);
        $this->entityManager->flush();

        return $childTaxon;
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
