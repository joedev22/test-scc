<?php


namespace App\Command;

use App\Entity\Customer\Customer;
use App\Entity\Customer\CustomerErpError;
use App\Service\ErpIntegrationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

ini_set("default_socket_timeout", 1000);

class setNoToCustomer extends Command
{
    protected static $defaultName = 'set:no:to:customer';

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
            ->setDescription('Set the No of Customer from Erp.')
            ->setHelp('This command Set the No of Customer from Erp in Sylius.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {


        $totalUpdated =0;

        $customerErpErrorRepository = $this->entityManager->getRepository(CustomerErpError::class);
        $customers = $customerErpErrorRepository->findAll();
        $customerRepository = $this->entityManager->getRepository(Customer::class);

        foreach ($customers as $customer){
            $customerData=$this->prepareCustomerData($customer);
            $customerNo=(string)$this->erpIntegrationService->sendCustomerToErp($customerData);
            if(substr($customerNo, 0, 3) === 'CLT'){
                $syliusCustomer=$customerRepository->findOneBy(['id' => $customer->getCustomer()->getId()]);
                $syliusCustomer->setCustomerNoErp($customerNo);
                $this->entityManager->persist($syliusCustomer);
                $this->entityManager->remove($customer);
                $totalUpdated++;
            }
        }
        $this->entityManager->flush();


        $output->writeln("<info>{$totalUpdated} customers has been updated successfully.</info>");

        return Command::SUCCESS;
    }
    private function prepareCustomerData(CustomerErpError $customer)
    {
        // Format and extract relevant order data
        return [
            'customerNo' => '',
            'customerName' => $customer->getCustomerName(),
            'address' => $customer->getAddress(),
            'phone' => $customer->getPhone(),
            'email' => $customer->getEmail(),
            'company' => $customer->getCompany(),
        ];
    }
}
