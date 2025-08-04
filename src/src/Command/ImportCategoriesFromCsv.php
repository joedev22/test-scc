<?php

namespace App\Command;

use App\Entity\Taxonomy\Taxon;
use MonsieurBiz\SyliusMenuPlugin\Entity\Menu;
use MonsieurBiz\SyliusMenuPlugin\Entity\MenuItem;
use MonsieurBiz\SyliusMenuPlugin\Entity\MenuItemInterface;
use MonsieurBiz\SyliusMenuPlugin\Factory\MenuItemFactoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuItemRepositoryInterface;
use MonsieurBiz\SyliusMenuPlugin\Repository\MenuRepositoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\Console\Input\InputOption;

class ImportCategoriesFromCsv extends Command
{
    protected static $defaultName = 'import:csv-categories';

    private $taxonFactory;
    private $taxonRepository;
    private $validator;
    private $numberOfCategories=0;
    private $menuItemFactory;
    private $menuItemRepository;
    private $menuRepository;

    public function __construct(
        FactoryInterface $taxonFactory,
        ValidatorInterface $validator,
        RepositoryInterface $taxonRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        MenuItemFactoryInterface $menuItemFactory,
        MenuItemRepositoryInterface $menuItemRepository,
        MenuRepositoryInterface $menuRepository,
    ) {
        $this->taxonFactory = $taxonFactory;
        $this->validator = $validator;
        $this->taxonRepository = $taxonRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->menuItemFactory = $menuItemFactory;
        $this->menuItemRepository = $menuItemRepository;
        $this->menuRepository = $menuRepository;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Add categories from CSV file')
            ->setHelp('This command adds categories to Sylius from a CSV file.')
            ->addArgument('csvFile', InputArgument::REQUIRED, 'The path to the CSV file containing the categories.')
            ->addOption('delete', 'd', InputOption::VALUE_NONE, 'Delete existing categories')
            ->addOption('menu', 'm', InputOption::VALUE_NONE, 'Import menu')
            ->addOption('category', 'c', InputOption::VALUE_NONE, 'Import categories')
            ->addOption('fix-menu', 'f', InputOption::VALUE_NONE, 'Fix menu')
            ->addOption('fix-categories', 'z', InputOption::VALUE_NONE, 'Fix categories');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        if ($input->getOption('fix-menu')) {
            /** @var Menu $menu */
            $menu = $this->menuRepository->findOneBy(['code' => 'MAINFNAC']);

            /** @var MenuItem $menuItem */
            foreach ($menu->getItems() as $menuItem) {
                $taxon = $this->taxonRepository->findOneBy(['code' => $menuItem->getCode()]);
                if ($taxon instanceof Taxon){
                    $output->writeln($menuItem->getCode()." : ".$menuItem->getLabel()." : ".$menuItem->getUrl()." <--> ".$taxon->getSlug());
                }
            }
            return Command::SUCCESS;
        }

        $deleteCategories = $input->getOption('delete');
        if ($deleteCategories) {
            $this->deleteAllCategories($input, $output);
        }
        $csvFile = $input->getArgument('csvFile');
        $categories = $this->readCategoriesFromCsv($csvFile);

        foreach ($categories as $category) {
            $this->addCategory($category, $input, $output);
        }

        $output->writeln('<info>'.$this->numberOfCategories.' Categories have been added successfully.</info>');
        return Command::SUCCESS;
    }

