<?php


namespace App\Service;

use App\Entity\Customer\CustomerErpError;
use App\Entity\Order\OrderErpError;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Order\OrderTransactionErpError;
use Sylius\Component\Customer\Model\CustomerInterface;
use Sylius\Component\Order\Model\OrderInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ErpIntegrationService
{
    private $httpClient;
    private $entityManager;

    public function __construct(HttpClientInterface $httpClient, EntityManagerInterface $entityManager)
    {
        $this->httpClient = HttpClient::create();
        $this->entityManager = $entityManager;
    }

    public function sendCustomerToErp(array $customerData): ?string
    {
        $customerData['company'] = 'fnac';
        $headers = [
            'Content-Type' => 'application/json',
        ];
        $erpApiUrl = 'http://41.227.23.195:8048/ServiceManageTech.svc/Customer';

        try {
            $response = $this->httpClient->request('POST', $erpApiUrl, [
                'headers' => $headers,
                'json' => $customerData,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 200) {
                $responseData = $response->toArray();

                if (isset($responseData['CustomerResult']) && is_array($responseData['CustomerResult'])) {
                    $customerNo = $responseData['CustomerResult']['CustomerNo'];
                    return $customerNo;
                }
            }
        } catch (\Exception $e) {
            return "ERROR";
        }

        return "ERROR";
    }

    public function sendOrderToErp(array $orderData): ?string
    {
        $orderData['company'] = 'fnac';
        $headers = [
            'Content-Type' => 'application/json',
        ];
        $erpApiUrl = 'http://41.227.23.195:8048/ServiceManageTech.svc/Order';

        try {
            $response = $this->httpClient->request('POST', $erpApiUrl, [
                'headers' => $headers,
                'json' => $orderData,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 200) {
                $responseData = $response->toArray();

                if (isset($responseData['OrderResult']) && is_array($responseData['OrderResult'])) {
                    $orderNo = $responseData['OrderResult']['No'];
                    return $orderNo;
                }
            }
        } catch (\Exception $e) {
            return 'ERROR';
        }

        return 'ERROR';
    }

    public function saveCustomerData(array $customerData, CustomerInterface $customer, string $customerNo)
    {
        $customerErpError = new CustomerErpError();
        $customerErpError->setCustomer($customer);
        $customerErpError->setCustomerName($customerData['customerName']);
        $customerErpError->setAddress($customerData['address']);
        $customerErpError->setEmail($customerData['email']);
        $customerErpError->setPhone($customerData['phone']);
        $customerErpError->setCompany('fnac');
        $customerErpError->setCustomerNo($customerNo);
        $this->entityManager->persist($customerErpError);
    }

    public function saveOrderData(array $orderData, OrderInterface $order, string $orderNo)
    {
        $orderErpError = new OrderErpError();
        $orderErpError->setOrder($order);
        $orderErpError->setOrderNo($orderNo);
        $orderErpError->setItemNo($orderData['ItemNo']);
        $orderErpError->setQuantity($orderData['quantity']);
        $orderErpError->setCustomerNo($orderData['customerNo']);
        $orderErpError->setCompany('fnac');
        $this->entityManager->persist($orderErpError);
    }

    public function sendOrderTransactionToErp(array $orderTransactionData): ?string
    {
        $orderTransactionData['company'] = 'fnac';
        $headers = [
            'Content-Type' => 'application/json',
        ];
        $erpApiUrl = 'http://41.227.23.195:8048/ServiceManageTech.svc/OrderTransaction/';

        try {
            $response = $this->httpClient->request('POST', $erpApiUrl, [
                'headers' => $headers,
                'json' => $orderTransactionData,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 200) {
                $responseData = $response->toArray();

                if (isset($responseData['OrderTransactionResult']) && is_array($responseData['OrderTransactionResult'])
                    && $responseData['OrderTransactionResult']['Status'] === '200') {
                    $orderNo = $responseData['OrderTransactionResult']['No'];
                    return $orderNo;
                }
            }
        } catch (\Exception $e) {
            return 'ERROR';
        }

        return 'ERROR';
    }

    public function saveOrderTransactionData(array $orderTransactionData, OrderInterface $order)
    {
        $orderTransactionErpError = new OrderTransactionErpError();
        $orderTransactionErpError->setOrder($order);
        $orderTransactionErpError->setOrderNo($orderTransactionData['OrderNo']);
        $orderTransactionErpError->setTransationNo($orderTransactionData['TransactionNo']);
        $orderTransactionErpError->setCompany('fnac');
        $this->entityManager->persist($orderTransactionErpError);
    }
}
