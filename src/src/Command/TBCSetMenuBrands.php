<?php

namespace App\Command;

use App\Entity\Product\Product;
use Doctrine\ORM\EntityManagerInterface;
use MonsieurBiz\SyliusMenuPlugin\Entity\MenuItem;
use MonsieurBiz\SyliusMenuPlugin\Factory\MenuItemFactoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuItemRepositoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuRepositoryInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCSetMenuBrands extends Command
{
    protected static $defaultName = 'tbc:set:menu-brands';

    public function __construct(
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        RepositoryInterface $taxonRepository,
        MenuRepositoryInterface $menuRepository,
        MenuItemRepositoryInterface $menuItemRepository,
        MenuItemFactoryInterface $menuItemFactory,
    ) {
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->taxonRepository = $taxonRepository;
        $this->menuRepository = $menuRepository;
        $this->menuItemRepository = $menuItemRepository;
        $this->menuItemFactory = $menuItemFactory;


        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import brands to menu from taxons')
            ->setHelp('This command import brands to menu from taxons.')
            ->addArgument('numberOfBrands', InputArgument::REQUIRED, 'Number of brands to add in the menu.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $this->removeAllBrandsFromMenu($output);
        $parentTaxons = $this->taxonRepository->findBy(['parent' => null, 'code' => 'brands']);
        $childTaxons = $this->taxonRepository->findBy(['parent' => $parentTaxons]);
        $numbersOfProductsInBrands = [];
        foreach ($childTaxons as $childTaxon) {
            $numbersOfProductsInBrands[$childTaxon->getCode()] = $this->entityManager->getRepository(Product::class)->countByTaxonAndEnabled($childTaxon);
        }
        arsort($numbersOfProductsInBrands);
        $numberOfBrandsToAddInMenu = 24;
        $numberOfBrandsToAddInMenu = $input->getArgument('numberOfBrands');
        $numberOfBrandsTaxonToAddInMenu = 1;
        $childTaxons = [];
        foreach( $numbersOfProductsInBrands as $brandTaxonCodeToAdd => $numberOfProductsInBrands) {
            $childTaxons[] = $this->taxonRepository->findOneBy(['code' => $brandTaxonCodeToAdd]);
            $numberOfBrandsTaxonToAddInMenu++;
            if($numberOfBrandsTaxonToAddInMenu > $numberOfBrandsToAddInMenu){
                break;
            }
        }
        $this->setTaxonsToMenu($parentTaxons, $output);
        $this->setTaxonsToMenu($childTaxons, $output);

        return Command::SUCCESS;
    }

    private function removeAllBrandsFromMenu($output)
    {
        $menu = $this->menuRepository->findOneBy(['code' => 'MAINTBC']);
        foreach ($menu->getItems() as $menuItem) {
            if ( $menuItem->getParent() && $menuItem->getParent()->getCode() === 'brands') {
            $this->entityManager->remove($menuItem);
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Menu items was removed.</info>');
    }

    private function setTaxonsToMenu($taxons, $output) {
        $menu = $this->menuRepository->findOneBy(['code' => 'MAINTBC']);

        foreach ($taxons as $taxon) {
            $menuItem = $this->menuItemRepository->findOneBy(['code' => $taxon->getCode(), 'menu' => $menu]);

            if( null !== $taxon->getParent()) {
                $parentMenuItem = $this->menuItemRepository->findOneBy(['code' => $taxon->getParent()->getCode(), 'menu' => $menu]);
            }

            if (!$menuItem instanceof MenuItem) {
                $output->writeln('Creating Menu '.strtoupper($taxon->getCode()));
                $menuItem = $this->menuItemFactory->createNew();
                $menuItem->setMenu($menu);
                $menuItem->setCode($taxon->getCode());

                if( null !== $taxon->getParent()) {
                    $menuItem->setParent($parentMenuItem);
                }
                $menuItem->setCurrentLocale('fr_FR');
                $menuItem->setFallbackLocale('fr_FR');
                $translationMenuItem = $menuItem->getTranslation('fr_FR');
                $translationMenuItem->setLabel($taxon->getName());
                $translationMenuItem->setUrl('/categories/'.strtolower($taxon->getSlug()));

                $menuItem->setCurrentLocale('en_US');
                $menuItem->setFallbackLocale('en_US');
                $translationMenuItem = $menuItem->getTranslation('en_US');
                $translationMenuItem->setLabel($taxon->getName());
                $translationMenuItem->setUrl('/categories/'.strtolower($taxon->getSlug()));

                $output->writeln('Saving Menu '.strtoupper($taxon->getName()));
                $this->entityManager->persist($menuItem);
                $this->entityManager->persist($translationMenuItem);
                $this->entityManager->flush();
                $output->writeln('Saved Menu '.strtoupper($taxon->getName()));

            }
        }
    }

}