    private function readCategoriesFromCsv($csvFile)
    {
        $categories = [];

        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ';')) !== false) {
                // Extract the category information from the corresponding columns
                $parentCategoryCode = $data[0];
                $parentCategoryName = $data[1];
                $subCategory1Code = $data[0].$data[4];
                $subCategory1Name = $data[5];
                $subCategory2Code = $data[0].$data[4].$data[8];
                $subCategory2Name = $data[9];
                $subCategory3Code = $data[0].$data[4].$data[8].$data[12];
                $subCategory3Name = $data[13];
                $parentCategorySlug = strtoupper($data[3]) == "X" ? $data[1] : $data[1];
                $subCategory1Slug = strtoupper($data[7]) == "X" ? $data[5] : $data[5];
                $subCategory2Slug = strtoupper($data[11]) == "X" ? $data[9] : $data[9];
                $subCategory3Slug = strtoupper($data[15]) == "X" ? $data[13] : $data[13];

                $parentMenuItem = strtoupper($data[3]) == "X" ? $data[2] : 'NA';
                $subMenuItem1 = strtoupper($data[7]) == "X" ? $data[6] : 'NA';
                $subMenuItem2 = strtoupper($data[11]) == "X" ? $data[10] : 'NA';
                $subMenuItem3 = strtoupper($data[15]) == "X" ? $data[14] : 'NA';

                // Create the category names hierarchy
                $category = [
                    $parentCategoryCode,
                    $parentCategoryName,
                    $subCategory1Code,
                    $subCategory1Name,
                    $subCategory2Code,
                    $subCategory2Name,
                    $subCategory3Code,
                    $subCategory3Name,
                    $parentCategorySlug,
                    $subCategory1Slug,
                    $subCategory2Slug,
                    $subCategory3Slug,
                    $parentMenuItem,
                    $subMenuItem1,
                    $subMenuItem2,
                    $subMenuItem3,
                ];

                // Add the category names to the array
                $categories[] = $category;
            }

            fclose($handle);
        }

        return $categories;
    }

    private function addCategory($categories, $input, $output)
    {
        $parentCategory = null;
        $parentMenu = null;
        $categoryCodes= [
            $categories[0],
            $categories[2],
            $categories[4],
            $categories[6],
        ];
        $categoryNames= [
            $categories[1],
            $categories[3],
            $categories[5],
            $categories[7],
        ];

        $categorySlugs = [
            $categories[8],
            $categories[9],
            $categories[10],
            $categories[11],
        ];

        $menuItems = [
            $categories[12],
            $categories[13],
            $categories[14],
            $categories[15],
        ];

        //$taxons = $this->taxonRepository->findAll();

        if ($input->getOption('menu')){
            $slug = '';
            foreach ($categoryCodes as $index => $categoryCode) {

                if ($menuItems[$index] == 'NA') {
                    continue;
                }

                $menu = $this->menuRepository->findOneBy(['code' => 'TEST']);
                $categorySlugs[$index] = str_replace(['<', '>'], ['INF', 'SUP'], $categorySlugs[$index]);
                if (in_array(trim($categorySlugs[$index]), ['CODE LIBRE', 'NON UTILISE', 'NON UTILISEE', 'N U', 'VIDE'])) {
                    $slug .=  $this->slugger->slug(trim($categorySlugs[$index])).rand(10, 1000).'/';
                }else {
                    $slug .= $this->slugger->slug($categorySlugs[$index]).'/';
                }


                if (!$menu) {
                    dump('Missing Menu');
                    return;
                }

                $menuItem = $this->menuItemRepository->findOneBy(['code' => $categoryCode, 'menu' => $menu]);

                if (!$menuItem instanceof MenuItem) {
                    $output->writeln('Creating Menu '.$menuItems[$index]);
                    $menuItem = $this->menuItemFactory->createNew();
                    $menuItem->setMenu($menu);
                    $menuItem->setCode($categoryCode);

                    if ($index != 0) {
                        $menuItem->setParent($parentMenu);
                    }


                    $menuItem->setCurrentLocale('fr_FR');
                    $menuItem->setFallbackLocale('fr_FR');
                    $translationMenuItem = $menuItem->getTranslation('fr_FR');
                    $translationMenuItem->setLabel($menuItems[$index]);
                    $translationMenuItem->setUrl('/categories/'.trim($slug, '/'));

                    $menuItem->setCurrentLocale('en_US');
                    $menuItem->setFallbackLocale('en_US');
                    $translationMenuItem = $menuItem->getTranslation('en_US');
                    $translationMenuItem->setLabel($menuItems[$index]);
                    $translationMenuItem->setUrl('/categories/'.trim($slug, '/'));

                    $output->writeln('Saving Menu '.$menuItems[$index]);
                    $this->entityManager->persist($menuItem);
                    $this->entityManager->persist($translationMenuItem);
                    $this->entityManager->flush();
                    $output->writeln('Saved Menu '.$menuItems[$index]);

                }
                $parentMenu = $menuItem;
                $output->writeln("Menu done. ".$menuItems[$index]);
            }


            return;
        }

        if ($input->getOption('fix-categories')) {
            foreach ($categoryCodes as $index => $categoryCode) {
                $category = $this->taxonRepository->findOneBy(['code' => $categoryCode]);
                if ($category instanceof Taxon) {
                    $translation = $category->getTranslation('fr_FR');
                    $translation->setName($menuItems[$index]);
                    $translation = $category->getTranslation('en_US');
                    $translation->setName($menuItems[$index]);
                }
                $this->entityManager->flush();
            }
            return;
        }

        if ($input->getOption('category')) {
            $slug = '';

            foreach ($categoryCodes as $index => $categoryCode) {

                $category = $this->taxonRepository->findOneBy(['code' => $categoryCode]);
                $categorySlugs[$index] = str_replace(['<', '>'], ['INF', 'SUP'], $categorySlugs[$index]);
                if (in_array(trim($categorySlugs[$index]), ['CODE LIBRE', 'NON UTILISE', 'NON UTILISEE', 'N U', 'VIDE'])) {
                    $slug .=  $this->slugger->slug(trim($categorySlugs[$index])).rand(10, 1000).'/';
                }else {
                    $slug .= $this->slugger->slug($categorySlugs[$index]).'/';
                }



                if (!$category) {
                    $category = $this->taxonFactory->createNew();

                    $category->setCode($categoryCode);
                    $category->setName($categoryNames[$index]);
                    // Generate the slug based on the category name
                    //$slug = $this->slugger->slug($category)->lower();
                    // Concatenate a random 4-digit number to the slug
                    //$randomNumber = mt_rand(0000, 9999);
                    //$slug .= '-' . $randomNumber;

                    $category->setSlug(trim($slug, '/'));
                    if($index!=0){
                        $category->setParent($parentCategory);
                    }
                    $errors = $this->validator->validate($category);

                    if (count($errors) === 0) {
                        // Persist the new category to Sylius
                        $this->entityManager->persist($category);
                        $this->numberOfCategories++;
                        $category->setCurrentLocale('fr_FR');
                        $category->setFallbackLocale('fr_FR');



                        // Create translation for 'fr_FR' locale
                        $translation = $category->getTranslation('fr_FR');
                        $translation->setName($categoryNames[$index]);
                        $translation->setSlug(trim($slug, '/'));

                        dump($categoryNames[$index]);
                        dump($slug);
                    } else {
                        return;
                    }

                }
                $parentCategory = $category;

                $this->entityManager->flush();
            }
        }


    }

    protected function deleteAllCategories(InputInterface $input, OutputInterface $output)
    {
        // Fetch all taxon IDs
        $taxonRepository = $this->entityManager->getRepository(TaxonInterface::class);
        $taxonIds = $taxonRepository->createQueryBuilder('t')
            ->select('t.id')
            ->getQuery()
            ->getResult();

        // Remove taxons in batches
        $batchSize = 100;
        $totalDeleted = 0;

        while (!empty($taxonIds)) {
            $batchIds = array_splice($taxonIds, 0, $batchSize);

            $this->entityManager->createQueryBuilder()
                ->delete(TaxonInterface::class, 't')
                ->where('t.id IN (:ids)')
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
        $output->writeln(sprintf('All %d categories have been deleted.', $totalDeleted));

        return Command::SUCCESS;
    }

    public static function slugify($text, string $divider = '-')
    {
        // replace non letter or digits by divider
        $text = preg_replace('~[^\pL\d]+~u', $divider, $text);

        // transliterate
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);

        // remove unwanted characters
        $text = preg_replace('~[^-\w]+~', '', $text);

        // trim
        $text = trim($text, $divider);

        // remove duplicate divider
        $text = preg_replace('~-+~', $divider, $text);

        // lowercase
        $text = strtolower($text);

        if (empty($text)) {
            return 'n-a';
        }

        return $text;
    }
}
