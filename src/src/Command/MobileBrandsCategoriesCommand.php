<?php

namespace App\Command;

use App\Entity\Product\Product;
use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeTranslation;
use App\Entity\Product\ProductAttributeValue;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Loevgaard\SyliusBrandPlugin\Model\Brand;
use MonsieurBiz\SyliusMenuPlugin\Entity\MenuItem;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpClient\HttpClient;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use App\Entity\Product\ProductTaxon;
use Sylius\Component\Core\Model\ProductInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuRepositoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuItemRepositoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Factory\MenuItemFactoryInterface;



ini_set("default_socket_timeout", 1000);

class MobileBrandsCategoriesCommand extends Command
{
    protected static $defaultName = 'categories:mobile:brands';

    private $productRepository;
    private $entityManager;
    private $taxonRepository;
    private $productAttributeRepository;
    private $taxonFactory;
    private $menuRepository;
    private $menuItemRepository;
    private $menuItemFactory;
    private $apiUrl='http://41.227.23.195:8047/ServiceManageTech.svc/ProductCatalog/';
    public function __construct(
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        RepositoryInterface $taxonRepository,
        RepositoryInterface $productAttributeRepository,
        FactoryInterface $taxonFactory,
        MenuRepositoryInterface $menuRepository,
        MenuItemRepositoryInterface $menuItemRepository,
        MenuItemFactoryInterface $menuItemFactory,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->taxonRepository = $taxonRepository;
        $this->productAttributeRepository = $productAttributeRepository;
        $this->taxonFactory = $taxonFactory;
        $this->menuRepository = $menuRepository;
        $this->menuItemRepository = $menuItemRepository;
        $this->menuItemFactory = $menuItemFactory;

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

        $this->updateProductTaxons($products, $output);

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

    private function updateProductTaxons($products, $output)
    {
        $updatedProductsNumber=0;
        $fetchedProducts = [];



        foreach ($products as $productData) {

            if ($productData['FistLevelId'] != 1204) {
                continue;
            }

            if (in_array($productData['No'], $fetchedProducts)) {
                continue;
            }

            $continue = true;
            $brand = '';

            if (count($productData['Attributes']) > 0 ) {
                foreach ($productData['Attributes'] as $attribute) {
                    if ($attribute['AttributeName'] == 'Marque') {
                        $continue = false;
                        $brand = $attribute['AttributeValue'];
                    }
                }
            }

            if ($continue) {
                $continue;
            }

            $fetchedProducts [] =$productData['No'];
            $no = $productData['No'];
            $product = $this->productRepository->findOneBy(['code' => $no]);

            if ($product) {
                $taxonCode = 'MOBILE_'.strtoupper($brand);

                // Set the taxon for the product
                $productTaxon = $this->setTaxonToProduct($product, $taxonCode, $brand);
                $this->entityManager->persist($product);
                $this->setTaxonToMenu($brand, $output);
            }
        }
        $this->entityManager->flush();
        $output->writeln('<info>'.$updatedProductsNumber.'/'.count($products).' products taxons have been updated successfully.'.'</info>');
    }

    private function setTaxonToProduct(ProductInterface $product, string $taxonCode, string $brand)
    {
        $taxon = $this->taxonRepository->findOneBy(['code' => $taxonCode]);
        $parentTaxon = $this->taxonRepository->findOneBy(['code' => 'MOBILE_BRANDS']);
        if (!$taxon) {
            $taxon = $this->taxonFactory->createNew();

            $taxon->setCode($taxonCode);
            $taxon->setName($brand);

            $taxon->setSlug('mobile-brands/'.strtolower($brand));
            $taxon->setParent($parentTaxon);

            $this->entityManager->persist($taxon);

            $taxon->setCurrentLocale('fr_FR');
            $taxon->setFallbackLocale('fr_FR');



            // Create translation for 'fr_FR' locale
            $translation = $taxon->getTranslation('fr_FR');
            $translation->setName($brand);
            $translation->setSlug('mobile-brands/'.strtolower($brand));
            $this->entityManager->flush();
        }
        if ($taxon) {
            $productTaxon = new ProductTaxon();
            $productTaxon->setProduct($product);
            $productTaxon->setTaxon($taxon);
            $product->addProductTaxon($productTaxon);

            return $productTaxon;
        }
        return null;
    }

    private function setTaxonToMenu($brand, $output) {
        $menu = $this->menuRepository->findOneBy(['code' => 'MAINFNAC']);

        $menuItem = $this->menuItemRepository->findOneBy(['code' => strtoupper($brand), 'menu' => $menu]);
        $parentMenu = $this->menuItemRepository->findOneBy(['code' => 'MOBILE_BRANDS', 'menu' => $menu]);

        if (!$menuItem instanceof MenuItem) {
            $output->writeln('Creating Menu '.strtoupper($brand));
            $menuItem = $this->menuItemFactory->createNew();
            $menuItem->setMenu($menu);
            $menuItem->setCode(strtoupper($brand));

            $menuItem->setParent($parentMenu);

            $menuItem->setCurrentLocale('fr_FR');
            $menuItem->setFallbackLocale('fr_FR');
            $translationMenuItem = $menuItem->getTranslation('fr_FR');
            $translationMenuItem->setLabel($brand);
            $translationMenuItem->setUrl('/categories/mobile-brands/'.strtolower($brand));

            $menuItem->setCurrentLocale('en_US');
            $menuItem->setFallbackLocale('en_US');
            $translationMenuItem = $menuItem->getTranslation('en_US');
            $translationMenuItem->setLabel($brand);
            $translationMenuItem->setUrl('/categories/mobile-brands/'.strtolower($brand));

            $output->writeln('Saving Menu '.strtoupper($brand));
            $this->entityManager->persist($menuItem);
            $this->entityManager->persist($translationMenuItem);
            $this->entityManager->flush();
            $output->writeln('Saved Menu '.strtoupper($brand));

        }
    }
}
