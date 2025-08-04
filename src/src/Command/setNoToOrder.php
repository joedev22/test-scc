<?php


namespace App\Command;

use App\Entity\Order\OrderErpError;
use App\Entity\Order\Order;
use App\Service\ErpIntegrationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

ini_set("default_socket_timeout", 1000);

class setNoToOrder extends Command
{
    protected static $defaultName = 'set:no:to:order';

    private $entityManager;
    private $erpIntegrationService;

    public function __construct(
        EntityManagerInterface $entityManager,
        ErpIntegrationService $erpIntegrationService,
    )
    {
        $this->entityManager = $entityManager;
        $this->erpIntegrationService = $erpIntegrationService;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Set the No of Order from Erp.')
            ->setHelp('This command Set the No of Order from Erp in Sylius.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {


        $totalUpdated =0;

        $orderErpErrorRepository = $this->entityManager->getRepository(OrderErpError::class);
        $orders = $orderErpErrorRepository->findAll();
        $orderRepository = $this->entityManager->getRepository(Order::class);

        foreach ($orders as $order){
            $syliusOrder=$orderRepository->findOneBy(['id' => $order->getOrder()->getId()]);
            $orderData=$this->prepareOrderData($order, $syliusOrder);
            $orderNo=(string)$this->erpIntegrationService->sendOrderToErp($orderData);
            if(substr($orderNo, 0, 3) === 'BLF'){
                $syliusOrder->setOrderNoErp($orderNo);
                $this->entityManager->persist($syliusOrder);
                $this->entityManager->remove($order);
                $totalUpdated++;
            }
        }
        $this->entityManager->flush();


        $output->writeln("<info>{$totalUpdated} orders has been updated successfully.</info>");

        return Command::SUCCESS;
    }
    private function prepareOrderData(OrderErpError $order, Order $syliusOrder)
    {
        // Format and extract relevant order data
        return [
            'orderNo' => '',
            'ItemNo' => $order->getItemNo(),
            'quantity' => $order->getQuantity(),
            'customerNo' => $syliusOrder->getCustomer()->getCustomerNoErp(),
            'company' => $order->getCompany(),
        ];
    }
}
