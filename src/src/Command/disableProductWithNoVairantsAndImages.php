<?php


namespace App\Command;
use App\Entity\Product\Product;
use App\Entity\Product\ProductImage;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Uploader\ImageUploaderInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\HttpClient\HttpClient;

ini_set("default_socket_timeout", 1000);

class disableProductWithNoVairantsAndImages extends Command
{
    protected static $defaultName = 'disable:product-with-no-variants-and-images';

    private $entityManager;
    private $imageUploader;
    private $pathToImages = '/srv/sylius/imports/product_images/'; // Replace with the actual path to the directory containing the images
     private $apiUrl='http://41.227.23.195:8048/ServiceManageTech.svc/ProductCatalog/';

    public function __construct(
        EntityManagerInterface $entityManager,
        ImageUploaderInterface $imageUploader,
    )
    {
        $this->entityManager = $entityManager;
        $this->imageUploader = $imageUploader;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Disable products with no variants.')
            ->setHelp('This command disable products with no variants.')
            ->addOption('disable-old-products', 'd', InputOption::VALUE_NONE, 'Delete old products')
            ->addOption('export-inventory', 'k', InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {

        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $products = $productRepository->findAll();

        $totalDisabled = 0;

        if ($input->getOption('disable-old-products')) {
            // Fetch products from the API
            $apiProducts = $this->fetchProductsFromApi();
            $enabledProducts = [];

            foreach ($apiProducts as $apiProduct) {
                $enabledProducts [] = $apiProduct['No'];
            }

            $progressBar = new ProgressBar($output);
            foreach ($products as $product) {
               if (!in_array($product->getCode(), $enabledProducts)) {
                $product->setEnabled(false);
                dump($product->getCode());
                $totalDisabled++;
               }
            }
            // Persist the changes for the batch
                $this->entityManager->flush();
                $this->entityManager->clear();
            $output->writeln("<error>{$totalDisabled} products has been disabled successfully.</error>");
            return Command::SUCCESS;
        }


        foreach ($products as $product) {
            $enable = false;

            if ($input->getOption('export-inventory')) {
                if (count($product->getVariants()) < 1) {
                    continue;
                }
                echo $product->getCode().";".$product->getName().";".$product->getVariants()[0]->getOnHand()."\n";
                continue;
            }

            /** Re-check images  */

            if(!$product->hasImages()) {
                $images = array_merge(glob($this->pathToImages . $product->getCode() . '*.jpg'), glob($this->pathToImages . $product->getCode(). '*.png'), glob($this->pathToImages . $product->getCode(). '*.jpeg'), glob($this->pathToImages . $product->getCode(). '*.webp'), glob($this->pathToImages . $product->getCode(). '*.jfif'));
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
                        $enable = true;
                    }

                }else {
                    echo $product->getCode()."\n";
                    $enable = false;
                }
            } else {
                $product->setEnabled(true);
                $enable = true;
            }
            if(!$product->hasVariants()||!$product->hasImages()||(count($product->getVariants())<2)){
                $product->setEnabled(false);
                $totalDisabled++;
                $output->writeln("<error>{$product->getCode()}</error>");
            }else {
                $product->setEnabled($enable);
            }

        }

        // Persist the changes for the batch
        $this->entityManager->flush();
        $this->entityManager->clear();

        $output->writeln("<error>{$totalDisabled} products has been disabled successfully.</error>");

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
                'company' => 'fnac'
            ]),
        ]);

        if ($response->getStatusCode() === 200) {
            $content = $response->toArray();
            return $content['ProductCatalogResult'];
        }

        return [];
    }
}
