<?php

namespace App\Command;

use App\Entity\Product\Product;
use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeTranslation;
use App\Entity\Product\ProductAttributeValue;
use App\Entity\Product\ProductVariantTranslation;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Http\Client\Exception;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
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
use Sylius\Component\Core\Uploader\ImageUploaderInterface;

ini_set("default_socket_timeout", 1000);

class ImportProductsCommand extends Command
{
    protected static $defaultName = 'import:products';

    private $productRepository;
    private $productFactory;
    private $entityManager;
    private $taxonRepository;
    private $taxonTranslationRepository;
    private $productVariantFactory;
    private $channelRepository;
    private $productAttributeRepository;
    private $imageUploader;
    private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/ProductCatalog/';
    private $pathToImages = '/home/dotit/Images/DartyImages/'; // Replace with the actual path to the directory containing the images

    public function __construct(
        ProductRepository $productRepository,
        ProductFactoryInterface $productFactory,
        EntityManagerInterface $entityManager,
        RepositoryInterface $taxonRepository,
        RepositoryInterface $taxonTranslationRepository,
        SluggerInterface $slugger,
        ProductVariantFactoryInterface $productVariantFactory,
        RepositoryInterface $channelRepository,
        RepositoryInterface $productAttributeRepository,
        ImageUploaderInterface $imageUploader,
    ) {
        $this->productRepository = $productRepository;
        $this->productFactory = $productFactory;
        $this->entityManager = $entityManager;
        $this->taxonRepository = $taxonRepository;
        $this->taxonTranslationRepository = $taxonTranslationRepository;
        $this->slugger = $slugger;
        $this->productVariantFactory = $productVariantFactory;
        $this->channelRepository = $channelRepository;
        $this->productAttributeRepository = $productAttributeRepository;
        $this->imageUploader = $imageUploader;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Add products from API to Sylius')
            ->setHelp('This command adds products to Sylius from an API.')
            ->addArgument('path', InputArgument::OPTIONAL, 'The path to the directory containing the images.')
            ->addArgument('csvFile', InputArgument::OPTIONAL, 'The path to the CSV file containing the products.')
            ->addOption('delete', 'd', InputOption::VALUE_NONE, 'Delete existing products')
            ->addOption('only-delete', 'a', InputOption::VALUE_NONE, 'Only delete existing products')
            ->addOption('check-images', 'i', InputOption::VALUE_NONE, 'Delete existing products')
            ->addOption('check-images-from-list', 'b', InputOption::VALUE_NONE, 'Delete existing products')
            ->addOption('delete-some-products', 's', InputOption::VALUE_NONE, 'Delete some products')
            ->addOption('source', 'r', InputOption::VALUE_NONE, 'Product source.')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        if ($input->getOption('delete-some-products')) {
            $this->deleteSomeProducts($output);
            return Command::SUCCESS;
        }
        $deleteProducts = $input->getOption('only-delete');
        if ($deleteProducts) {
            $this->deleteAllProducts($output);
            return Command::SUCCESS;
        }
        $pathArgument = $input->getArgument('path');
        if ($pathArgument !== null) {
            $this->pathToImages = $pathArgument;
        }
        $deleteProducts = $input->getOption('delete');
        if ($deleteProducts) {
            $this->deleteAllProducts($output);
        }
        // Fetch products from the API
        if ($input->getOption('source')) {
            $arriving = true;
            $csvFile = $input->getArgument('csvFile');
            $products = $this->fetchProductsFromCsv($csvFile);

        }else {
            $arriving = false;
            $output->writeln('Fetching products from Navision...');
            $products = $this->fetchProductsFromApi();

            if (count($products) < 2) {
                dump(count($products));die;
            }
            $output->writeln('Fetched products...');
        }


        if ($input->getOption('check-images')) {
            $this->checkImages($products);
            return Command::SUCCESS;
        }

        if ($input->getOption('check-images-from-list')) {
            $this->checkImagesFromList();
            return Command::SUCCESS;
        }

        $this->importProduct($products, $output, $arriving);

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

    private function fetchProductsFromCsv($csvFile)
    {
        $products = [];
        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {
                $products [] = [
                    "No" => $data[0],
                    "Description" => $data[1],
                    "BarcodeNo" => $data[2],
                    "price" => $data[3],
                    "FistLevelId" => (int) $data[4],
                    "SecondLevelId" => (int) $data[6],
                    "ThirdLevelId" => "",
                    "Attributes" => []
                ];
            }
        }
        return $products;
    }

