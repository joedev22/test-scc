<?php

namespace App\Command;

use App\Entity\Channel\Channel;
use App\Entity\Product\ProductTaxon;
use App\Entity\Taxonomy\Taxon;
use App\Repository\ProductRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Dotit\SyliusAuctionPlugin\Entity\Auction;
use Dotit\SyliusAuctionPlugin\Entity\Supplier;
use Dotit\SyliusAuctionPlugin\Entity\SupplierInterface;
use Dotit\SyliusAuctionPlugin\Entity\SupplierNotification;
use Dotit\SyliusAuctionPlugin\Entity\SupplierNotificationStatusInterface;
use Sylius\Component\Resource\Factory\FactoryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class TBCImportAuctions extends Command
{
    protected static $defaultName = 'tbc:import:auctions';

    public function __construct(
        FactoryInterface $taxonFactory,
        ProductRepository $productRepository,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
    ) {
        $this->productRepository = $productRepository;
        $this->entityManager = $entityManager;
        $this->slugger = $slugger;
        $this->taxonFactory = $taxonFactory;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('import auctions from a CSV file')
            ->setHelp('This command import auctions from a CSV file.')
            ->addArgument('csvFileAuctions', InputArgument::REQUIRED, 'The path to the CSV file.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $csvFileAuctions = $input->getArgument('csvFileAuctions');
        $totalAuctions = $this->getTotalAuctions($csvFileAuctions);
        $auctions = $this->readAuctionsFromCsv($csvFileAuctions, $output, $totalAuctions);
        $this->setAuctions($auctions, $output);

        return Command::SUCCESS;
    }

    private function readAuctionsFromCsv($csvFileAuctions, $output, $totalAuctions)
    {
        $auctionsCount = 0;
        $auctions = [];

        if (($handle = fopen($csvFileAuctions, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 0, ',')) !== false) {

                $productCode = $data[0];
                $auctions[$productCode]['reservePrice'] = $data[1];
                $auctions[$productCode]['startingPrice'] = $data[2];
                $auctions[$productCode]['startingDate'] = $data[3];
                $auctions[$productCode]['endingDate'] = $data[4];
                $auctions[$productCode]['supplier']=[];
                $auctions[$productCode]['supplier']['supplierName'] = $data[5];
                $auctions[$productCode]['supplier']['supplierEmail'] = $data[6];
                $auctions[$productCode]['supplier']['notified'] = false;

                $auctionsCount++;
                $output->writeln('<info> Readed from CSV : '.$auctionsCount.' / '.$totalAuctions.' auctions.</info>');
            }

            fclose($handle);
        }

        return $auctions;
    }

    private function setAuctions($auctions, $output)
    {
        $auctionCount = 0;
        foreach ($auctions as $productCode => $auctionCsv) {
            $product = $this->productRepository->findOneBy(['code' => $productCode]);
            $channel = $this->entityManager->getRepository(Channel::class)->findOneBy(['enabled' => true]);
            $auctionCode = 'auction-'.$productCode;
            $existAuction = $this->entityManager->getRepository(Auction::class)->findOneBy(['code' => $auctionCode]);
            if ($product && !$existAuction) {
                $auction = new Auction();
                $auction->setProduct($product);
                $auction->setEnabled(true);
                $auction->setStartingPrice($auctionCsv['startingPrice']*100);
                $auction->setCurrentPrice($auctionCsv['startingPrice']*100);
                $auction->setReservePrice($auctionCsv['reservePrice']*100);
                $auction->setStartingDate(DateTime::createFromFormat('d/m/y H:i', $auctionCsv['startingDate']));
                $auction->setEndingDate(DateTime::createFromFormat('d/m/y H:i', $auctionCsv['endingDate']));
                $auction->setIsDepositRequired(true);
                $auction->setDepositAmount(0);
                $auction->setMinIncreaseAmount(100);
                $auction->setNextPrice($auction->getCurrentPrice()+$auction->getMinIncreaseAmount());
                $auction->setTotalBids(0);
                $auction->setAuctionWinner(null);
                $auction->setCode($auctionCode);
                $auction->setFeatured(false);
                $auction->setTotalFollowers(0);
                $auction->addChannel($channel);
                if("" !== $auctionCsv['supplier']['supplierEmail'] && " " !== $auctionCsv['supplier']['supplierEmail']) {
                    $auctionSupplier = $this->entityManager->getRepository(SupplierInterface::class)->findOneBy(['email' => $auctionCsv['supplier']['supplierEmail']]);
                    if (null === $auctionSupplier) {
                        if(isset($newAuctionSupplierArray[$auctionCsv['supplier']['supplierEmail']])){
                            $auctionSupplier = $newAuctionSupplierArray[$auctionCsv['supplier']['supplierEmail']];
                        } else {
                            $auctionSupplier = new Supplier();
                            $newAuctionSupplierArray[$auctionCsv['supplier']['supplierEmail']] = $auctionSupplier;
                        }
                    }
                    $auctionSupplier->setName($auctionCsv['supplier']['supplierName']);
                    $auctionSupplier->setEmail($auctionCsv['supplier']['supplierEmail']);
                    $auctionSupplierNotification = new SupplierNotification();
                    $auctionSupplierNotification->setAuction($auction);
                    $auctionSupplierNotification->setSupplier($auctionSupplier);
                    $auctionSupplierNotification->setNotified(false);
                    $auctionSupplierNotification->setStatus(SupplierNotificationStatusInterface::STATUS_AWAITING);
                    $auction->setSupplierNotification($auctionSupplierNotification);
                    $this->entityManager->persist($auctionSupplier);
                    $this->entityManager->persist($auctionSupplierNotification);
                }

                $this->entityManager->persist($auction);
                $auctionCount++;
                $output->writeln('<info>Auction was added to '.$productCode.' product.</info>');
                $output->writeln('<info> Added : '.$auctionCount.' products.</info>');
            } else {
                $output->writeln('<error>'.$productCode.' product does not exist.</error>');
            }
            if( 0 === $auctionCount % 50){
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $output->writeln('<info>Auctions are added from products.</info>');
    }

    private function getTotalAuctions($csvFile)
    {
        $totalAuctions = 0;

        if (($handle = fopen($csvFile, "r")) !== false) {
            // Skip the header row
            fgetcsv($handle);

            // Count the remaining rows
            while (($data = fgetcsv($handle, 0, ',')) !== false) {
                $totalAuctions++;
            }

            fclose($handle);
        }

        return $totalAuctions;
    }

}
