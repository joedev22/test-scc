<?php

namespace App\Command;

use App\Entity\Product\Product;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use SyliusLabs\Polyfill\Symfony\FrameworkBundle\Command\ContainerAwareCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use App\Entity\Product\ProductTaxon;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;
use App\Entity\Channel\ChannelPricing;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Console\Input\InputArgument;
use App\Entity\Product\ProductImage;

class ImportProductsCommandOld extends ContainerAwareCommand
{
    protected static $defaultName = 'import:productss';

    private $productRepository;
    private $productFactory;
    private $entityManager;
    private $taxonRepository;
    private $taxonTranslationRepository;
    private $productVariantFactory;
    private $channelRepository;
    private $apiUrl='http://41.227.23.195:8047/ServiceManageTech.svc/ProductCatalog/';
    private $pathToImages = 'imports/product_images/'; // Replace with the actual path to the directory containing the images
    private $csvPath = 'imports/products.csv';

    public function __construct(
        ProductRepository $productRepository,
        ProductFactoryInterface $productFactory,
        EntityManagerInterface $entityManager,
        RepositoryInterface $taxonRepository,
        RepositoryInterface $taxonTranslationRepository,
        SluggerInterface $slugger,
        ProductVariantFactoryInterface $productVariantFactory,
        RepositoryInterface $channelRepository,

    ) {
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->entityManager = $entityManager;
        $this->taxonRepository = $taxonRepository;
        $this->taxonTranslationRepository = $taxonTranslationRepository;
        $this->slugger = $slugger;
        $this->productVariantFactory = $productVariantFactory;
        $this->channelRepository = $channelRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Add products from API to Sylius')
            ->setHelp('This command adds products to Sylius from an API.')
            ->addArgument('path', InputArgument::OPTIONAL, 'The path to the directory containing the images.')
            ->addOption('api', 'a', InputOption::VALUE_NONE, 'Add products from API')
            ->addOption('csv', 'c', InputOption::VALUE_NONE, 'Add products from csv file')
            ->addOption('delete', 'd', InputOption::VALUE_NONE, 'Delete all products');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $pathArgument = $input->getArgument('path');
        if ($pathArgument !== null) {
            $this->pathToImages = $pathArgument;
        }

        if ($input->getOption('delete')) {
            $this->deleteAllProducts($output);
        }

        // Fetch products from the API
        if ($input->getOption('api')) {
            $products = $this->fetchProductsFromApi($output);
        }

        if ($input->getOption('csv')) {
            $products = $this->getProductsFromCsv($output, $this->csvPath);
        }

        $this->createOrUpdateProduct($products, $output);

        return Command::SUCCESS;
    }

