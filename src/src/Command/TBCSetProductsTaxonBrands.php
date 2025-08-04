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

class TBCSetProductsTaxonBrands extends Command
{
    protected static $defaultName = 'tbc:set:products-brand-taxons';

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
            ->setDescription('set brand taxons products from a CSV file')
            ->setHelp('This command import brand taxons products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $productsBrand = $this->readBrandsFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->setProductsBrandsTaxon($productsBrand, $output);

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

    private function setProductsBrandsTaxon($productsBrand, $output)
    {
        $productCount = 0;

        foreach ($productsBrand as $productCode => $productBrand) {

            $brandTaxon = $this->taxonRepository->findOneBy(['code' => $this->convertToCode($productBrand)]);
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            $brandsTaxon = $this->taxonRepository->findOneBy(['code' => 'brands']);

            if(!$brandsTaxon){
                $brandsTaxon = $this->createTaxon('Brands', null);
            }

            if(!$brandTaxon){
                $brandTaxon = $this->createTaxon($productBrand, $brandsTaxon);
            }
            $productHasAlreadyABrand = $product->hasTaxon($brandsTaxon);

            if ( $product && $brandTaxon && !$productHasAlreadyABrand) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($brandTaxon);
                $product->addProductTaxon($productTaxon);
                $taxonParent = $brandTaxon->getParent();
                while ($taxonParent !== null) {
                    $productTaxon = new ProductTaxon();
                    $productTaxon->setProduct($product);
                    $productTaxon->setTaxon($taxonParent);
                    $product->addProductTaxon($productTaxon);
                    $taxonParent = $taxonParent->getParent();
                }
                //$product->setMainTaxon($brandTaxon);

                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Brand taxons was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$productCount.' products.</info>');
            } elseif( $productHasAlreadyABrand ) {
                $output->writeln('<error>'.$productCode.' product has already a brand.</error>');
            } else {
                $output->writeln('<error>'.$productCode.' product does not exist.</error>');
            }
            if( 0 === $productCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Brands taxons are added to products.</info>');
    }

    private function createTaxon($childTaxonName, $parentTaxon)
    {
        $childTaxon = $this->taxonFactory->createNew();
        $childTaxon->setCode($this->convertToCode($childTaxonName));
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

    function convertToCode($input) {
        $output = strtolower($input);
        $output = trim($output);

        $output = str_replace('-', ' ', $output);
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
