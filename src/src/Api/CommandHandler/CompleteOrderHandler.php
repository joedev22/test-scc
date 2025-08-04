<?php

/*
 * This file is part of the Sylius package.
 *
 * (c) Sylius Sp. z o.o.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Api\CommandHandler;

use App\Entity\Order\Order;
use Doctrine\ORM\EntityManagerInterface;
use SM\Factory\FactoryInterface;
use Sylius\Bundle\ApiBundle\Command\Cart\InformAboutCartRecalculation;
use Sylius\Bundle\ApiBundle\Command\Checkout\CompleteOrder;
use Sylius\Bundle\ApiBundle\Event\OrderCompleted;
use Sylius\Bundle\CoreBundle\Mailer\Emails;
use Sylius\Bundle\CoreBundle\Order\Checker\OrderPromotionsIntegrityCheckerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderCheckoutTransitions;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Customer\Model\CustomerInterface;
use Sylius\Component\Mailer\Sender\SenderInterface;
use Symfony\Component\Messenger\Handler\MessageHandlerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Webmozart\Assert\Assert;

/** @experimental */
final class CompleteOrderHandler implements MessageHandlerInterface
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private FactoryInterface $stateMachineFactory,
        private MessageBusInterface $commandBus,
        private MessageBusInterface $eventBus,
        private OrderPromotionsIntegrityCheckerInterface $orderPromotionsIntegrityChecker,
        //private EntityManagerInterface $entityManager,
        //private SenderInterface $emailSender,
    ) {
    }

    public function __invoke(CompleteOrder $completeOrder): OrderInterface
    {
        $orderTokenValue = $completeOrder->orderTokenValue;

        /** @var OrderInterface|null $cart */
        $cart = $this->orderRepository->findOneBy(['tokenValue' => $orderTokenValue]);

        Assert::notNull($cart, sprintf('Order with %s token has not been found.', $orderTokenValue));
        Assert::notNull($cart->getCustomer(), 'Please enter your email before completing the order.');

        if ($completeOrder->notes !== null) {
            $cart->setNotes($completeOrder->notes);
        }

        if ($promotion = $this->orderPromotionsIntegrityChecker->check($cart)) {
            $this->commandBus->dispatch(
                new InformAboutCartRecalculation($promotion->getName()),
                [new DispatchAfterCurrentBusStamp()],
            );

            return $cart;
        }

        $stateMachine = $this->stateMachineFactory->get($cart, OrderCheckoutTransitions::GRAPH);

        Assert::true(
            $stateMachine->can(OrderCheckoutTransitions::TRANSITION_COMPLETE),
            sprintf('Order with %s token cannot be completed.', $orderTokenValue),
        );

        $stateMachine->apply(OrderCheckoutTransitions::TRANSITION_COMPLETE);

        $this->eventBus->dispatch(new OrderCompleted($cart->getTokenValue()), [new DispatchAfterCurrentBusStamp()]);

        $cart->setOrderNoErp('null');

        /*$email = ['tbc-orders@dotit-corp.com'];
        $this->emailSender->send(
            Emails::ORDER_CONFIRMATION,
            $email,
            [
                'order' => $cart,
                'channel' => $cart->getChannel(),
                'localeCode' => $cart->getLocaleCode(),
            ],
        );*/

        return $cart;
    }

}
