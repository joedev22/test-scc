<?php
namespace App\EventListener;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use ApiPlatform\Core\EventListener\EventPriorities;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\Response;

class JwtTokenSubscriber implements EventSubscriberInterface
{
    private $jwtManager;

    public function __construct(JWTTokenManagerInterface $jwtManager)
    {
        $this->jwtManager = $jwtManager;
    }

    public function onKernelView(ViewEvent $event): void
    {
        // Check if the request matches the desired route
        $request = $event->getRequest();
        if ($request->attributes->get('_route') !== 'api_customers_shop_post_collection') {
            return;
        }

        $customer = $event->getControllerResult();

        // Generate JWT token
        $token = $this->jwtManager->create($customer);

        // Modify the response to include the token
        $response = new Response();
        $response->setContent($token);
        $response->headers->set('Content-Type', 'text/xml');

        $event->setResponse($response);
    }

    public static function getSubscribedEvents()
    {
        return [
            KernelEvents::VIEW => ['onKernelView', EventPriorities::POST_WRITE],
        ];
    }
}
