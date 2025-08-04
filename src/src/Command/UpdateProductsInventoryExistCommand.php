<?php


namespace App\Command;

use App\Entity\Channel\Channel;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Inventory\Checker\AvailabilityCheckerInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;

ini_set("default_socket_timeout", 1000);

class UpdateProductsInventoryExistCommand extends Command
{
    protected static $defaultName = 'update:product-inventory-exist';

    private $entityManager;
    private $channelRepository;
    private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/Productstock/';
    private $availabilityChecker;

    public function __construct(
        EntityManagerInterface $entityManager,
        RepositoryInterface $channelRepository,
        AvailabilityCheckerInterface $availabilityChecker,
    )
    {
        $this->entityManager = $entityManager;
        $this->channelRepository = $channelRepository;
        $this->availabilityChecker = $availabilityChecker;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Update the inventory of existing variants of products.')
            ->setHelp('This command updates the inventory of existing variants of products in Sylius.')
            ->addArgument('input-type', InputArgument::OPTIONAL, 'Input type : api or file');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $numberOfUpdatedProducts = 0;
        $batchSize = 100; // Set the desired batch size for bulk updates

        // Get the default channel
        $defaultChannel = $this->channelRepository->findOneByCode('FASHION_WEB');

        // Fetch only the necessary product data
        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $productQueryBuilder = $productRepository->createQueryBuilder('p')
            ->leftJoin('p.variants', 'v')
            ->andWhere('p.arriving = 0')
            ->addSelect('v')
            ->setMaxResults($batchSize);

        // Set the inventory quantity for products
        $output->writeln('Fetching products from Navision....');
        $fetchFrom = $input->getArgument('input-type') ? 'fetchProductsInventoryFrom'.ucfirst($input->getArgument('input-type')):'fetchProductsInventoryFromApi';
        $inventory = $this->{$fetchFrom}();

        if (count($inventory) < 2) {
            dump(count($inventory));die;
        }

        $output->writeln('Fetched products...');
        $iteration = 0;
        $totalUpdated = 0;
        $checkedProducts = [];

        while (true) {
            $iteration++;
            $offset = ($iteration - 1) * $batchSize;

            // Fetch a batch of products
            $products = $productQueryBuilder
                ->setFirstResult($offset)
                ->getQuery()
                ->getResult();

            if (empty($products)) {
                break;
            }

            foreach ($products as $product) {

                if (in_array($product->getCode(), ['F50302713'])) {
                    continue;
                }
                //Disable all products to check them later
                $product->setEnabled(false);

                if (in_array($product->getCode(), $checkedProducts)) {
                    continue;
                }
                // Retrieve the existing variant of the product
                $productVariant = $product->getVariants()->first();
                if (!$productVariant) {
                    continue;
                }
                $productVariant->setProduct($product);
                // Find the corresponding inventory value based on the product code (BarcodeNo)
                $productCode = $product->getCode();
                $matchingInventory = array_filter($inventory, function ($item) use ($productCode) {
                    return $item['No'] === $productCode;
                });
                // Reset the array keys
                $matchingInventory = array_values($matchingInventory);
                // Update the on-hand quantity if a matching inventory is found
                if (!empty($matchingInventory)) {
                    $product=$this->updateVariantsOfProduct($product, $matchingInventory, $defaultChannel);
                }
                $numberOfUpdatedProducts++;
                $output->writeln($numberOfUpdatedProducts);
                // Flush the changes periodically in batches
                if ($numberOfUpdatedProducts % $batchSize === 0) {
                    $this->entityManager->flush();
                    //$this->entityManager->clear();
                    $totalUpdated += $numberOfUpdatedProducts;
                    //$output->writeln("<info>{$totalUpdated} products inventory has been updated so far...</info>");
                    $numberOfUpdatedProducts = 0;
                }
                $checkedProducts [] = $product->getCode();
            }

            // Persist the changes for the batch
            $this->entityManager->flush();
            $this->entityManager->clear();
        }

        $totalUpdated += $numberOfUpdatedProducts;

        $output->writeln("<info>{$totalUpdated} products inventory has been updated successfully.</info>");

        return Command::SUCCESS;
    }

    private function fetchProductsInventoryFromApi()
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
            $results = $content['ProductStockResult'];

            // Extract "BarcodeNo" and "Inventory" from each result
            $filteredResults = [];
            foreach ($results as $result) {
                $filteredResults[] = [
                    'No' => $result['No'],
                    'InventoryDeposit'=> $result['InventoryDeposit'],
                    'InventorySfax'=> $result['InventorySfax'],
                    'InventorySousse'=> $result['InventorySousse'],
                    'InventoryTunis'=> $result['InventoryTunis'],
                ];
            }