    private function importProduct($products, $output, $arriving = false)
    {
        $addedProductsNumber=0;
        //$taxons=$this->getAllTaxonsWithTranslations();
        $defaultChannel = $this->channelRepository->findOneBy(['code' => 'FASHION_WEB']);
        // Create an instance of the Filesystem component
        $filesystem = new Filesystem();
        //$taxons[$index]['translations'][0]->getName();
        $barcodeExist=false;
        $attributeBarCode = $this->productAttributeRepository->findOneBy(['code' => 'barcode']);
        if($attributeBarCode){
            $barcodeExist=true;
        }else{
            $barcodeExist=$this->createProductAttribute();
            $attributeBarCode = $this->productAttributeRepository->findOneBy(['code' => 'barcode']);
        }
        $fetchedProducts = [];
        echo "Starting...\n";
        $batchSize = 1  ;
        $i = 1;
        foreach ($products as $productData) {

            if (in_array($productData['No'], $fetchedProducts)) {
                continue;
                echo "Skipped\n";
            }
            $i++;

            $fetchedProducts [] =$productData['No'];

            $barcode = $productData['BarcodeNo'];
            $description = $productData['Description'];

            $no = $productData['No'];
            $fistLevel = $productData['FistLevelId'];
            $secondLevel = $productData['SecondLevelId'];
            $thirdLevel = $productData['ThirdLevelId'];
            $attributes = $productData['Attributes'];

            $productExist = $this->productRepository->findOneBy(['code' => $no]);

            if (!$productExist) {
                if (!$no) {
                    continue;
                }
                echo "Product : {$productData['No']}\n";
                echo "Processing...\n";
            /** @var ProductInterface $product */
                $product = $this->productFactory->createNew();
                $product->setCode($no);
                $product->setArriving($arriving);

                // Determine the taxon code based on the product level
                $taxonCode = '';
                /*if ($fourthLevel !== '') {
                    $taxonCode = $this->getTaxonCodeForProduct($fourthLevel, $taxons);
                } else*/
                if ($thirdLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel.$thirdLevel;
                } elseif ($secondLevel !== '') {
                    $taxonCode = $fistLevel.$secondLevel;
                } elseif ($fistLevel !== '') {
                    $taxonCode = $fistLevel;
                }
                echo "Taxon code : {$taxonCode}\n";
                // Skip the product if no valid taxon code is found
                if (!$taxonCode) {
                    continue;
                }

                // Set the taxon for the product
                $productTaxon = $this->setTaxonToProduct($product, $taxonCode);
                if($productTaxon!==null) {
                $product->addProductTaxon($productTaxon);
                }else{
                    echo "No taxons...\n";
                    continue;

                }
            } else
            {
                //echo "Existing product : {$productData['No']}\n";
                continue;
                // Product already exists, update it if necessary
                $product = $productExist;
                $product->setName($description);
                $product->setDescription($description);
                $this->entityManager->persist($product);
                $product->setCurrentLocale('fr_FR');
                $product->setFallbackLocale('fr_FR');
                $translation = $product->getTranslation('fr_FR');
                $translation->setName($description);
                $translation->setDescription($description);
                foreach ($product->getVariants() as $variant) {
                    $product->removeVariant($variant);
                }
                $productVariant = $this->productVariantFactory->createNew();
                $productVariant->setCode($no);
                $productVariant->setName($no);

                $frenchTranslation = new ProductVariantTranslation();
                $frenchTranslation->setLocale('fr_FR');
                $frenchTranslation->setName($no);
                $productVariant->addTranslation($frenchTranslation);
                $productVariant->setProduct($product);
                //$productVariant->setOnHand($inventory);
                $productVariant->setTracked(true);
                $channelPricing = new ChannelPricing();
                $channelPricing->setChannelCode($defaultChannel->getCode());
                //$channelPricing->setPrice($price*100);
                $product->setEnabled(false);
                $productVariant->addChannelPricing($channelPricing);
                $product->addVariant($productVariant);
                $productVariant = $product->getVariants()->first();
                //$productVariant->setOnHand($inventory);
                // Find the channel pricing for the product variant and default channel
                $channelPricing = $productVariant->getChannelPricingForChannel($defaultChannel);
                if (!$channelPricing) {
                    continue;
                }
                if($channelPricing->getPrice()===null) {
                    $product->setEnabled(false);
                }else {
                    $product->setEnabled(true);
                }
                // Set the price for the channel pricing
                //$channelPricing->setPrice($price * 100);
                // Add or update the channel pricing
                $productVariant->addChannelPricing($channelPricing);
                // Check if the image file exists
                $imagePath = $this->pathToImages . $no . '_1.jpg';

                if(!$product->hasImages()){
                    $images = array_merge(glob($this->pathToImages . $productData['No'] . '*.jpg'), glob($this->pathToImages . $productData['No']. '*.png'), glob($this->pathToImages . $productData['No']. '*.jpeg'), glob($this->pathToImages . $productData['No']. '*.webp'), glob($this->pathToImages . $productData['No']. '*.jfif'));
                    if (count($images) > 0) {
                    foreach ( $images as $imagePath) {
                        // Create an UploadedFile object for the image
                        $uploadedImage = new UploadedFile($imagePath, basename($imagePath));
                        // Create a new instance of the ProductImage class
                        $productImage = new ProductImage();
                        $productImage->setFile($uploadedImage);

                        $this->imageUploader->upload($productImage);
                        // Add the image to the product's collection of images
                        $product->addImage($productImage);
                    }

                }else {
                    echo "No images : {$no}\n";
                }
                }
                $this->entityManager->persist($product);
                continue;
            }

            $product->setName($description);
            $product->setDescription($description);
            if($barcodeExist){
                $attributeValue = new ProductAttributeValue();
                $attributeValue->setAttribute($attributeBarCode);
                $attributeValue->setValue($barcode);
                $attributeValue->setLocaleCode('fr_FR');
                $this->entityManager->persist($attributeValue);
                $product->addAttribute($attributeValue);
            }
            // Check if the image file exists
            $imagePath = $this->pathToImages . $no . '_1.jpg';
            $images = array_merge(glob($this->pathToImages . $productData['No'] . '*.jpg'), glob($this->pathToImages . $productData['No']. '*.png'), glob($this->pathToImages . $productData['No']. '*.jpeg'), glob($this->pathToImages . $productData['No']. '*.webp'), glob($this->pathToImages . $productData['No']. '*.jfif'));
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

            }else {
                echo "No images : {$no}\n";
            }
            echo "Creating variant...\n";
            $productVariant = $this->productVariantFactory->createNew();
            $productVariant->setCode($no);
            $productVariant->setName($no);
            $frenchTranslation = new ProductVariantTranslation();
            $frenchTranslation->setLocale('fr_FR');
            $frenchTranslation->setName($no);
            $productVariant->addTranslation($frenchTranslation);
            $productVariant->setProduct($product);
            //$productVariant->setOnHand($inventory);
            $productVariant->setTracked(true);
            $channelPricing = new ChannelPricing();
            $channelPricing->setChannelCode($defaultChannel->getCode());
            //$channelPricing->setPrice($price*100);
            $product->setEnabled(false);
            $this->entityManager->persist($channelPricing);
            $productVariant->addChannelPricing($channelPricing);
            echo "Persisting Product Variant...\n";
            $this->entityManager->persist($product);
            $this->entityManager->persist($productVariant);
            echo "End Persisting Product Variant...\n";
            $product->addVariant($productVariant);
            $product->addChannel($defaultChannel);
            $slug = $this->slugger->slug($product)->lower();
            // Concatenate a random 4-digit number to the slug
            //$randomNumber = mt_rand(0000, 9999);
            $slug .= '-' . $no;
            $product->setSlug($slug);
            $product->setCurrentLocale('fr_FR');
            $product->setFallbackLocale('fr_FR');
            $translation = $product->getTranslation('fr_FR');
            $translation->setName($description);
            $translation->setDescription($description);
            $translation->setSlug($slug);
            $translation = $product->getTranslation('en_US');
            $translation->setName($description);
            $translation->setDescription($description);
            $translation->setSlug($slug);
            $product=$this->setProductAttributeAndBrand($product, $attributes);


            if (($i % $batchSize) === 0) {
                echo "Batch saving... {$i}\n";
                $this->entityManager->persist($productVariant);
                $this->entityManager->persist($product);
                $this->entityManager->flush();
                //$this->entityManager->clear(); // Detaches all objects from Doctrine!
            }
            $addedProductsNumber++;
        }
        echo "Persisting Product Variant...\n";
        $this->entityManager->persist($productVariant);
        echo "End...\n";
        echo "Persisting Product...\n";
        $this->entityManager->persist($product);
        echo "End...\n";
        echo "Flushing...\n";
        $this->entityManager->flush();
        //$this->entityManager->clear();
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
            try {
                $this->entityManager->createQueryBuilder()
                    ->delete(ProductInterface::class, 'p')
                    ->andWhere('p.code LIKE :word')
                    ->setParameter('word', '%F%')
                    ->getQuery()
                    ->execute();

                $totalDeleted += count($batchIds);

                // Flush and clear the entity manager periodically to release memory
                if ($totalDeleted % $batchSize === 0) {
                    $this->entityManager->flush();
                    $this->entityManager->clear();
                }
            }catch (Exception $e){
                $output->writeln('ERROR');
            }

        }

        // Flush any remaining changes
        $this->entityManager->flush();
        $this->entityManager->clear();

        // Output a success message
        $output->writeln(sprintf('All %d products have been deleted.', $totalDeleted));

        return Command::SUCCESS;
    }

    protected function deleteSomeProducts(OutputInterface $output) {

                $ids = ["D000000167", "D10110026", "D10230001", "D10230005", "D10230009", "D10230021", "D10230022", "D10230023", "D10230030", "D10230034", "D10230041", "D10230043", "D10230059", "D10240009", "D10240010", "D10240011", "D10240014", "D10240015", "D10240016", "D10240017", "D10240018", "D10240020", "D10240021", "D10240031", "D10240032", "D10240033", "D10240035", "D10240036", "D10240043", "D10240046", "D10240057", "D10240058", "D10240068", "D10240071", "D10240072", "D10240083", "D10240085", "D10240086", "D10240087", "D10240114", "D10240148", "D10240149", "D10240165", "D10240179", "D10240180", "D10240204", "D10240212", "D10240213", "D10240215", "D10240271", "D10240372", "D10240454", "D10240484", "D10240491", "D10240507", "D10240516", "D10240574", "D10240581", "D10240582", "D10240583", "D10240633", "D10240634", "D10240637", "D10240638", "D10240639", "D10240648", "D10240711", "D10240722", "D10240751", "D10240812", "D10240868", "D10240890", "D10240936", "D10240944", "D10240986", "D10241005", "D10241006", "D10241010", "D10241195", "D10241196", "D10241197", "D10241235", "D10241243", "D10241250", "D10241287", "D10241346", "D10241432", "D10241461", "D10241481", "D10241482", "D10241505", "D10241506", "D10241511", "D10241518", "D10241519", "D10241520", "D10241523", "D10241609", "D10241616", "D10241811", "D10241812", "D10241813", "D10241831", "D10241945", "D10241950", "D10241953", "D10241954", "D10241955", "D10241956", "D10241957", "D10241958", "D10241959", "D10241960", "D10241961", "D10241962", "D10241966", "D10241969", "D10241970", "D10241971", "D10241972", "D10241982", "D10241984", "D10242007", "D10242008", "D10242009", "D10242010", "D10242013", "D10242038", "D10242042", "D10242049", "D10242061", "D10242066", "D10242076", "D10242077", "D10242078", "D10242080", "D10242081", "D10242255", "D10242256", "D10242257", "D10242258", "D10242259", "D10242261", "D10242263", "D10242265", "D10242266", "D10242267", "D10242268", "D10242269", "D10242270", "D10242271", "D10242272", "D10242273", "D10242274", "D10242275", "D10242276", "D10242277", "D10242279", "D10242330", "D10242363", "D10242365", "D10242366", "D10242367", "D10242369", "D10242379", "D10242395", "D10242398", "D10242410", "D10242411", "D10242436", "D10242442", "D10242443", "D10242449", "D10242506", "D10242507", "D10242508", "D10242509", "D10242510", "D10243392", "D10310018", "D10320019", "D10320027", "D10330136", "D10330287", "D10330314", "D10330331", "D10330386", "D10330387", "D10330388", "D10330401", "D10330451", "D10330468", "D10330508", "D10360038", "D10360039", "D10360040", "D10370458", "D10370460", "D10430065", "D10440000", "D10440001", "D10440002", "D10440006", "D10440008", "D10440009", "D10440011", "D10440016", "D10440021", "D10440031", "D10440039", "D10440055", "D10440065", "D10490127", "D10490342", "D10490398", "D10510013", "D10570017", "D10570018", "D10570022", "D10590017", "D10590033", "D10590059", "D10590070", "D10590087", "D10590109", "D10590110", "D10590135", "D10590187", "D10590309", "D10590330", "D10590353", "D10590354", "D10590356", "D10590358", "D10590392", "D10590403", "D10590409", "D10590425", "D10590507", "D10590537", "D10590538", "D10590539", "D10590540", "D10590541", "D10590558", "D10590563", "D10590718", "D10590925", "D10590943", "D10590989", "D10591026", "D10591027", "D10591028", "D10591054", "D10591057", "D10591058", "D10591197", "D10591211", "D10591215", "D10591261", "D10591271", "D10610112", "D10610113", "D10700004", "D10710004", "D10760224", "D10760226", "D10810554", "D10811196", "D10490362", "D10490511", "D10490523", "D10591301", "D10591312", "D10591360", "D10591411", "D10610141", "D10730523", "D10730532", "D10730547", "D10730616", "D10760314", "D10800076", "D10800111", "D10810882", "D10591375", "D10591491", "D10590406", "D10590660", "D10591307", "D10591308", "D10591310", "D10591313", "D10591314", "D10591315", "D10591345", "D10591346", "D10591347", "D10591348", "D10591393", "D10591394", "D10591402", "D10591406", "D10591412", "D10591424", "D10591427", "D10591431", "D10591486", "D10591489", "D10591492", "D10591504", "D10591505", "D10591506", "D10800112", "D10810816", "D10810873", "D10810874", "D10810963", "D10810991", "D10810992", "D10811019", "D10811056", "D10811072", "D10811074", "D10811078", "D10811104", "D10811164", "D10811171", "D10811172", "D10811180", "D10811181", "D10811194", "D10811195", "D10610137", "D10240048", "D10242553", "D10520068", "D10591149", "D10591291", "D10591296", "D10591303", "D10591305", "D10591324", "D10591349", "D10591350", "D10591405", "D10591408", "D10591409", "D10591415", "D10591416", "D10591419", "D10591420", "D10591421", "D10591422", "D10591425"];
                $this->entityManager->createQueryBuilder()
                    ->delete(ProductInterface::class, 'p')
                    ->andWhere('p.code IN (:ids)')
                    ->setParameter('ids', $ids)
                    ->getQuery()
                    ->execute();


        // Output a success message
        $output->writeln("success.");

        return Command::SUCCESS;
    }

    private function createProductAttribute(): bool
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode('barcode');
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Bar Code');
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName('Code à bar');
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(true);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            //$this->entityManager->flush();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function setProductAttributeAndBrand(ProductInterface $product, $attributes): ProductInterface
    {
        $brandRepository = $this->entityManager->getRepository(Brand::class);
        foreach ($attributes as $attribute) {
            $attributeName=$attribute['AttributeName'];
            $attributeRealValue=$attribute['AttributeValue'];
            $attributeNameID=$attribute['AttributeNameID'];
            if($attributeName!=="Marque"){
                $existingAttribute = $product->getAttributeByCodeAndLocale($attributeName);
                $productAttribute = $this->productAttributeRepository->findOneBy(['code' => $attributeNameID.'_att']);
                if(!$productAttribute) {
                    $productAttribute=$this->createProductDynamicAttribute($attributeName, $attributeNameID.'_att');
                }
                $attributeValue = new ProductAttributeValue();
                $attributeValue->setAttribute($productAttribute);
                $attributeValue->setValue($attributeRealValue);
                $attributeValue->setLocaleCode("fr_FR");
                $product->addAttribute($attributeValue);
            }else{
                $brand = $brandRepository->findOneBy(['name' => $attributeRealValue]);
                if(!$brand) {
                    $brand = new Brand();
                    $brand->setName($attributeRealValue);
                    $brand->setCode($attributeRealValue);
                    $this->entityManager->persist($brand);
                    $this->entityManager->flush();
                }
                // Associate the brand with the product

                $product->setBrand($brand);
            }
        }
        return $product;
    }

    private function createProductDynamicAttribute($attributeName, $attributeNameID): ProductAttribute
    {
        $productAttribute = new ProductAttribute();
        $productAttribute->setCode($attributeNameID);
        $productAttribute->setType('text');
        $productAttribute->setStorageType('text');
        $productAttribute->setConfiguration([
            'min' => 0,
            'max' => 255,
        ]);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName($attributeName);
        $translationProductAttribute->setLocale('en_US');
        $productAttribute->addTranslation($translationProductAttribute);

        $translationProductAttribute = new ProductAttributeTranslation();
        $translationProductAttribute->setName($attributeName);
        $translationProductAttribute->setLocale('fr_FR');
        $productAttribute->addTranslation($translationProductAttribute);

        $productAttribute->setTranslatable(true);
        $productAttribute->setCurrentLocale('en_US');
        $productAttribute->setFallbackLocale('en_US');

        try {
            $this->entityManager->persist($productAttribute);
            $this->entityManager->flush();

            return $productAttribute;
        } catch (\Exception $e) {
            return $productAttribute;
        }
    }

    private function checkImages($products) {
        foreach ($products as $productData) {
            $images = array_merge(glob($this->pathToImages . $productData['No'] . '*.jpg'), glob($this->pathToImages . $productData['No']. '*.png'), glob($this->pathToImages . $productData['No']. '*.jpeg'), glob($this->pathToImages . $productData['No']. '*.webp'), glob($this->pathToImages . $productData['No']. '*.jfif'));
            if (count($images) < 1) {
                echo $productData['No']."\n";
            }
        }
    }

    private function checkImagesFromList() {

        $list = ["F10440883", "F10440880", "F10440877", "F10440878", "F10440879", "F10250971", "F10740133", "F10440875", "F10440873", "F10440874", "F10251002", "F10251009", "F10060353", "F10310114", "F10440847", "F10060275", "F10350242", "F10251000", "F10250965", "F10310113", "F10440913", "F10440914", "F10310110", "F10250986", "F10250964", "F10440915", "F10440916", "F10440917", "F10440918", "F10440919", "F10440920", "F10250997", "F10640410", "F10740049", "F10440921", "F10440922", "F10440923", "F10251001", "F10761761", "F10440924", "F10440925", "F10440926", "F10440927", "F10250999", "F10690195", "F10440928", "F10440929", "F10440930", "F10440906", "F10440907", "F10440908", "F10701754", "F10320285", "F10440903", "F10440904", "F10440905", "F10451209", "F10451214", "F10451215", "F10762667", "F10762668", "F10320628", "F10451219", "F10451220", "F10451224", "F10451226", "F10690477", "F10150338", "F10320000", "F10440909", "F10440910", "F10440911", "F10790146", "F10280167", "F10280169", "F10701753", "F10320626", "F10500068", "F10700874", "F10711426", "F10440885", "F10320262", "F10701752", "F10451144", "F10701263", "F10701750", "F10320620", "F10320625", "F10701748", "F10701749", "F10290284", "F10761887", "F10770229", "F10770311", "F10780001", "F10701747", "F10762556", "F10770295", "F10780305", "F10701746", "F10780301", "F10590035", "F10451162", "F10320526", "F10770292", "F10320655", "F10320656", "F10320657", "F10320658", "F10320659", "F10770380", "F10350280", "F10780065", "F10780130", "F10780189", "F10450999", "F10451042", "F10762955", "F10700747", "F10762464", "F10762811", "F10770102", "F10780268", "F10701336", "F10290269", "F10451040", "F10451048", "F10451065", "F10451076", "F10451159", "F10451170", "F10451182", "F10710263", "F10762279", "F10701138", "F10701189", "F10701264", "F10701343", "F10290303", "F10290205", "F10762879", "F10762880", "F10701744", "F10701745", "F10762992", "F10300409", "F10450386", "F10450396", "F10450601", "F10451035", "F10451052", "F10590284", "F10290050", "F10290049", "F10280164", "F10350205", "F10590116", "F10762711", "F10280163", "F10350294", "F10701342", "F10701401", "F10701730", "F10701743", "F10763086", "F10770336", "F10780288", "F10280123", "F10500058", "F10762013", "F10290340", "F10500056", "F10690471", "F10701191", "F10762694", "F10762732", "F10320621", "F10320622", "F10320623", "F10500112", "F10590226", "F10690021", "F10300173", "F10450981", "F10290351", "F10763085", "F10690454", "F10290267", "F10290302", "F10150409", "F10350275", "F10350276", "F10690469", "F10701216", "F10762416", "F10762423", "F10762687", "F10400131", "F10701044", "F10762973", "F10320618", "F10590037", "F00130040", "F10701654", "F10320624", "F10690006", "F10711312", "F10761682", "F10762608", "F10290333", "F10500071", "F10500145", "F10290329", "F10290342", "F10500146", "F10700862", "F10711379", "F10711399", "F10711400", "F10711422", "F10350295", "F10701335", "F10701739", "F10701740", "F10701741", "F10701742", "F10711635", "F10750136", "F10763036", "F10763037", "F10590018", "F10500158", "F10290053", "F10710281", "F10710315", "F10711315", "F10711316", "F10711317", "F10762809", "F10762810", "F10780274", "F10701210", "F10711613", "F10762689", "F10762690", "F10762886", "F10762954", "F10690432", "F10590293", "F10761705", "F10761706", "F10500072", "F10690421", "F10640477", "F10500143", "F10290282", "F10590169", "F10701655", "F10710284", "F10761329", "F10761335", "F10761398", "F10701208", "F10701648", "F10711561", "F10762951", "F10590278", "F10770036", "F10500149", "F10330058", "F10300469", "F10590029", "F10762149", "F10400079", "F10701207", "F10701664", "F10710548", "F10762426", "F10762469", "F10763056", "F10763057", "F10590273", "F10763023", "F10330051", "F10590101", "F10290332", "F10762997", "F10451152", "F10350277", "F10711559", "F10711560", "F10711612", "F10700343", "F10700811", "F10710551", "F10710611", "F10711307", "F10290076", "F10710550", "F10762697", "F10762725", "F10280150", "F10690433", "F10590290", "F10690470", "F10701167", "F10701176", "F10701286", "F10701287", "F10701653", "F10763038", "F10763039", "F10763040", "F10763047", "F10791021", "F10791023", "F10791024", "F10791039", "F10791042", "F10791044", "F10791064", "F10791083", "F10791092", "F10290281", "F10701042", "F10711569", "F10761951", "F10761953", "F30020013", "F10690464", "F10500123", "F10762207", "F10140199", "F10150405", "F10150406", "F10150407", "F10150408", "F10701738", "F10762669", "F10690457", "F10400078", "F10500055", "F10761928", "F10500094", "F10500115", "F10330000", "F10690324", "F10290327", "F10290331", "F10290339", "F10290341", "F10500125", "F10500144", "F10500155", "F10140200", "F10140201", "F10140202", "F10330056", "F10330057", "F10490017", "F10690480", "F10701737", "F10711318", "F10711631", "F10762993", "F10763129", "F10790748", "F10790749", "F10790776", "F10790958", "F10791003", "F10791008", "F10791012", "F10791014", "F10791015", "F10791016", "F10791034", "F10791035", "F10791045", "F10791048", "F10791049", "F10791050", "F10791053", "F10791054", "F10791058", "F10791059", "F10791060", "F10791061", "F10791062", "F10791070", "F10791072", "F10791073", "F10791074", "F10290285", "F10400081", "F10500054", "F10500059", "F10590213", "F10640727", "F10690211", "F10750035", "F10762234", "F10762987", "F10790363", "F10790373", "F10790459", "F10790460", "F10790486", "F10790728", "F10790729", "F10790931", "F10450010", "F10590240", "F10250654", "F10762706", "F10762707", "F10762985", "F10140197", "F10140198", "F10762943", "F10763083", "F10640540", "F10500141", "F10500153", "F10300057", "F10500014", "F10500038", "F10590239", "F10690328", "F10490014", "F10490015", "F10700834", "F10700835", "F10701022", "F10761859", "F10762980", "F10150410", "F10701163", "F10701291", "F10701647", "F10711632", "F10762527", "F10762530", "F10762606", "F10762607", "F10762692", "F10762885", "F10762940", "F10762950", "F10762998", "F10762999", "F10763041", "F10763042", "F10881285", "F10690463", "F10590100", "F10700830", "F10700831", "F10710733", "F10711124", "F10761794", "F10762979", "F10701652", "F10763082", "F10500148", "F10500013", "F10640544", "F10230103", "F10230104", "F10230105", "F10500040", "F10640539", "F10300039", "F10300287", "F10300537", "F10400088", "F10670011", "F10761967", "F10640653", "F10640654", "F10700837", "F10710594", "F10711353", "F10761399", "F10762212", "F10762367", "F10762700", "F10762702", "F10762773", "F10762969", "F10230205", "F10700899", "F10701645", "F10701649", "F10701736", "F10711633", "F10711634", "F10762533", "F10762534", "F10762536", "F10762780", "F10762959", "F10762960", "F10763017", "F10763046", "F10763080", "F10870689", "F10870690", "F10690323", "F10690462", "F10762361", "F10400073", "F10761838", "F10670012", "F10701211", "F10762995", "F10763025", "F10763081", "F10700727", "F10700832", "F10762708", "F10762709", "F10451143", "F10500126", "F10450677", "F10500122", "F10690448", "F10500048", "F10290350", "F10300040", "F10300563", "F10500097", "F10670005", "F10762153", "F10762466", "F10500157", "F10590310", "F10762339", "F10762566", "F10640409", "F10700726", "F10700728", "F10700729", "F10710596", "F10711096", "F10711459", "F10762710", "F10762850", "F10870053", "F10230195", "F10230196", "F10230197", "F10490016", "F10700806", "F10701324", "F10701656", "F10701657", "F10701666", "F10701668", "F10711305", "F10762781", "F10762967", "F10763052", "F10763054", "F10763055", "F10881720", "F10881721", "F10881722", "F10300269", "F10300558", "F10230198", "F10230199", "F10230200", "F10701132", "F10701190", "F10701247", "F10701260", "F10701337", "F10701338", "F10701676", "F10701678", "F10701682", "F10701683", "F10762942", "F10870595", "F10330020", "F10330021", "F10330022", "F10330023", "F10762724", "F10300121", "F10300125", "F10300126", "F10400118", "F10500082", "F10550126", "F10550127", "F10670045", "F10500154", "F10500156", "F10500147", "F10500027", "F10500046", "F10711603", "F10711604", "F10762957", "F10762914", "F10500012", "F10700369", "F10690418", "F10881577", "F10230007", "F10300067", "F10450438", "F10500139", "F10590228", "F10760977", "F10451016", "F10451017", "F10762577", "F10763128", "F10500121", "F10500036", "F10700718", "F10700721", "F10700725", "F10700839", "F10700840", "F10700841", "F10710600", "F10710603", "F10711492", "F10711494", "F10711495", "F10762462", "F10762473", "F10762984", "F10451206", "F10451207", "F10630173", "F10630174", "F10701289", "F10701290", "F10701334", "F10701716", "F10701717", "F10701718", "F10701731", "F10711599", "F10762597", "F10763044", "F10881292", "F10290290", "F10010049", "F10690465", "F10300064", "F10700372", "F10700380", "F10690085", "F10711589", "F10711590", "F10711592", "F10762994", "F10763024", "F10870563", "F10870613", "F10710751", "F10711104", "F10711108", "F10762068", "F10790998", "F10290276", "F10290292", "F10300156", "F10550082", "F10550083", "F10590013", "F10670064", "F10850242", "F10590309", "F10500128", "F10881180", "F10400107", "F10881293", "F10881385", "F10500028", "F10761929", "F10300053", "F10590268", "F10761846", "F10690300", "F10711564", "F10762841", "F10690459", "F10850246", "F10450454", "F10450678", "F10500019", "F10500021", "F10500022", "F10500024", "F10500025", "F10550081", "F10670040", "F10670041", "F10670042", "F10451081", "F10451149", "F10451150", "F10763045", "F10881582", "F10700554", "F10500081", "F10701265", "F10701266", "F10711575", "F10711576", "F10711577", "F10711579", "F10711581", "F10711582", "F10711583", "F10711584", "F10711585", "F10711636", "F10762682", "F10762683", "F10762685", "F10762938", "F10763019", "F10763020", "F10763021", "F10763051", "F10763090", "F10763091", "F10763092", "F10870683", "F10500026", "F10700177", "F10700178", "F10700182", "F10700897", "F10710620", "F10710750", "F10711468", "F10711524", "F10711530", "F10761732", "F10762046", "F10762050", "F10762826", "F10762986", "F10762988", "F10762989", "F10762990", "F10880951", "F10850243", "F10850244", "F10850245", "F10881583", "F10881520", "F10260030", "F10670059", "F10670060", "F10670061", "F10330054", "F10330050", "F10300063", "F10220057", "F10230019", "F10230059", "F10230062", "F10230064", "F10230188", "F10230189", "F10590277", "F10761164", "F10880604", "F10881586", "F10881587", "F10700400", "F10761239", "F10761436", "F10762714", "F10762715", "F10762977", "F10763012", "F10763013", "F10763014", "F10230206", "F10711571", "F10711572", "F10762791", "F10762794", "F10762795", "F10762796", "F10762797", "F10762798", "F10762799", "F10762801", "F10762853", "F10762854", "F10762855", "F10762856", "F10762857", "F10762858", "F10762859", "F10762860", "F10762861", "F10762862", "F10762863", "F10870570", "F10870688", "F10290288", "F10290291", "F10500102", "F10500103", "F10500104", "F10670037", "F10670038", "F10670039", "F10670043", "F10690398", "F10690447", "F10690472", "F10762890", "F10500124", "F10630171", "F10630172", "F10230020", "F10230025", "F10230026", "F10881078", "F10881320", "F10700429", "F10230182", "F10230185", "F10762594", "F10850622", "F10881566", "F10881567", "F10500083", "F10500011", "F10500079", "F10880442", "F10500086", "F10881589", "F10711570", "F10711618", "F10711619", "F10711620", "F10711621", "F10711623", "F10711574", "F10880379", "F10290356", "F10500140", "F10500161", "F10290272", "F10300066", "F10500035", "F10590012", "F10670036", "F10690435", "F10762913", "F10763087", "F10763088", "F10763089", "F10763093", "F10763094", "F10763095", "F10763096", "F10763097", "F10763098", "F10760685", "F10350246", "F10701267", "F10701268", "F10701269", "F10701270", "F10701271", "F10701272", "F10701650", "F10701651", "F10762580", "F10762587", "F10762602", "F10762603", "F10762776", "F10762937", "F10763016", "F10763049", "F10763050", "F10763058", "F10763130", "F10870684", "F10881287", "F10881300", "F10881728", "F10761355", "F10762971", "F10762972", "F10762978", "F10850466", "F10850471", "F10881234", "F10881279", "F10880782", "F10762576", "F10881591", "F10881593", "F10850015", "F10850452", "F10881556", "F10881184", "F10881594", "F10881595", "F10881596", "F10850598", "F10700895", "F10710677", "F10850499", "F10880999", "F10881040", "F10700352", "F10290110", "F10290204", "F10290261", "F10690455", "F10690456", "F10690458", "F10330047", "F10330048", "F10711551", "F10881386", "F10881499", "F10690375", "F10290239", "F10880436", "F10881704", "F10881402", "F10711622", "F10330012", "F10640480", "F10640481", "F10700894", "F10711103", "F10762280", "F10762723", "F10230191", "F10230192", "F10230193", "F10230194", "F10230202", "F10230204", "F10630159", "F10701276", "F10711272", "F10762589", "F10762619", "F10762620", "F10762622", "F10762629", "F10762674", "F10762765", "F10762766", "F10762767", "F10762768", "F10762947", "F10762948", "F10762949", "F10763068", "F10763069", "F10763070", "F10763075", "F10763076", "F10870692", "F10881318", "F10881365", "F10881555", "F10881727", "F10850596", "F10762582", "F10762583", "F10762584", "F10763015", "F10290293", "F10690383", "F10690391", "F10870474", "F10881277", "F10881311", "F10850594", "F10850595", "F10330045", "F10630164", "F10881382", "F10881503", "F10881565", "F10290057", "F10880695", "F10881159", "F10761960", "F10880780", "F10690466", "F10850593", "F10320219", "F10850306", "F10880866", "F10880972", "F10881052", "F10881716", "F10881305", "F10881306", "F10690407", "F10881295", "F10300065", "F10690086", "F10881602", "F10881179", "F10881610", "F10850307", "F10881067", "F10881068", "F10330046", "F10870691", "F10881379", "F10590010", "F10850592", "F10690460", "F10880833", "F10881369", "F10881058", "F10881060", "F10880091", "F10880909", "F10850263", "F10850496", "F10850590", "F10711513", "F10762613", "F10762614", "F10762616", "F10762617", "F10762618", "F10762783", "F10762784", "F10762789", "F10762804", "F10762805", "F10762806", "F10762807", "F10762808", "F10881065", "F10762623", "F10762624", "F10762625", "F10762626", "F10762670", "F10762671", "F10762672", "F10762673", "F10762747", "F10762748", "F10762749", "F10762750", "F10762751", "F10762752", "F10762753", "F10762754", "F10762755", "F10762756", "F10762757", "F10762758", "F10762762", "F10762763", "F10762764", "F10762769", "F10762770", "F10762865", "F10762866", "F10762867", "F10762921", "F10762922", "F10762923", "F10762924", "F10762925", "F10762926", "F10762927", "F10762928", "F10762929", "F10763001", "F10763002", "F10763003", "F10763004", "F10880967", "F10881493", "F10330044", "F10690487", "F10762945", "F10762946", "F10250191", "F10290074", "F10290203", "F10290305", "F10590102", "F10690396", "F10690436", "F10690441", "F10690444", "F10760264", "F10760335", "F10761729", "F10761731", "F10880324", "F10880772", "F10290313", "F10290337", "F10881614", "F10880199", "F10881177", "F10880802", "F10850588", "F10850589", "F10230183", "F10451228", "F10451229", "F10451230", "F10451231", "F10451232", "F10451233", "F10451234", "F10451235", "F10451236", "F10451237", "F10451238", "F10701273", "F10762939", "F10763043", "F10763048", "F10763053", "F10763100", "F10763101", "F10763102", "F10850615", "F10870685", "F10870686", "F10881039", "F10881459", "F10881460", "F10300046", "F10760288", "F10761442", "F10762630", "F10762631", "F10762632", "F10762633", "F10762634", "F10762635", "F10762636", "F10762637", "F10762638", "F10762639", "F10762676", "F10762677", "F10762680", "F10762681", "F10762906", "F10762907", "F10762908", "F10762909", "F10762911", "F10762912", "F10763009", "F10763010", "F10763011", "F10850007", "F10850318", "F10870007", "F10880997", "F10881034", "F10881615", "F10690084", "F10690461", "F10690070", "F10850587", "F10850586", "F10850585", "F10711628", "F10711629", "F10711630", "F10290235", "F10290263", "F10290273", "F10300054", "F10762900", "F10762901", "F10762902", "F10762903", "F10762904", "F10762905", "F10763067", "F10763071", "F10763072", "F10763073", "F10763074", "F10881445", "F10881559", "F10881299", "F10290274", "F10290289", "F10590085", "F10590086", "F10590236", "F10690449", "F10690450", "F10762167", "F10762168", "F10880788", "F10290202", "F10880824", "F10881176", "F10881392", "F10850577", "F10850578", "F10850579", "F10850580", "F10850581", "F10850582", "F10850583", "F10850584", "F10850575", "F10290237", "F10290238", "F10850005", "F10880863", "F10880939", "F10630163", "F10762813", "F10881038", "F10881315", "F10881370", "F10881552", "F10850495", "F10870177", "F10870178", "F10880181", "F10850574", "F10850573", "F10881405", "F10881620", "F10630154", "F10630156", "F10762837", "F10850474", "F10881323", "F10881364", "F10881368", "F10881535", "F10881537", "F10881553", "F10881561", "F10881562", "F10870158", "F10881000", "F10881055", "F10881069", "F10290184", "F10290185", "F10290186", "F10590080", "F10761728", "F10762166", "F10880176", "F10881286", "F10881288", "F10881414", "F10850572", "F10870435", "F10870159", "F10850384", "F10880397", "F10850487", "F10850488", "F10881403", "F10881404", "F10880438", "F10230131", "F10300055", "F10420002", "F10630074", "F10711071", "F10880943", "F10711624", "F10711625", "F10711626", "F10711627", "F10701278", "F10762812", "F10762814", "F10762930", "F10762932", "F10762933", "F10762934", "F10762935", "F10763064", "F10763065", "F10763077", "F10763078", "F10763079", "F10870687", "F10881366", "F10881494", "F10881574", "F10880378", "F10850565", "F10330041", "F10330042", "F10762842", "F10300560", "F10590011", "F10590104", "F10590153", "F10590154", "F10761727", "F10880116", "F10881278", "F10880220", "F10880090", "F10880800", "F10880908", "F10881393", "F10881411", "F10790996", "F10790997", "F10850475", "F10881324", "F10881527", "F10690334", "F10880174", "F10880765", "F10870133", "F10870134", "F10860091", "F10880183", "F10850564", "F10880028", "F10850563", "F10630158", "F10630161", "F10881313", "F10881319", "F10881441", "F10881473", "F10881568", "F10880003", "F10850562", "F10590088", "F10690438", "F10690440", "F10690443", "F10880321", "F10880376", "F10880643", "F10881283", "F10881284", "F10881312", "F10880804", "F10881413", "F10880831", "F10300140", "F10630081", "F10880981", "F10881005", "F10230181", "F10230184", "F10230187", "F10701274", "F10701279", "F10763062", "F10763063", "F10881004", "F10881367", "F10881448", "F10881449", "F10881450", "F10881549", "F10881550", "F10880701", "F10880773", "F10881289", "F10881628", "F10850560", "F10881412", "F10880766", "F10850559", "F10850394", "F10881183", "F10630165", "F10881440", "F10881544", "F10230045", "F10230047", "F10230051", "F10230055", "F10230070", "F10630077", "F10630079", "F10850453", "F10880937", "F10880944", "F10880963", "F10880964", "F10880976", "F10300277", "F10590151", "F10590152", "F10880322", "F10850549", "F10850550", "F10850551", "F10850552", "F10850553", "F10850554", "F10850555", "F10850556", "F10880164", "F10881630", "F10850485", "F10630148", "F10881182", "F10880320", "F10881415", "F10850397", "F10850401", "F10870110", "F10870111", "F10490000", "F10850548", "F10881056", "F10762641", "F10762642", "F10762643", "F10762645", "F10762646", "F10762647", "F10762654", "F10762656", "F10762657", "F10762660", "F10762663", "F10762741", "F10762742", "F10762743", "F10763061", "F10881548", "F10881557", "F10881301", "F10881302", "F10881185", "F10280171", "F10763060", "F10881290", "F10870360", "F10880461", "F10850303", "F10881631", "F10881181", "F10850547", "F10880319", "F10850546", "F10881174", "F10881633", "F10630153", "F10630155", "F10763103", "F10763104", "F10763105", "F10763106", "F10763108", "F10881314", "F10881432", "F10881451", "F10881452", "F10881453", "F10881558", "F10040022", "F10500088", "F10630061", "F10690077", "F10690152", "F10711070", "F10880859", "F10880946", "F10880947", "F10881057", "F10881074", "F10880498", "F10880778", "F10880842", "F10850538", "F10850539", "F10850540", "F10850541", "F10850542", "F10850544", "F10850545", "F10881472", "F10881634", "F10850537", "F10850411", "F10850412", "F10850415", "F10850416", "F10870215", "F10870216", "F10870217", "F10870218", "F10870219", "F10870220", "F10850479", "F10880593", "F10850529", "F10850530", "F10850531", "F10850532", "F10850533", "F10850534", "F10850535", "F10850536", "F10880221", "F10850528", "F10880169", "F10880823", "F10880219", "F10880825", "F10881437", "F10630058", "F10630059", "F10850340", "F10880864", "F10880865", "F10881011", "F10881036", "F10880484", "F10690442", "F10850158", "F10870287", "F10870288", "F10870340", "F10880179", "F10880781", "F10880807", "F10870229", "F10880792", "F10880821", "F10630152", "F10880001", "F10880168", "F10860098", "F10850526", "F10880468", "F10881409", "F10880983", "F10881003", "F10881010", "F10881019", "F10630157", "F10630160", "F10881430", "F10881455", "F10230074", "F10230076", "F10230077", "F10230078", "F10230096", "F10630147", "F10880171", "F10880326", "F10881245", "F10881275", "F10850277", "F10850525", "F10880817", "F10880832", "F10880419", "F10850420", "F10880422", "F10630151", "F10870500", "F10880812", "F10881173", "F10850524", "F10850523", "F10881400", "F10881420", "F10881636", "F10630166", "F10630167", "F10881378", "F10881491", "F10300051", "F10630078", "F10850312", "F10880941", "F10880984", "F10881015", "F10881016", "F10881274", "F10881291", "F10881296", "F10881297", "F10881638", "F10870496", "F10870497", "F10881533", "F10500118", "F10690486", "F10881264", "F10850302", "F10850521", "F10850522", "F10880054", "F10880327", "F10880337", "F10880571", "F10850513", "F10850514", "F10850515", "F10850516", "F10850517", "F10850518", "F10850519", "F10850520", "F10630145", "F10880415", "F10880416", "F10850512", "F10880165", "F10880826", "F10850511", "F10881172", "F10881406", "F10500090", "F10880670", "F10881020", "F10881085", "F10881175", "F10630168", "F10630169", "F10881438", "F10881508", "F10881511", "F10881532", "F10850425", "F10850426", "F10850431", "F10870094", "F10870095", "F10870097", "F10870098", "F10870099", "F10870100", "F10870101", "F10870102", "F10881265", "F10500162", "F10040038", "F10850510", "F10880779", "F10881232", "F10880014", "F10880560", "F10880895", "F10850446", "F10880290", "F10860097", "F10850509", "F10881408", "F10881410", "F10880819", "F10881417", "F10881641", "F10690451", "F10880664", "F10880818", "F10850508", "F10881166", "F10880785", "F10881642", "F10881643", "F10880667", "F10880668", "F10850507", "F10881644", "F10881421", "F10880211", "F10880229", "F10850506", "F10850278", "F10690142", "F10880338", "F10881017", "F10881018", "F10881021", "F10881427", "F10881429", "F10881480", "F10881481", "F10881486", "F10881490", "F10881496", "F10881646", "F10630150", "F10880163", "F10880170", "F10880764", "F10881246", "F10881647", "F10880911", "F10880391", "F10880403", "F10850270", "F10850505", "F10850504", "F10881387", "F10881389", "F10880671", "F10881650", "F10881401", "F10881263", "F10850503", "F10880897", "F10881653", "F10880570", "F10881482", "F10881485", "F10881489", "F10630144", "F10690140", "F10880844", "F10880936", "F10881045", "F10881654", "F10881655", "F10881656", "F10881657", "F10881658", "F10881659", "F10881660", "F10881661", "F10881662", "F10881663", "F10881664", "F10881665", "F10881666", "F10881667", "F10881668", "F10860053", "F10850502", "F10880587", "F10881397", "F10850274", "F10881391", "F10881416", "F10881471", "F10880209", "F10881396", "F10880204", "F10881673", "F10880205", "F10881390", "F10690453", "F10870491", "F10881674", "F10881675", "F10881699", "F10881703", "F10880745", "F10880746", "F10880748", "F10881676", "F10881677", "F10881418", "F10881678", "F10881388", "F10881679", "F10850213", "F10881680", "F10881681", "F10850606", "F10850607", "F10850608", "F10880586", "F10880854", "F10850609", "F10881484", "F10881501", "F10881502", "F10881541", "F10881542", "F10881683", "F10881684", "F10881687", "F10881398", "F10881419", "F10881688", "F10880504", "F10850501", "F10881689", "F10881690", "F10850500", "F10880837", "F10850603", "F10850604", "F10850605", "F10880566", "F10881692", "F10881693", "F10881694", "F10880503", "F10881573", "F10881696", "F10881572", "F10850599", "F10850600", "F10850601", "F10850602", "F10881571", "F10881570", "F10881569", "F10880502"];
        foreach ($list as $code) {
            $images = array_merge(glob($this->pathToImages . $code . '*.jpg'), glob($this->pathToImages . $code. '*.png'), glob($this->pathToImages . $code. '*.jpeg'), glob($this->pathToImages . $code. '*.webp'), glob($this->pathToImages . $code. '*.jfif'));
            if (count($images) < 1) {
                echo $code.";\n";
            }
        }
    }
}
