<?php

namespace App\Command;

use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use App\Entity\Product\ProductTaxon;
use Sylius\Component\Core\Model\ProductInterface;

ini_set("default_socket_timeout", 1000);

class UpdateProductsCommand extends Command
{
    protected static $defaultName = 'update:products';

    private $productRepository;
    private $entityManager;
    private $taxonRepository;
    private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/ProductCatalog/';
    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        RepositoryInterface $taxonRepository,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->taxonRepository = $taxonRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Update products from API to Sylius')
            ->setHelp('This command update products to Sylius from an API.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        // Fetch products from the API
        $products = $this->fetchProductsFromApi();

        $this->deleteProductTaxons($products, $output);

        $this->updateProduct($products, $output);

        return Command::SUCCESS;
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
                'company' => 'fnac',
            ]),
        ]);

        if ($response->getStatusCode() === 200) {
            $content = $response->toArray();
            return $content['ProductCatalogResult'];
        }

        return [];
    }

    private function fetchProductsFromFile()
    {
        // Replace with the actual file path to your JSON data
        $jsonFilePath = '/home/dotit/Bureau/dotit/Sylius/Api/darty_api/ProductCatalog.txt';

        // Read JSON data from the file
        $jsonString = file_get_contents($jsonFilePath);

        if ($jsonString === false) {
            throw new \RuntimeException('Unable to read JSON data from the file.');
        }

        $jsonData = json_decode($jsonString, true);

        if ($jsonData === null) {
            throw new \RuntimeException('Invalid JSON data in the file.');
        }

        // Process the JSON data as needed
        return $jsonData['ProductCatalogResult'];
    }

    private function updateProduct($products, $output)
    {
        $updatedProductsNumber=0;
        $fetchedProducts = [];
        foreach ($products as $productData) {

            if (in_array($productData['No'], $fetchedProducts)) {
                continue;
            }
            $fetchedProducts [] =$productData['No'];

            $barcode = $productData['BarcodeNo'];
            $description = $productData['Description'];
            //$price = $productData['UnitPrice'];
            //$inventory = $productData['Inventory'];
            $no = $productData['No'];
            $fistLevel = $productData['FistLevelId'];
            $secondLevel = $productData['SecondLevelId'];
            $thirdLevel = $productData['ThirdLevelId'];
            $attributes = $productData['Attributes'];
            $fourthLevel = $productData['FourthLevelId'];
            //$output->writeln('<info>'.$no.' product have been added successfully.'.'</info>');
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                $product->setName($description);
                // Determine the taxon code based on the product level
                $taxonCode = '';
                if ($fourthLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel.$thirdLevel.$fourthLevel;
                } elseif ($thirdLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel.$thirdLevel;
                } elseif ($secondLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel;
                } elseif ($fistLevel !== '') {
                    $taxonCode = $fistLevel;
                }

                // Skip the product if no valid taxon code is found
                if (!$taxonCode) {
                    continue;
                }
                // Set the taxon for the product
                $productTaxon = $this->setTaxonToProduct($product, $taxonCode);

                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
        $output->writeln('<info>'.$updatedProductsNumber.'/'.count($products).' products have been updated successfully.'.'</info>');
    }

    private function setTaxonToProduct(ProductInterface $product, string $taxonCode)
    {
        $taxon = $this->taxonRepository->findOneBy(['code' => $taxonCode]);
        if ($taxon) {
            $productTaxon = new ProductTaxon();
            $productTaxon->setProduct($product);
            $productTaxon->setTaxon($taxon);
            $product->addProductTaxon($productTaxon);
            $taxonParent = $taxon->getParent();
            while ($taxonParent != null) {
                $productTaxon = new ProductTaxon();
                $productTaxon->setProduct($product);
                $productTaxon->setTaxon($taxonParent);
                $product->addProductTaxon($productTaxon);
                $taxonParent = $taxonParent->getParent();
            }
            // Set the main taxon
            $product->setMainTaxon($taxon);
            return $productTaxon;
        }
        return null;
    }

    private function deleteProductTaxons(mixed $products, OutputInterface $output)
    {
        foreach ($products as $productData) {
            $no = $productData['No'];
            $product = $this->productRepository->findOneBy(['code' => $no]);
            if ($product) {
                foreach ($product->getProductTaxons() as $productTaxon) {
                    $product->removeProductTaxon($productTaxon);
                }
                $this->entityManager->persist($product);
            }
        }
        $this->entityManager->flush();
    }
}
