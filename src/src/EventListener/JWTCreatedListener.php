<?php

namespace App\EventListener;

use App\Entity\User\ShopUser;
use BitBag\SyliusWishlistPlugin\Entity\Wishlist;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;

final class JWTCreatedListener {
    /**
     * @var RequestStack
     */
    private $requestStack;

    private $entityManager;

    private $channelContext;

    /**
     * @param RequestStack $requestStack
     */
    public function __construct(RequestStack $requestStack, EntityManagerInterface $entityManager, ChannelContextInterface $channelContext)
    {
        $this->requestStack = $requestStack;
        $this->entityManager = $entityManager;
        $this->channelContext = $channelContext;
    }

    /**
     * @param JWTCreatedEvent $event
     *
     * @return void
     */
    public function onJWTCreated(JWTCreatedEvent $event)
    {
        $payload       = $event->getData();
        $payload['id'] = $event->getUser()->getCustomer()->getId();

        $wishlist = $this->entityManager->getRepository(Wishlist::class)
            ->findOneBy(['shopUser' => $event->getUser()]);

        try {
            $channel = $this->channelContext->getChannel();
        } catch (ChannelNotFoundException $exception) {
            $channel = null;
        }

        if (!$wishlist instanceof Wishlist) {

            $wishlist = new Wishlist();
            $wishlist->setChannel($channel);
            $wishlist->setName('Wishlist');
            $wishlist->setShopUser($event->getUser());

            $this->entityManager->persist($wishlist);
            $this->entityManager->flush();
        }

        $payload['wishlist'] = [
            [
                "token" => $wishlist->getToken(),
                "id_channel" => $channel->getId()
            ]
        ];

        $payload['channels'] = [
            [
                "code" => $channel->getCode(),
                "id" => $channel->getId()
            ]
        ];

        $event->setData($payload);

        $header        = $event->getHeader();
        $header['cty'] = 'JWT';

        $event->setHeader($header);
    }

}
