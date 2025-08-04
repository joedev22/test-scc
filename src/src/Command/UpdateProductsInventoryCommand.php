<?php


namespace App\Command;

use App\Entity\Channel\Channel;
use App\Entity\Channel\ChannelPricing;
use App\Entity\Product\ProductVariantTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;

ini_set("default_socket_timeout", 1000);

class UpdateProductsInventoryCommand extends Command
{
    protected static $defaultName = 'update:product-inventory';

    private $entityManager;
    private $channelRepository;
    private $productVariantFactory;
    private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/ProductStock/';

    public function __construct(
        EntityManagerInterface $entityManager,
        RepositoryInterface $channelRepository,
        ProductVariantFactoryInterface $productVariantFactory,
    )
    {
        $this->entityManager = $entityManager;
        $this->channelRepository = $channelRepository;
        $this->productVariantFactory = $productVariantFactory;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Update the inventory of products.')
            ->setHelp('This command updates the inventory of products in Sylius.')
            ->addArgument('input-type', InputArgument::OPTIONAL, 'Input type : api or file')
            ->addOption('variants', 'c')
            ->addOption('csv', 'i')
            ->addOption('dispo', 'd')
            ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        //$newProducts = ["F10761355", "F10762971", "F10762972", "F10762978", "F10850466", "F10850471", "F10881234", "F10881279", "F10880782", "F10762576", "F10881591", "F10881593", "F10850015", "F10850452", "F10881556", "F10881184", "F10881594", "F10881595", "F10881596", "F10850598", "F10700895", "F10710677", "F10850499", "F10880999", "F10881040", "F10700352", "F10290110", "F10290204", "F10290261", "F10690455", "F10690456", "F10690458", "F10330047", "F10330048", "F10711551", "F10881386", "F10881499", "F10690375", "F10290239", "F10880436", "F10881704", "F10881402", "F10711622", "F10330012", "F10640480", "F10640481", "F10700894", "F10711103", "F10762280", "F10762723", "F10230191", "F10230192", "F10230193", "F10230194", "F10230202", "F10230204", "F10630159", "F10701276", "F10711272", "F10762589", "F10762619", "F10762620", "F10762622", "F10762629", "F10762674", "F10762765", "F10762766", "F10762767", "F10762768", "F10762947", "F10762948", "F10762949", "F10763068", "F10763069", "F10763070", "F10763075", "F10763076", "F10870692", "F10881318", "F10881365", "F10881555", "F10881727", "F10850596", "F10762582", "F10762583", "F10762584", "F10763015", "F10290293", "F10690383", "F10690391", "F10870474", "F10881277", "F10881311", "F10850594", "F10850595", "F10330045", "F10630164", "F10881382", "F10881503", "F10881565", "F10290057", "F10880695", "F10881159", "F10761960", "F10880780", "F10690466", "F10850593", "F10320219", "F10850306", "F10880866", "F10880972", "F10881052", "F10881716", "F10881305", "F10881306", "F10690407", "F10881295", "F10300065", "F10690086", "F10881602", "F10881179", "F10881610", "F10850307", "F10881067", "F10881068", "F10330046", "F10870691", "F10881379", "F10590010", "F10850592", "F10690460", "F10880833", "F10881369", "F10881058", "F10881060", "F10880091", "F10880909", "F10850263", "F10850496", "F10850590", "F10711513", "F10762613", "F10762614", "F10762616", "F10762617", "F10762618", "F10762783", "F10762784", "F10762789", "F10762804", "F10762805", "F10762806", "F10762807", "F10762808", "F10881065", "F10762623", "F10762624", "F10762625", "F10762626", "F10762670", "F10762671", "F10762672", "F10762673", "F10762747", "F10762748", "F10762749", "F10762750", "F10762751", "F10762752", "F10762753", "F10762754", "F10762755", "F10762756", "F10762757", "F10762758", "F10762762", "F10762763", "F10762764", "F10762769", "F10762770", "F10762865", "F10762866", "F10762867", "F10762921", "F10762922", "F10762923", "F10762924", "F10762925", "F10762926", "F10762927", "F10762928", "F10762929", "F10763001", "F10763002", "F10763003", "F10763004", "F10880967", "F10881493", "F10330044", "F10690487", "F10762945", "F10762946", "F10250191", "F10290074", "F10290203", "F10290305", "F10590102", "F10690396", "F10690436", "F10690441", "F10690444", "F10760264", "F10760335", "F10761729", "F10761731", "F10880324", "F10880772", "F10290313", "F10290337", "F10881614", "F10880199", "F10881177", "F10880802", "F10850588", "F10850589", "F10230183", "F10451228", "F10451229", "F10451230", "F10451231", "F10451232", "F10451233", "F10451234", "F10451235", "F10451236", "F10451237", "F10451238", "F10701273", "F10762939", "F10763043", "F10763048", "F10763053", "F10763100", "F10763101", "F10763102", "F10850615", "F10870685", "F10870686", "F10881039", "F10881459", "F10881460", "F10300046", "F10760288", "F10761442", "F10762630", "F10762631", "F10762632", "F10762633", "F10762634", "F10762635", "F10762636", "F10762637", "F10762638", "F10762639", "F10762676", "F10762677", "F10762680", "F10762681", "F10762906", "F10762907", "F10762908", "F10762909", "F10762911", "F10762912", "F10763009", "F10763010", "F10763011", "F10850007", "F10850318", "F10870007", "F10880997", "F10881034", "F10881615", "F10690084", "F10690461", "F10690070", "F10850587", "F10850586", "F10850585", "F10711628", "F10711629", "F10711630", "F10290235", "F10290263", "F10290273", "F10300054", "F10762900", "F10762901", "F10762902", "F10762903"];
        //$newProducts = ["F10711124", "F10711486", "F10711658", "F10711659","F50115899", "F10711571", "F10711572", "F10711486", "F10711487", "F10711658", "F10711659", "F10711124", "F10711570"];
        //$newProducts = ["F50115899", "F10251012", "F10251014", "F10251015", "F10250946", "F10251010", "F10250964", "F10250971", "F10250986", "F10251002", "F10251009"," F10251011", "F10251013", "F10251016", "F10250999", "F10251006", "F10251007"];
        //$newProducts = ["F10150428", "F10150422", "F10150427", "F00130007", "F10140203", "F10010074", "F10150423", "F10150424", "F10010069", "F10010068", "F10010076", "F10150419", "F10150420", "F10010077", "F10010075", "F10150425", "F10150426", "F10150421", "F00120021"];
        //$newProducts = ["F10150428", "F10150422", "F10150427", "F00130007", "F10140203", "F10010074", "F10150423", "F10150424", "F10010069", "F10010068", "F10010076", "F10150419", "F10150420", "F10010077", "F10010075", "F10150425", "F10150426", "F10150421", "F00120021"];
        $newProducts = ["F10701016", "F10710875", "F10710868", "F10701761"];
        if ($input->getOption('dispo')){
            $this->checkProducts($newProducts);
            return Command::SUCCESS;
        }
        if ($input->getOption('csv')) {
            $this->fetchProductsFromCsv('/srv/sylius/imports/fnac_bluk_products_23022024.csv');

            return Command::SUCCESS;
        }
        $numberOfUpdatedProducts = 0;
        $batchSize = 100; // Set the desired batch size for bulk updates

        // Get the default channel
        $defaultChannel = $this->channelRepository->findOneByCode('FASHION_WEB');

        // Fetch only the necessary product data
        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $productQueryBuilder = $productRepository->createQueryBuilder('p')
            ->leftJoin('p.variants', 'v')
            ->andWhere('p.code in (:products)')
            ->setParameter("products", $newProducts)
            ->addSelect('v')
            ->setMaxResults($batchSize);

        // Set the inventory quantity for products
        $output->writeln("Getting products from {$input->getArgument('input-type')}...");
        $fetchFrom = $input->getArgument('input-type') ? 'fetchProductsInventoryFrom'.ucfirst($input->getArgument('input-type')):'fetchProductsInventoryFromApi';
        $inventory = $this->{$fetchFrom}();

        if (count($inventory) < 2) {
            dump(count($inventory));die;
        }
        $output->writeln(count($inventory)." products from {$input->getArgument('input-type')}");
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
                $output->writeln("Updating {$product->getCode()}...");
                if (in_array($product->getCode(), $checkedProducts)){
                    continue;
                }
                // Retrieve the existing variant of the product
                /*if ($input->getOption('variants')) {
                    if (count($product->getVariants()) < 5) {
                        $output->writeln($product->getCode());
                        $newProducts [] = $product->getCode();
                    }
                }*/
                // Find the corresponding inventory value based on the product code (BarcodeNo)
                $productCode = $product->getCode();
                $matchingInventory = array_filter($inventory, function ($item) use ($productCode) {
                    return $item['No'] === $productCode;
                });
                // Reset the array keys
                $matchingInventory = array_values($matchingInventory);
                // Update the on-hand quantity if a matching inventory is found

                if (!empty($matchingInventory)) {
                    $output->writeln("Matching ok.");
                    if (in_array($product->getCode(), $newProducts)) {
                        $output->writeln("Adding variants to {$product->getCode()}");
                        $product=$this->addVariantsToProduct($product, $matchingInventory, $defaultChannel);
                    }else {
                        continue;
                    }
                }
                $numberOfUpdatedProducts++;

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

    private function fetchProductsFromCsv($csvFile)
    {
        $stock = 10;
        $logFile = fopen('/srv/sylius/var/log/update_products.log', 'w');
        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {
                $price = (float) str_replace(',', '.', $data[3]) * 100;
                fwrite($logFile, "Product : {$data[0]}\n");
                $productRepository = $this->entityManager->getRepository(ProductInterface::class);
                /** @var ProductInterface $product */
                $product = $productRepository->findOneByCode($data[0]);

                $templateVariant = $product->getVariants()->first();
                if (!$templateVariant) {
                    fwrite($logFile,"No variant : {$data[0]}\n");
                    continue;
                }
                $productVariantCode = $templateVariant->getCode();
                $productVariantTunisExist=false;

                if (substr($productVariantCode, -strlen('-Inventory')) === '-Inventory') {
                    fwrite($logFile, "Have variants.\n");
                    $productVariantTunisExist = true;
                    //continue;
                }else {
                    foreach ($product->getVariants() as $variant) {
                        $product->removeVariant($variant);
                        $this->entityManager->flush();
                    }
                }
                $defaultChannel = $this->channelRepository->findOneByCode('FASHION_WEB');
                $templateChannel = $templateVariant->getChannelPricingForChannel($defaultChannel);

                // Create new variants based on the template
                $newVariantsData = [
                    ['code' => $data[0] . '-Inventory', 'inventory' => 'Inventory', 'name' => 'Inventory'],
                    ['code' => $data[0] . '-Tunis', 'inventory' => 'InventoryTunis', 'name' => 'Tunis'],
                    ['code' => $data[0] . '-Sousse', 'inventory' => 'InventorySousse', 'name' => 'Sousse'],
                    ['code' => $data[0] . '-Sfax', 'inventory' => 'InventorySfax', 'name' => 'Sfax'],
                    ['code' => $data[0] . '-Deposit', 'inventory' => 'InventoryDeposit', 'name' => 'Deposit'],
                ];

                if(!$productVariantTunisExist){
                    foreach ($newVariantsData as $variantData) {
                        // Clone the template variant
                        //$newVariant = clone $templateVariant;
                        $newChannel = clone $templateChannel;

                        $productVariant = $this->productVariantFactory->createNew();
                        $productVariant->setCode($variantData['code']);
                        $productVariant->setName($variantData['name']);
                        $frenchTranslation = new ProductVariantTranslation();
                        $frenchTranslation->setLocale('fr_FR');
                        $frenchTranslation->setName($variantData['name']);
                        $productVariant->addTranslation($frenchTranslation);
                        $productVariant->setProduct($product);
                        if($variantData['inventory']!=='Inventory'){
                            $productVariant->setOnHand($stock);
                        }else{
                            $productVariant->setOnHand($stock);
                        }
                        $productVariant->setTracked(true);
                        $channelPricing = $newChannel;
                        $channelPricing->setChannelCode($defaultChannel->getCode());
                        $channelPricing->setPrice($price);
                        $channelPricing->setOriginalPrice($price);
                        $channelPricing->setMinimumPrice($price);
                        $productVariant->addChannelPricing($channelPricing);
                        $product->addVariant($productVariant);
                    }
                    //$product->removeVariant($product->getVariants()->first());
                }else{
                    foreach ($newVariantsData as $variantData) {
                        $productVariants=$product->getVariants();
                        if (substr($variantData['code'], -strlen('-Tunis')) === '-Tunis') {
                            $productVariant = $productVariants[0];
                            $productVariant->setOnHand($stock);
                            $VariantChannelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                            $VariantChannelPricing->setPrice($price);
                            $VariantChannelPricing->setOriginalPrice($price);
                            $VariantChannelPricing->setMinimumPrice($price);
                        }elseif (substr($variantData['code'], -strlen('-Sousse')) === '-Sousse') {
                            $productVariant = $productVariants[1];
                            $productVariant->setOnHand($stock);
                            $VariantChannelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                            $VariantChannelPricing->setPrice($price);
                            $VariantChannelPricing->setOriginalPrice($price);
                            $VariantChannelPricing->setMinimumPrice($price);
                        }elseif (substr($variantData['code'], -strlen('-Sfax')) === '-Sfax') {
                            $productVariant = $productVariants[2];
                            $productVariant->setOnHand($stock);
                            $VariantChannelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                            $VariantChannelPricing->setPrice($price);
                            $VariantChannelPricing->setOriginalPrice($price);
                            $VariantChannelPricing->setMinimumPrice($price);
                        }elseif (substr($variantData['code'], -strlen('-Deposit')) === '-Deposit') {
                            $productVariant = $productVariants[3];
                            $productVariant->setOnHand($stock);
                            $VariantChannelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                            $VariantChannelPricing->setPrice($price);
                            $VariantChannelPricing->setOriginalPrice($price);
                            $VariantChannelPricing->setMinimumPrice($price);
                        }elseif (substr($variantData['code'], -strlen($variantData['code'])) === $variantData['code']) {
                            $productVariant = $productVariants[4];
                            $productVariant->setOnHand($stock);
                            $VariantChannelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                            $VariantChannelPricing->setPrice($price);
                            $VariantChannelPricing->setOriginalPrice($price);
                            $VariantChannelPricing->setMinimumPrice($price);
                        }
                    }
                }
                $this->entityManager->persist($product);
                $this->entityManager->flush();
            }
        }
    }


