<?php

namespace App\Service;

use Sylius\Component\Order\Model\OrderInterface;

class OrderWorkflowService
{
    public function createWorkflow(OrderInterface $order) :void
    {
        $order->setNotes("ok");
    }
}