    private function getProductsFromCsv($output, $csvFile) {

        $products = [];
        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {
                // Extract the category information from the corresponding columns
                $parentCategoryCode = $data[0];
                $products [] = [
                    'BarcodeNo' => $data[0],
                    'Description' => $data[1],
                    'UnitPrice' => $data[8],
                    'Inventory' => $data[7],
                    'No' => $data[0],
                    'FistLevel' => $data[3],
                    'SecondLevel' => $data[4],
                    'ThirdLevel' => $data[5],
                    'FourthLevel' => ''
                ];
            }
            fclose($handle);
        }
        return $products;
    }

    private function fetchProductsFromApi()
    {
        $httpClient = HttpClient::create();
        $response = $httpClient->request('POST', $this->apiUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'itemNo' => '',
            ]),
        ]);

        if ($response->getStatusCode() === 200) {
            $content = $response->toArray();
            return $content['ProductCatalogResult'];
        }

        return [];
    }

    private function createOrUpdateProduct($products, $output)
    {
        $addedProductsNumber=0;
        $taxons=$this->getAllTaxonsWithTranslations();
        $defaultChannel = $this->channelRepository->findOneBy(['code' => 'FASHION_WEB']);
        // Create an instance of the Filesystem component
        $filesystem = new Filesystem();
        //$taxons[$index]['translations'][0]->getName();
        foreach ($products as $productData) {
            $barcode = $productData['BarcodeNo'];
            $description = $productData['Description'];
            $price = $productData['UnitPrice'];
            $inventory = $productData['Inventory'];
            $no = $productData['No'];
            $fistLevel = $productData['FistLevel'];
            $secondLevel = $productData['SecondLevel'];
            $thirdLevel = $productData['ThirdLevel'];
            $fourthLevel = $productData['FourthLevel'];
            $productExist = $this->productRepository->findOneBy(['code' => $barcode]);
            if (!$productExist) {
                if (!$no) {
                    continue;
                }

                $product = $this->productFactory->createNew();
                $product->setCode($no);

                // Determine the taxon code based on the product level
                $taxonCode = '';
                if ($fourthLevel !== '') {
                    $taxonCode = $this->getTaxonCodeForProduct($fourthLevel, $taxons);
                } elseif ($thirdLevel !== '') {
                    $taxonCode = $this->getTaxonCodeForProduct($thirdLevel, $taxons);
                } elseif ($secondLevel !== '') {
                    $taxonCode = $this->getTaxonCodeForProduct($secondLevel, $taxons);
                } elseif ($fistLevel !== '') {
                    $taxonCode = $this->getTaxonCodeForProduct($fistLevel, $taxons);
                }

                // Skip the product if no valid taxon code is found
                if (!$taxonCode) {
                    continue;
                }

                // Set the taxon for the product
                $productTaxon = $this->setTaxonToProduct($product, $taxonCode);
                $product->addProductTaxon($productTaxon);
            } else {
                // Product already exists, update it if necessary
                $product = $productExist;
            }
            $product->setName($description);
            $product->setDescription($description);
            // Check if the image file exists
            $imagePath = $this->pathToImages . $no . '_0.jpg';

            if ($filesystem->exists($imagePath)) {
                $product->addImage($this->getImage($imagePath));
            }
            $productVariant = $this->productVariantFactory->createNew();
            $productVariant->setCode($no);
            $productVariant->setProduct($product);
            $productVariant->setOnHand($inventory);
            $productVariant->setTracked(true);
            $channelPricing = new ChannelPricing();
            $channelPricing->setChannelCode($defaultChannel->getCode());
            $channelPricing->setPrice($price*100);
            $productVariant->addChannelPricing($channelPricing);
            $product->addVariant($productVariant);
            $product->addChannel($defaultChannel);
            $slug = $this->slugger->slug($product)->lower();
            // Concatenate a random 4-digit number to the slug
            $randomNumber = mt_rand(0000, 9999);
            $slug .= '-' . $randomNumber;
            $product->setSlug($slug);
            $product->setCurrentLocale('fr_FR');
            $product->setFallbackLocale('fr_FR');
            $translation = $product->getTranslation('fr_FR');
            $translation->setName($description);
            $translation->setDescription($description);
            $translation->setSlug($slug);
            $this->entityManager->persist($product);
            $addedProductsNumber++;
        }
        $this->entityManager->flush();
        $output->writeln('<info>'.$addedProductsNumber.'/'.count($products).' products have been added successfully.'.'</info>');
    }

    public function getAllTaxonsWithTranslations()
    {
        $taxons = $this->taxonRepository->findAll();
        $taxonsWithTranslations = [];

        foreach ($taxons as $taxon) {
            $translations = $this->taxonTranslationRepository->findBy(['translatable' => $taxon]);
            $taxonsWithTranslations[] = [
                'taxon' => $taxon,
                'translations' => $translations,
            ];
        }

        return $taxonsWithTranslations;
    }

    private function getTaxonCodeForProduct($taxonName, $taxons)
    {
        $reversedTaxons = array_reverse($taxons);

        foreach ($reversedTaxons as $taxonData) {
            $translations = $taxonData['translations'];
            if (!empty($translations)) {
                $name = $translations[0]->getName();
                if ($taxonName === $name) {
                    return $taxonData['taxon']->getCode();
                }
            }
        }

        return null;
    }

    private function setTaxonToProduct(ProductInterface $product, string $taxonCode)
    {
        $taxon = $this->taxonRepository->findOneBy(['code' => $taxonCode]);
        if ($taxon) {
            $productTaxon = new ProductTaxon();
            $productTaxon->setProduct($product);
            $productTaxon->setTaxon($taxon);
            $product->addProductTaxon($productTaxon);
            $taxonParent=$taxon->getParent();
            while($taxonParent!=null) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($taxonParent);
                $product->addProductTaxon($productTaxon);
                $taxonParent=$taxonParent->getParent();
            }
            // Set the main taxon
            $product->setMainTaxon($taxon);
            return $productTaxon;
        }
        return null;
    }

    protected function deleteAllProducts(OutputInterface $output)
    {
        // Fetch all product IDs
        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $productIds = $productRepository->createQueryBuilder('p')
            ->select('p.id')
            ->getQuery()
            ->getScalarResult();

        // Remove products in batches
        $batchSize = 100;
        $totalDeleted = 0;

        while (!empty($productIds)) {
            $batchIds = array_column(array_splice($productIds, 0, $batchSize), 'id');

            $this->entityManager->createQueryBuilder()
                ->delete(ProductInterface::class, 'p')
                ->where('p.id IN (:ids)')
                ->setParameter('ids', $batchIds)
                ->getQuery()
                ->execute();

            $totalDeleted += count($batchIds);

            // Flush and clear the entity manager periodically to release memory
            if ($totalDeleted % $batchSize === 0) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }

        // Flush any remaining changes
        $this->entityManager->flush();
        $this->entityManager->clear();

        // Output a success message
        $output->writeln(sprintf('All %d products have been deleted.', $totalDeleted));

        return Command::SUCCESS;
    }

    private function getImage($imageUrl)
    {
        $fileName = substr($imageUrl, strrpos($imageUrl, '/') + 1);

        $img = sys_get_temp_dir() . '/' . $fileName;
        file_put_contents($img, file_get_contents($imageUrl));
        $imageEntity = $this->getContainer()->get('sylius.factory.product_image')->createNew();
        $imageEntity->setFile(new UploadedFile($img, $fileName));
        $this->getContainer()->get('sylius.image_uploader')->upload($imageEntity);

        return $imageEntity;
    }
}
