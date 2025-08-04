<?php
namespace App\Entity\Order;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Order\Model\OrderInterface;

/**
 * @ORM\Entity
 * @ORM\Table(name="dotit_order_erp_error")
 */
class OrderErpError
{
    /**
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="AUTO")
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\OneToOne(targetEntity="Sylius\Component\Order\Model\OrderInterface")
     * @ORM\JoinColumn(nullable=false)
     */
    private $order;

    /**
     * @ORM\Column(type="string")
     */
    private $customerNo;

    /**
     * @ORM\Column(type="string")
     */
    private $itemNo;

    /**
     * @ORM\Column(type="string")
     */
    private $quantity;

    /**
     * @ORM\Column(type="string")
     */
    private $company;

    /**
     * @ORM\Column(type="string")
     */
    private $orderNo;

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param mixed $id
     */
    public function setId($id): void
    {
        $this->id = $id;
    }

    /**
     * @return mixed
     */
    public function getOrder(): ?OrderInterface
    {
        return $this->order;
    }

    /**
     * @param mixed $order
     */
    public function setOrder(?OrderInterface $order): void
    {
        $this->order = $order;
    }

    /**
     * @return mixed
     */
    public function getCustomerNo()
    {
        return $this->customerNo;
    }

    /**
     * @param mixed $customerNo
     */
    public function setCustomerNo($customerNo): void
    {
        $this->customerNo = $customerNo;
    }

    /**
     * @return mixed
     */
    public function getItemNo()
    {
        return $this->itemNo;
    }

    /**
     * @param mixed $itemNo
     */
    public function setItemNo($itemNo): void
    {
        $this->itemNo = $itemNo;
    }

    /**
     * @return mixed
     */
    public function getQuantity()
    {
        return $this->quantity;
    }

    /**
     * @param mixed $quantity
     */
    public function setQuantity($quantity): void
    {
        $this->quantity = $quantity;
    }

    /**
     * @return mixed
     */
    public function getCompany()
    {
        return $this->company;
    }

    /**
     * @param mixed $company
     */
    public function setCompany($company): void
    {
        $this->company = $company;
    }

    /**
     * @return mixed
     */
    public function getOrderNo()
    {
        return $this->orderNo;
    }

    /**
     * @param mixed $orderNo
     */
    public function setOrderNo($orderNo): void
    {
        $this->orderNo = $orderNo;
    }


}
