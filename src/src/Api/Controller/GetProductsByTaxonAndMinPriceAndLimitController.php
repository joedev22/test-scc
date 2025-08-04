<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Entity\Product\Product;
use App\Entity\Taxonomy\Taxon;
use App\Entity\Taxonomy\TaxonTranslation;
use App\Serializer\ProductNormalizer;
use Doctrine\ORM\EntityManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Webmozart\Assert\Assert;

final class GetProductsByTaxonAndMinPriceAndLimitController
{
    public function __construct(
        private EntityManager $entityManager,
        private ProductNormalizer $normalizer,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $taxonCodes = null;
        $taxonSlugs = null;
        if(isset($request->query->getIterator()['taxonCode'])) {
            $taxonCodes = $request->query->getIterator()['taxonCode'];
        }
        if(isset($request->query->getIterator()['taxonSlug'])) {
            $taxonSlugs = $request->query->getIterator()['taxonSlug'];
        }
        $minPrice = (int)$request->query->get('minPrice');
        Assert::integer($minPrice, 'The minimum price must be an integer.');
        $limit = (int)$request->query->get('limit');
        Assert::integer($minPrice, 'The limit must be an integer.');
        $taxons = null;
        if(null !== $taxonCodes){
            foreach ($taxonCodes as $taxonCode) {
                $taxon = $this->entityManager->getRepository(Taxon::class)->findOneBy(['code' => $taxonCode]);
                if (!$taxon) {
                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                }
                $taxons[] = $taxon;
            }
        }elseif (null !== $taxonSlugs){
            foreach ($taxonSlugs as $taxonSlug) {
                $taxonTranslation = $this->entityManager->getRepository(TaxonTranslation::class)
                    ->findOneBy(['slug' => $taxonSlug]);
                if (!$taxonTranslation) {
                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                }
                $taxonCodes[] = $taxonTranslation->getTranslatable()->getCode();
            }
            foreach ($taxonCodes as $taxonCode) {
                $taxons[] = $this->entityManager->getRepository(Taxon::class)->findOneBy(['code' => $taxonCode]);
            }
        }else{
            throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
        }

        if (null === $taxons) {
            throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
        }

        $products = [];
        foreach ($taxons as $taxon) {
            $products = array_merge($products, $this->entityManager->getRepository(Product::class)
                ->findProductsByTaxonWithMinPriceAndLimit($taxon, $minPrice, $limit / count($taxons)));
        }

        $attempt = 1;
        while( $attempt < 11 && count($products) < $limit ){
            $products = [];
            $minPrice = $minPrice - 50000;
            foreach ($taxons as $taxon) {
                $products = array_merge($products, $this->entityManager->getRepository(Product::class)
                    ->findProductsByTaxonWithMinPriceAndLimit($taxon, $minPrice, $limit / count($taxons)));
            }
            $attempt++;
        }

        shuffle($products);

        $nProducts=[];
        foreach ($products as $product) {
            $context['groups'] = 'shop:product:read';
            $nProducts['data'][] = $this->normalizer->normalize($product, 'json', $context);
        }

        if(isset($nProducts['data'])) {
            $nProducts = array_values($nProducts['data']);
        }

        return new JsonResponse($nProducts, Response::HTTP_OK);
    }
}
