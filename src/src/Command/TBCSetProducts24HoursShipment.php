<?php

namespace App\Command;

use App\Entity\Product\ProductTaxon;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Sylius\Bundle\CoreBundle\Doctrine\ORM\ProductTaxonRepository;
use Sylius\Bundle\TaxonomyBundle\Doctrine\ORM\TaxonRepository;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

#[AsCommand(name: 'tbc:set:products-24hours-shipment-taxon')]
class TBCSetProducts24HoursShipment extends Command
{
    //protected static $defaultName = 'tbc:set:products-twentyFourHoursShipment-taxon';

    public function __construct(
        FactoryInterface $taxonFactory,
        ProductRepository $productRepository,
        TaxonRepository $taxonRepository,
        ProductTaxonRepository $productTaxonRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
    ) {
        $this->taxonFactory = $taxonFactory;
        $this->productRepository = $productRepository;
        $this->taxonRepository = $taxonRepository;
        $this->productTaxonRepository = $productTaxonRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('set twenty four hours shipment taxon products from a CSV file')
            ->setHelp('This command import twenty four hours shipment taxon products from a CSV file.')
            ->addArgument('csvFileProducts', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileProducts = $input->getArgument('csvFileProducts');
        $totalProducts = $this->getTotalProducts($csvFileProducts);
        $this->makeTwentyFourHoursShipmentTaxonEmptyOfProducts($output);
        $productsCodes = $this->readCodesFromCsvProducts($csvFileProducts, $output, $totalProducts);
        $this->setProductsTwentyFourHoursShipmentTaxon($productsCodes, $output);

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

    private function setProductsTwentyFourHoursShipmentTaxon($productsCodes, $output)
    {
        $productCount = 0;

        foreach ($productsCodes as $productCode) {

            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            $twentyFourHoursShipmentTaxon = $this->taxonRepository->findOneBy(['code' => 'twentyFourHoursShipment']);

            if(!$twentyFourHoursShipmentTaxon){
                $twentyFourHoursShipmentTaxon = $this->createTaxon('twentyFourHoursShipment', null);
            }

            if($product) {
                $productHasAlreadyTwentyFourHoursShipment = $product->hasTaxon($twentyFourHoursShipmentTaxon);
            }

            if ( $product && $twentyFourHoursShipmentTaxon && !$productHasAlreadyTwentyFourHoursShipment) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($twentyFourHoursShipmentTaxon);
                $product->addProductTaxon($productTaxon);

                $this->entityManager->persist($product);
                $productCount++;
                $output->writeln('<info>Twenty four hours shipment taxon was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$productCount.' products.</info>');
            } elseif( $productHasAlreadyTwentyFourHoursShipment ) {
                $output->writeln('<error>'.$productCode.' product has already twenty four hours shipment taxon.</error>');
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
        $output->writeln('<info>Twenty four hours shipment taxon are added to products.</info>');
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

    private function makeTwentyFourHoursShipmentTaxonEmptyOfProducts(OutputInterface $output)
    {
        $twentyFourHoursShipmentTaxon = $this->taxonRepository->findOneBy(['code' => '24-hours-shipment']);

        if($twentyFourHoursShipmentTaxon){
            $twentyFourHoursShipmentProductTaxon = $this->productTaxonRepository->findBy(['taxon' => $twentyFourHoursShipmentTaxon]);
            foreach ($twentyFourHoursShipmentProductTaxon as $productTaxon){
                $this->entityManager->remove($productTaxon);
                $productCode = $productTaxon->getProduct()->getCode();
                $output->writeln('<info>Twenty four hours shipment taxon was removed from '.$productCode.' product.</info>');
            }
            $this->entityManager->flush();
            $this->entityManager->clear();
            $output->writeln('<info>Twenty four hours shipment taxon is empty of products.</info>');
        }else{
            $output->writeln('<error>Twenty four hours shipment taxon doesn\'t exist yet.</error>');
        }

    }

}
