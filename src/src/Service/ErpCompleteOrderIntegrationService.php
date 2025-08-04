<?php


namespace App\Service;

use App\Entity\Customer\CustomerErpError;
use App\Entity\Order\Order;
use App\Entity\Order\OrderErpError;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Customer\Model\CustomerInterface;
use Sylius\Component\Order\Model\OrderInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ErpCompleteOrderIntegrationService
{

    private $entityManager;
    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function prepareOrderData(\Sylius\Component\Order\Model\OrderInterface $order)
    {
        $items = $order->getItems();
        $itemNo='';
        $quantityProduct='';
        /** @var Order $order */
        $shippingTotal = $order->getShippingTotal();
        if($shippingTotal!==0){
            $itemNo='F000000134';
            $quantityProduct='1';
        }

        foreach ($items as $item) {
            $productVariant = $item->getVariant();
            $product = $productVariant->getProduct();
            $productCode = $product->getCode();
            $quantity = $item->getQuantity();
            if($itemNo!==''){
                $itemNo=$itemNo.'|'.$productCode;
                $quantityProduct=$quantityProduct.'|'.$quantity;
            }else{
                $itemNo=$productCode;
                $quantityProduct=$quantity;
            }
        }
        $customer = $order->getCustomer();
        $fullCustomer = $this->entityManager->getReference('App\Entity\Customer\Customer', $customer->getId());
        $this->entityManager->initializeObject($fullCustomer);
        // Format and extract relevant order data
        return [
            'OrderNo' => '',
            'ItemNo'=>$itemNo,
            'quantity'=>$quantityProduct,
            'customerNo'=>$fullCustomer->getCustomerNoErp(),
        ];
    }

    public function prepareCustomerData(\Sylius\Component\Order\Model\OrderInterface $order)
    {
        /** @var CustomerInterface $customer */
        $customer = $order->getCustomer();
        /** @var Order $order */
        $address = $order->getShippingAddress();
        $fullAddress= $address->getCity().', '.$address->getPostcode().', '.$address->getProvinceName();
        // Format and extract relevant order data
        return [
            'customerNo' => $customer->getCustomerNoErp(),
            'customerName' => $customer->getFirstName().' '.$customer->getLastName(),
            'address' => $fullAddress,
            'phone' => $customer->getPhoneNumber(),
            'email' => $customer->getEmail(),
        ];
    }

    public function prepareOrderTransactionData(\Sylius\Component\Order\Model\OrderInterface $order, string $approvalCode)
    {
        return [
            'OrderNo' => $order->getOrderNoErp(),
            'TransactionNo'=>$approvalCode,
        ];
    }

    public function getEmail():array
    {
        return ['fnac-orders@dotit-corp.com','Emna.Mandhouj@manage-tech.com'];
    }
}