    private function addVariantsToProduct
    (ProductInterface $product, array $matchingInventory, Channel $defaultChannel): ProductInterface
    {
        // Get the first variant as a template for duplication
        $templateVariant = $product->getVariants()->first();
        $productVariantCode = $templateVariant->getCode();
        $productVariantTunisExist=false;

        if (substr($productVariantCode, -strlen('-Inventory')) === '-Inventory') {
            return $product;
        }else {
            foreach ($product->getVariants() as $variant) {
                $product->removeVariant($variant);
                $this->entityManager->flush();
            }
        }



        if (substr($productVariantCode, -strlen('-Tunis')) === '-Tunis') {
            //$productVariantTunisExist=true;
        }

        // Find the channel pricing for the product variant and default channel
        $templateChannel = $templateVariant->getChannelPricingForChannel($defaultChannel);

        // Create new variants based on the template
        $newVariantsData = [
            ['code' => $matchingInventory[0]['No'] . '-Inventory', 'inventory' => 'Inventory', 'name' => 'Inventory'],
            ['code' => $matchingInventory[0]['No'] . '-Tunis', 'inventory' => 'InventoryTunis', 'name' => 'Tunis'],
            ['code' => $matchingInventory[0]['No'] . '-Sousse', 'inventory' => 'InventorySousse', 'name' => 'Sousse'],
            ['code' => $matchingInventory[0]['No'] . '-Sfax', 'inventory' => 'InventorySfax', 'name' => 'Sfax'],
            ['code' => $matchingInventory[0]['No'] . '-Deposit', 'inventory' => 'InventoryDeposit', 'name' => 'Deposit'],
        ];
        if(!$productVariantTunisExist){
            foreach ($newVariantsData as $variantData) {
                // Clone the template variant
                //$newVariant = clone $templateVariant;
                $newChannel = clone $templateChannel;

                $productVariant = $this->productVariantFactory->createNew();
                $productVariant->setCode($variantData['code']);
                $productVariant->setName($variantData['name']);
                $frenchTranslation = new ProductVariantTranslation();
                $frenchTranslation->setLocale('fr_FR');
                $frenchTranslation->setName($variantData['name']);
                $productVariant->addTranslation($frenchTranslation);
                $productVariant->setProduct($product);
                if($variantData['inventory']!=='Inventory'){
                    $productVariant->setOnHand((int) $matchingInventory[0][$variantData['inventory']]);
                }else{
                    $productVariant->setOnHand((int) $matchingInventory[0]['InventoryTunis']+
                        $matchingInventory[0]['InventorySousse']+$matchingInventory[0]['InventorySfax']+
                        $matchingInventory[0]['InventoryDeposit']);
                }
                $productVariant->setTracked(true);
                $channelPricing = $newChannel;
                $channelPricing->setChannelCode($defaultChannel->getCode());
                $productVariant->addChannelPricing($channelPricing);
                $product->addVariant($productVariant);
            }
            //$product->removeVariant($product->getVariants()->first());
        }else{
            foreach ($newVariantsData as $variantData) {
                $productVariants=$product->getVariants();
                if (substr($variantData['code'], -strlen('-Tunis')) === '-Tunis') {
                    $productVariant = $productVariants[0];
                    $productVariant->setOnHand((int)$matchingInventory[0][$variantData['inventory']]);
                }elseif (substr($variantData['code'], -strlen('-Sousse')) === '-Sousse') {
                    $productVariant = $productVariants[1];
                    $productVariant->setOnHand((int)$matchingInventory[0][$variantData['inventory']]);
                }elseif (substr($variantData['code'], -strlen('-Sfax')) === '-Sfax') {
                    $productVariant = $productVariants[2];
                    $productVariant->setOnHand((int)$matchingInventory[0][$variantData['inventory']]);
                }elseif (substr($variantData['code'], -strlen('-Deposit')) === '-Deposit') {
                    $productVariant = $productVariants[3];
                    $productVariant->setOnHand((int)$matchingInventory[0][$variantData['inventory']]);
                }elseif (substr($variantData['code'], -strlen($variantData['code'])) === $variantData['code']) {
                    $productVariant = $productVariants[4];
                    $productVariant->setOnHand((int) $matchingInventory[0]['InventoryTunis']+
                        $matchingInventory[0]['InventorySousse']+$matchingInventory[0]['InventorySfax']+
                        $matchingInventory[0]['InventoryDeposit']);
                }
            }
        }
        $this->entityManager->persist($product);

        return $product;
    }

    private function checkProducts($inputProducts)
    {
        $products = $this->entityManager->getRepository(ProductInterface::class)->findAll();

        $productsIds = [];
        /** @var ProductInterface $product */

        foreach ($products as $product){
            $productsIds [] = $product->getCode();
        }

        echo "All Sylius products : ".count($productsIds)."\n";
        echo "All input products : ".count($inputProducts)."\n";

        foreach ($inputProducts as $inputProduct){
            if (!in_array($inputProduct, $productsIds)){
                echo "$inputProduct\n";
            }
        }
        return true;
    }
}
