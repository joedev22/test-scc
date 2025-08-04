<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Entity\Product\Product;
use Doctrine\ORM\EntityManager;
use Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class GetNumberOfProducts
{
    public function __construct(
        private EntityManager $entityManager,
    ) {
    }

    public function __invoke(string $key, int $stock): JsonResponse
    {
        try{
            $envKey = $_ENV['ENV_DOTIT_KEY'];
            if($envKey !== $key){
                return new JsonResponse(['numberOfProducts' => -1], Response::HTTP_OK);
            }
            $numberOfProducts= 0;

            $products = $this->entityManager->getRepository(Product::class)->findByEnabled();

            $keywords = ['sousse', 'tunis', 'sfax'];

            foreach ($products as $product) {
                if($product->hasVariants()){
                    $numberOfVariantValidated = 0;
                    foreach ($product->getVariants() as $variant){
                        foreach ($keywords as $keyword) {
                            if (strpos(strtolower($variant->getCode()), strtolower($keyword)) !== false) {
                                if( $stock <= $variant->getOnHand()){
                                    $numberOfVariantValidated++;break;
                                }
                            }
                        }
                    }
                    if($numberOfVariantValidated === 3) {
                        $numberOfProducts++;
                    }
                }
            }
        }catch(Exception $e){
            return new JsonResponse(['numberOfProducts' => -1], Response::HTTP_OK);
        }

        return new JsonResponse(['numberOfProducts' => $numberOfProducts], Response::HTTP_OK);
    }
}