            return $filteredResults;
        }

        return [];
    }

    private function fetchProductsInventoryFromFile()
    {
        // Replace with the actual file path to your JSON data
        $jsonFilePath = '/srv/sylius/imports/api_stock.json';

        // Read JSON data from the file
        $jsonString = file_get_contents($jsonFilePath);

        if ($jsonString === false) {
            throw new \RuntimeException('Unable to read JSON data from the file.');
        }

        $jsonData = json_decode($jsonString, true);

        if ($jsonData === null) {
            throw new \RuntimeException('Invalid JSON data in the file.');
        }

        // Extract "ProductStockResult" from the JSON data
        $results = $jsonData['ProductStockResult'];

        // Extract specific fields and format the data as needed
        $filteredResults = [];
        foreach ($results as $result) {
            $filteredResults[] = [
                'No' => $result['No'],
                'InventoryDeposit' => $result['InventoryDeposit'],
                'InventorySfax' => $result['InventorySfax'],
                'InventorySousse' => $result['InventorySousse'],
                'InventoryTunis' => $result['InventoryTunis'],
            ];
        }

        return $filteredResults;
    }

    private function updateVariantsOfProduct
    (
        ProductInterface $product,
        array $matchingInventory,
        Channel $defaultChannel
    ): ProductInterface
    {
        // Get the first variant as a template for duplication
        $templateVariant = $product->getVariants()->first();
        $productVariantCode = $templateVariant->getCode();
        $productVariantInventoryExist=false;


        if (substr($productVariantCode, -strlen('-Inventory')) === '-Inventory') {
            $productVariantInventoryExist=true;
        }

        // Create new variants based on the template
        $newVariantsData = [
            ['code' => $matchingInventory[0]['No'] . '-Inventory', 'inventory' => 'Inventory', 'name' => 'Inventory'],
            ['code' => $matchingInventory[0]['No'] . '-Tunis', 'inventory' => 'InventoryTunis', 'name' => 'Tunis'],
            ['code' => $matchingInventory[0]['No'] . '-Sousse', 'inventory' => 'InventorySousse', 'name' => 'Sousse'],
            ['code' => $matchingInventory[0]['No'] . '-Sfax', 'inventory' => 'InventorySfax', 'name' => 'Sfax'],
            ['code' => $matchingInventory[0]['No'] . '-Deposit', 'inventory' => 'InventoryDeposit', 'name' => 'Deposit'],
        ];
        $totalInventory = 0;
        if($productVariantInventoryExist){
            foreach ($newVariantsData as $variantData) {
                $productVariants=$product->getVariants();
                $totalInventory=0;
                if(((int)$matchingInventory[0]['InventoryTunis']) > 1) {
                    $totalInventory += $matchingInventory[0]['InventoryTunis'] - 1;
                }
                if(((int)$matchingInventory[0]['InventorySousse']) > 1) {
                    $totalInventory += $matchingInventory[0]['InventorySousse'] - 1;
                }
                if(((int)$matchingInventory[0]['InventorySfax']) > 1) {
                    $totalInventory += $matchingInventory[0]['InventorySfax'] - 1;
                }
                if(((int)$matchingInventory[0]['InventoryDeposit'])>1) {
                    $totalInventory += $matchingInventory[0]['InventoryDeposit'];
                }

                if (substr($variantData['code'], -strlen('-Inventory')) === '-Inventory') {
                    $productVariant = $productVariants[0];
                    if($productVariant!==null) {
                        //$productVariant->setOnHold(0);
                        $productVariant->setOnHand($totalInventory);
                    }
                }elseif (substr($variantData['code'], -strlen('-Tunis')) === '-Tunis') {
                    $productVariant = $productVariants[1];
                    if($productVariant!==null) {
                        $totTunis = $matchingInventory[0]['InventoryDeposit'] + $matchingInventory[0]['InventoryTunis'];
                        $productVariant->setOnHand($totTunis > 1 ? $totTunis : 0);
                    }
                }elseif (substr($variantData['code'], -strlen('-Sousse')) === '-Sousse') {
                    $productVariant = $productVariants[2];
                    if($productVariant!==null) {
                        $totSousse = $matchingInventory[0]['InventoryDeposit'] + $matchingInventory[0]['InventorySousse'];
                        $productVariant->setOnHand($totSousse > 1 ? $totSousse : 0);
                    }
                }elseif (substr($variantData['code'], -strlen('-Sfax')) === '-Sfax') {
                    $productVariant = $productVariants[3];
                    if($productVariant!==null) {
                        $totSfax = $matchingInventory[0]['InventoryDeposit'] + $matchingInventory[0]['InventorySfax'];
                        $productVariant->setOnHand($totSfax > 1 ? $totSfax : 0);
                        //$productVariant->setEnabled(false);
                    }
                }elseif (substr($variantData['code'], -strlen('-Deposit')) === '-Deposit') {
                    $productVariant = $productVariants[4];
                    if($productVariant!==null) {
                        //$productVariant->setOnHand((int)$matchingInventory[0][$variantData['inventory']]);
                        $productVariant->setEnabled(false);
                    }
                }
            }
        }

        $product->setEnabled(true);

        $templateChannel = $templateVariant->getChannelPricingForChannel($defaultChannel);
        if($templateChannel===null||$templateChannel->getPrice()===null||$templateChannel->getPrice()===0){
            $product->setEnabled(false);
        }

        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $product;
    }
}
