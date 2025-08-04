<?php

namespace App\EventSubscriber;

use ApiPlatform\Core\EventListener\EventPriorities;
use App\Entity\Product\Product;
use App\Entity\Product\ProductAttribute;
use App\Entity\Product\ProductAttributeValue;
use App\Entity\Taxonomy\Taxon;
use App\Entity\Taxonomy\TaxonTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use ApiPlatform\Core\Bridge\Doctrine\Orm\Paginator;

final class PaginateJsonSubscriber implements EventSubscriberInterface
{

    /**
     * @var EntityManagerInterface
     */
    private $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public static function getSubscribedEvents()
    {
        return [
            KernelEvents::VIEW => ['normalizePagination', EventPriorities::PRE_RESPOND],
        ];
    }

    public function normalizePagination(
        ViewEvent $event
    ): void {
        $method = $event->getRequest()->getMethod();

        if ($method !== Request::METHOD_GET) {
            return;
        }

        if (($data = $event->getRequest()->attributes->get('data')) && $data instanceof Paginator && $event->getRequest()->attributes->get('_api_resource_class') == 'App\Entity\Product\Product') {
            $json = json_decode($event->getControllerResult(), true);
            $brands = [];
            $countBrand = [];
            $countOption = [];
            $options = [];
            $prices = [
                "minPrice" => 0,
                "maxPrice" => 0
            ];
            $filterTaxonName = '';
            $dataQuery = $data->getQuery();
            $dataQuery->setMaxResults(null);
            $results = $dataQuery->getResult();
            $dataToFetch=$results;
            $dataParams = $data->getQuery()->getParameters();
            $taxonCodeCheck=[];
            $oneSelectedTaxon=null;
            foreach ($dataParams as $key => $value){
                if ((strpos($value->getName(), 'slug') === 0)) {
                    if (is_array($value->getValue())) {
                        foreach ($value->getValue() as $keyTaxon => $valueTaxon) {
                            if ($filterTaxonName === '' && !isset($taxonCodeCheck[$value->getValue()[$keyTaxon]])) {
                                $taxonTranslation = $this->entityManager->getRepository(TaxonTranslation::class)
                                    ->findOneBy(['slug' => $value->getValue()[$keyTaxon]]);
                                if (!$taxonTranslation) {
                                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                                }
                                $taxonCode = $taxonTranslation->getTranslatable()->getCode();
                                $taxon = $this->entityManager->getRepository(Taxon::class)
                                    ->findOneBy(['code' => $taxonCode]);
                                if ($taxon instanceof Taxon) {
                                    $oneSelectedTaxon=$taxon;
                                    $filterTaxonName = $filterTaxonName . $taxon->getName();
                                }
                            } else {
                                $taxonTranslation = $this->entityManager->getRepository(TaxonTranslation::class)
                                    ->findOneBy(['slug' => $value->getValue()[$keyTaxon]]);
                                if (!$taxonTranslation) {
                                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                                }
                                $taxonCode = $taxonTranslation->getTranslatable()->getCode();
                                $taxon = $this->entityManager->getRepository(Taxon::class)
                                    ->findOneBy(['code' => $taxonCode]);
                                if ($taxon instanceof Taxon) {
                                    $oneSelectedTaxon=null;
                                    $filterTaxonName = $filterTaxonName . ' | ' . $taxon->getName();
                                }
                            }
                            $taxonCodeCheck[$taxon->getCode()] = true;
                        }
                    } else {
                        if (!isset($taxonCodeCheck[$value->getValue()])) {
                            if ($filterTaxonName === '') {
                                $taxonTranslation = $this->entityManager->getRepository(TaxonTranslation::class)
                                    ->findOneBy(['slug' => $value->getValue()]);
                                if (!$taxonTranslation) {
                                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                                }
                                $taxonCode = $taxonTranslation->getTranslatable()->getCode();
                                $taxon = $this->entityManager->getRepository(Taxon::class)
                                    ->findOneBy(['code' => $taxonCode]);
                                if ($taxon instanceof Taxon) {
                                    $oneSelectedTaxon=$taxon;
                                    $filterTaxonName = $filterTaxonName . $taxon->getName();
                                }
                            } else {
                                $taxonTranslation = $this->entityManager->getRepository(TaxonTranslation::class)
                                    ->findOneBy(['slug' => $value->getValue()[$keyTaxon]]);
                                if (!$taxonTranslation) {
                                    throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                                }
                                $taxonCode = $taxonTranslation->getTranslatable()->getCode();
                                $taxon = $this->entityManager->getRepository(Taxon::class)
                                    ->findOneBy(['code' => $taxonCode]);
                                if ($taxon instanceof Taxon) {
                                    $oneSelectedTaxon=null;
                                    $filterTaxonName = $filterTaxonName . " | " . $taxon->getName();
                                }
                            }
                            $taxonCodeCheck[$taxon->getCode()] = true;
                        }
                    }
                }
            }
            if ($event->getRequest()->query->has('productTaxons_taxon_code')) {
                $queryTaxon=$event->getRequest()->query->getIterator()['productTaxons_taxon_code'];
                if(is_array($queryTaxon)){
                    $dataToFetch=null;
                    $dataToFetchEmpty=true;
                    foreach($queryTaxon as $taxonCode){
                        $taxon = $this->entityManager->getRepository(Taxon::class)
                            ->findOneBy(['code' => $taxonCode]);
                        if (!$taxon) {
                            throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                        }
                        if ($taxon instanceof Taxon) {
                            if($dataToFetchEmpty){
                                $oneSelectedTaxon=$taxon;
                                $filterTaxonName = $taxon->getName();
                            }else {
                                $oneSelectedTaxon=null;
                                $filterTaxonName = $taxon->getName() . ' | ' . $filterTaxonName;
                            }
                        }
                        $products = $this->entityManager->getRepository(Product::class)->findByTaxonAndEnabled($taxon);
                        if($dataToFetchEmpty){
                            $dataToFetch=$products;
                            $dataToFetchEmpty=false;
                        }else{
                            foreach ($products as $taxonProduct) {
                                array_push($dataToFetch, $taxonProduct);
                            }
                        }
                    }
                }else {
                    $taxonCode = $event->getRequest()->query->get('productTaxons_taxon_code');
                    $taxon = $this->entityManager->getRepository(Taxon::class)
                        ->findOneBy(['code' => $taxonCode]);
                    if (!$taxon) {
                        throw new NotFoundHttpException('Taxon not found.', null, Response::HTTP_NOT_FOUND);
                    }
                    if ($taxon instanceof Taxon) {
                        $oneSelectedTaxon=$taxon;
                        $filterTaxonName = $taxon->getName();
                    }
                    $products = $this->entityManager->getRepository(Product::class)->findByTaxonAndEnabled($taxon);
                    $dataToFetch = $products;
                }

            }

            if($event->getRequest()->query->has('brand_name')) {
                $queryBrand=$event->getRequest()->query->getIterator()['brand_name'];
            }
            if($event->getRequest()->query->has('brand_code')) {
                $queryBrand=$event->getRequest()->query->getIterator()['brand_code'];
            }
            if($event->getRequest()->query->has('attributes_text')) {
                $queryAttributeTexts=$event->getRequest()->query->getIterator()['attributes_text'];
                if(is_string($queryAttributeTexts)) {
                    $queryAttributeTexts=[$queryAttributeTexts];
                }
            }
            if($event->getRequest()->query->has('attributes_attribute_code')) {
                $queryAttributeCodes=$event->getRequest()->query->getIterator()['attributes_attribute_code'];
                if(is_string($queryAttributeCodes)) {
                    $queryAttributeCodes=[$queryAttributeCodes];
                }
            }
            if($event->getRequest()->query->has('price')) {
                $queryPrices=$event->getRequest()->query->getIterator()['price'];
                if(isset($queryPrices['min'])){
                    $queryMinPrice=$queryPrices['min'];
                }
                if(isset($queryPrices['max'])){
                    $queryMaxPrice=$queryPrices['max'];
                }
            }

            $addedAttributesForFilter['20_att']= true;
            $excludedAttributesFromFilter['shipping-deliverytime']= true;
            $excludedAttributesFromFilter['shipping-cost']= true;
            $productPrices = $this->entityManager->getRepository(Product::class)->findCustomProductPrices($dataToFetch);
            foreach ($dataToFetch as $value) {
                $inIntervalOfPrice=true;
                $productPrice=$productPrices[$value->getCode()];
                if(isset($queryMinPrice)&&$productPrice<$queryMinPrice) {
                    $inIntervalOfPrice=false;
                }
                if(isset($queryMaxPrice)&&$productPrice>$queryMaxPrice) {
                    $inIntervalOfPrice=false;
                }

                if ($value->getBrand()) {
                    if((!isset($queryBrand)||$value->getBrand()->getCode()===$queryBrand||
                            (is_array($queryBrand)&&in_array($value->getBrand()->getCode(), $queryBrand)))
                        &&$inIntervalOfPrice){
                        if (!isset($brands[$value->getBrand()->getCode()])) {
                            $countBrand[$value->getBrand()->getName()] = 1;
                        }else {
                            $countBrand[$value->getBrand()->getName()] += 1;
                        }
                        $brands[$value->getBrand()->getCode()] = [
                            'code' => $value->getBrand()->getCode(),
                            'name' => $value->getBrand()->getName(),
                            'nb' => $countBrand[$value->getBrand()->getName()],
                            'nbWithoutFilter' => (($oneSelectedTaxon===null) || (!$event->getRequest()->query->has('attributes_text')&&!$event->getRequest()->query->has('brand_code'))) ? $countBrand[$value->getBrand()->getName()] : 0,
                            'isSelectedForFilter' => $event->getRequest()->query->has('brand_code') ? 'true' : 'false'
                        ];
                    }
                }
                /*$optionss = [];
                foreach ($value->getOptions() as $option) {
                    foreach ($option->getValues() as $optionValue) {
                        if (!isset($countOption[$option->getCode()][$optionValue->getCode()])) {
                            $optionss[$option->getCode()][$optionValue->getCode()] = [
                                'code' => $optionValue->getCode(),
                                'name' => $optionValue->getValue(),
                                'nb' => 0
                            ];
                            $countOption[$option->getCode()][$optionValue->getCode()] = 0;
                        }
                        $optionValueExistInVariant = false;
                        foreach ($value->getVariants() as $variantToCheck) {
                            if($value->hasOption($option)&&$variantToCheck->hasOptionValue($optionValue)){
                                $optionValueExistInVariant = true;break;
                            }
                        }
                        if($optionValueExistInVariant) {
                            $countOption[$option->getCode()][$optionValue->getCode()] += 1;
                        }
                        $optionss[$option->getCode()][$optionValue->getCode()] = [
                            'code' => $optionValue->getCode(),
                            'name' => $optionValue->getValue(),
                            'nb' => $countOption[$option->getCode()][$optionValue->getCode()]
                        ];
                    }
                    $options[$option->getCode()] = array_values($optionss[$option->getCode()]);
                }*/

                if ((!isset($queryBrand) || ($value->getBrand()&&$value->getBrand()->getCode() === $queryBrand) ||
                        ($value->getBrand()&&(is_array($queryBrand) && in_array($value->getBrand()->getCode(), $queryBrand))))
                    && $inIntervalOfPrice) {
                    if ($productPrice < $prices['minPrice']) {
                        $prices['minPrice'] = $productPrice;
                    }
                    if (isset($queryMinPrice)) {
                        $prices['minPrice'] = (int)$queryMinPrice;
                    }
                    if ($productPrice > $prices['maxPrice']) {
                        $prices['maxPrice'] = $productPrice;
                    }
                    if (isset($queryMaxPrice)) {
                        $prices['maxPrice'] = (int)$queryMaxPrice;
                    }
                }

                if( $oneSelectedTaxon!==null ) {
                    foreach ($value->getAttributes() as $attribute) {
                        if (/*isset($addedAttributesForFilter[$attribute->getCode()])*/!isset($excludedAttributesFromFilter[$attribute->getCode()])) {
                            $addedAttributesForFilter[$attribute->getCode()] = $attribute->getAttribute();
                            if (!isset($countAttribute[$attribute->getCode()])) {
                                $countAttribute[$attribute->getCode()] = [
                                    'code' => $attribute->getCode(),
                                    'name' => $attribute->getName(),
                                    'nb' => 0,
                                    'nbWithoutFilter' => 0,
                                    'isSelectedForFilter' => 'false'
                                ];
                            }
                            $countAttribute[$attribute->getCode()]['nb'] += 0.5;
                            if (!isset($countAttribute[$attribute->getCode()]['values'][$attribute->getValue()])) {
                                $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()] = [
                                    'value' => $attribute->getValue(),
                                    'nb' => 0,
                                    'nbWithoutFilter' => 0,
                                    'isSelectedForFilter' => 'false'
                                ];
                            }
                            if (!$event->getRequest()->query->has('attributes_text')&&!$event->getRequest()->query->has('brand_code')) {
                                $countAttribute[$attribute->getCode()]['nbWithoutFilter'] += 0.5;
                                $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()]['nbWithoutFilter'] += 0.5;
                            }
                            $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()]['nb'] += 0.5;
                            $attributes[$attribute->getCode()] = $countAttribute[$attribute->getCode()];
                        }
                    }
                }
            }

            if( $oneSelectedTaxon!==null ) {
                if ($event->getRequest()->query->has('attributes_text')||$event->getRequest()->query->has('brand_code')) {
                    $productsOfOneSelectedTaxon=$this->entityManager->getRepository(Product::class)->findByTaxonAndEnabled($oneSelectedTaxon);
                    $productPrices = $this->entityManager->getRepository(Product::class)->findAllPricesByTaxon($oneSelectedTaxon);
                    $attributesText = [];
                    if(isset($queryAttributeCodes)&&isset($queryAttributeTexts)) {
                        $completedFilterTree = $this->buildTheCompletedFilterTree($queryAttributeCodes, $queryAttributeTexts);
                    }
                    foreach ($dataParams as $dataParam) {
                        if((strpos($dataParam->getName(), 'attributes_text') === 0)){
                            $attributesText[$dataParam->getValue()] = $dataParam->getValue();
                        }
                    }
                    foreach ($productsOfOneSelectedTaxon as $value) {
                        $inIntervalOfPrice=true;
                        $productPrice=$productPrices[$value->getCode()];
                        if(!isset($prices['minPriceWithoutFilter'])||$productPrice<$prices['minPriceWithoutFilter']){
                            $prices['minPriceWithoutFilter']=$productPrice;
                        }
                        if(!isset($prices['maxPriceWithoutFilter'])||$productPrice>$prices['maxPriceWithoutFilter']){
                            $prices['maxPriceWithoutFilter']=$productPrice;
                        }
                        if(isset($queryMinPrice)&&$productPrice<$queryMinPrice) {
                            $inIntervalOfPrice=false;
                        }
                        if(isset($queryMaxPrice)&&$productPrice>$queryMaxPrice) {
                            $inIntervalOfPrice=false;
                        }
                        $inBrandFilter=true;
                        if($value->getBrand() && isset($queryBrand) && ((is_string($queryBrand) && $value->getBrand()->getCode()!==$queryBrand)||
                                ((is_array($queryBrand)&&!in_array($value->getBrand()->getCode(), $queryBrand))))){
                            $inBrandFilter=false;
                        }
                        $inAttributeValueFilterAll=true;
                        $productAttributes= $this->getProductAttributesInAnArray($value);
                        if(isset($queryAttributeCodes)&&isset($queryAttributeTexts)) {
                            $inAttributeValueFilterAll = $this->isProductInAttributesFilter($queryAttributeTexts, $queryAttributeCodes, $productAttributes, $completedFilterTree);
                        }
                        foreach ($value->getAttributes() as $attribute) {
                            if (/*isset($addedAttributesForFilter[$attribute->getCode()])*/!isset($excludedAttributesFromFilter[$attribute->getCode()])) {
                                $addedAttributesForFilter[$attribute->getCode()] = $attribute->getAttribute();
                                if (!isset($countAttribute[$attribute->getCode()])) {
                                    $countAttribute[$attribute->getCode()] = [
                                        'code' => $attribute->getCode(),
                                        'name' => $attribute->getName(),
                                        'nb' => 0,
                                        'nbWithoutFilter' => 0,
                                        'isSelectedForFilter' => 'false'
                                    ];
                                }
                                if (!isset($countAttribute[$attribute->getCode()]['values'][$attribute->getValue()])) {
                                    $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()] = [
                                        'value' => $attribute->getValue(),
                                        'nb' => 0,
                                        'nbWithoutFilter' => 0,
                                        'isSelectedForFilter' => 'false'
                                    ];
                                }
                                $inAttributeValueFilter=true;
                                if(isset($queryAttributeCodes)&&isset($queryAttributeTexts)) {
                                    $inAttributeValueFilter = $this->isProductInAttributesFilter(array_values(array_diff($queryAttributeTexts, [$attribute->getValue()])), array_values(array_diff($queryAttributeCodes, [$attribute->getCode()])), $productAttributes, $completedFilterTree);
                                }
                                if($inIntervalOfPrice&&$inBrandFilter&&$inAttributeValueFilter) {
                                    $countAttribute[$attribute->getCode()]['nbWithoutFilter'] += 0.5;
                                    $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()]['nbWithoutFilter'] += 0.5;
                                }
                                if(isset($attributesText[$attribute->getValue()])){
                                    $countAttribute[$attribute->getCode()]['isSelectedForFilter'] = 'true';
                                    $countAttribute[$attribute->getCode()]['values'][$attribute->getValue()]['isSelectedForFilter'] = 'true';
                                }
                                $attributes[$attribute->getCode()] = $countAttribute[$attribute->getCode()];
                            }
                        }
                        if ($value->getBrand()) {
                            if (!isset($brands[$value->getBrand()->getCode()])) {
                                $brands[$value->getBrand()->getCode()] = [
                                    'code' => $value->getBrand()->getCode(),
                                    'name' => $value->getBrand()->getName(),
                                    'nb' => 0,
                                    'nbWithoutFilter' => 0,
                                    'isSelectedForFilter' => 'false'
                                ];
                            }
                            if($inIntervalOfPrice&&$inAttributeValueFilterAll){
                                $brands[$value->getBrand()->getCode()]['nbWithoutFilter'] += 1;
                            }
                        }
                    }
                }
            }

            $taxons = null;

            if($oneSelectedTaxon!==null) {
                $oneSelectedTaxonNumberOfProducts = $this->entityManager->getRepository(Product::class)->countByTaxonAndEnabled($oneSelectedTaxon);
                $taxonToGetName = $oneSelectedTaxon;
                $taxonFullName = $taxonToGetName->getName();
                while($taxonToGetName->getParent()!==null){
                    $taxonToGetName = $taxonToGetName->getParent();
                    $taxonFullName= $taxonToGetName->getName()." / ".$taxonFullName;
                }
                $taxons['taxonAncestors'][$oneSelectedTaxon->getCode()] = [
                    'code' => $oneSelectedTaxon->getCode(),
                    'slug' => $oneSelectedTaxon->getTranslations()->last()->getSlug(),
                    'name' => $oneSelectedTaxon->getName(),
                    'fullName' => $taxonFullName,
                ];
                foreach ($oneSelectedTaxon->getAncestors() as $oneSelectedTaxonAncestor){
                        $taxons['taxonAncestors'][$oneSelectedTaxonAncestor->getCode()] = [
                            'code' => $oneSelectedTaxonAncestor->getCode(),
                            'slug' => $oneSelectedTaxonAncestor->getTranslations()->last()->getSlug(),
                            'name' => $oneSelectedTaxonAncestor->getName()
                        ];
                }
                if(isset($taxons['taxonAncestors'])) {
                    $taxons['taxonAncestors'] = array_values($taxons['taxonAncestors']);
                }
                try{
                    $selectedTaxonImagePath = '/media/image/'.$oneSelectedTaxon->getImages()->first()->getPath();
                } catch (\Throwable $e) {
                    $selectedTaxonImagePath = null;
                }
                $taxons['taxonSelected'] = [
                    'code' => $oneSelectedTaxon->getCode(),
                    'slug' => $oneSelectedTaxon->getTranslations()->last()->getSlug(),
                    'name' => $oneSelectedTaxon->getName(),
                    'fullName' => $taxonFullName,
                    'nbOfProducts' => $oneSelectedTaxonNumberOfProducts,
                    'description' => $oneSelectedTaxon->getDescription(),
                    'media' => $selectedTaxonImagePath,
                ];
                try {
                    $taxons['taxonSelected']['referenceableContent'] = [
                        'notIndexable' => $oneSelectedTaxon->isNotIndexable(),
                        'metadataTitle' => $oneSelectedTaxon->getMetadataTitle(),
                        'metadataDescription' => $oneSelectedTaxon->getMetadataDescription()
                    ];
                } catch (\Throwable $e) {
                    $taxons['taxonSelected']['referenceableContent'] = null;
                }
                try {
                    $taxons['taxonSelected']['referenceableContent']['openGraph'] = [
                        'openGraphMetadataTitle' => $oneSelectedTaxon->getOpenGraphMetadataTitle(),
                        'openGraphMetadataDescription' => $oneSelectedTaxon->getOpenGraphMetadataDescription(),
                        'openGraphMetadataUrl' => $oneSelectedTaxon->getOpenGraphMetadataUrl(),
                        'openGraphMetadataImage' => $oneSelectedTaxon->getOpenGraphMetadataImage(),
                        'openGraphMetadataType' => $oneSelectedTaxon->getOpenGraphMetadataType(),
                    ];
                } catch (\Throwable $e) {
                    if($taxons['taxonSelected']['referenceableContent'] !== null) {
                        $taxons['taxonSelected']['referenceableContent']['openGraph'] = null;
                    }
                }
                if ($oneSelectedTaxon->getParent() !== null) {
                    $oneSelectedTaxonParent = $oneSelectedTaxon->getParent();
                    $oneSelectedTaxonParentNumberOfProducts = $this->entityManager->getRepository(Product::class)->countByTaxonAndEnabled($oneSelectedTaxonParent);
                    $taxons['taxonParent'] = [
                        'code' => $oneSelectedTaxonParent->getCode(),
                        'slug' => $oneSelectedTaxonParent->getTranslations()->last()->getSlug(),
                        'name' => $oneSelectedTaxonParent->getName(),
                        'nbOfProducts' => $oneSelectedTaxonParentNumberOfProducts
                    ];
                    foreach ($oneSelectedTaxonParent->getEnabledChildren() as $oneSelectedTaxonParentChildren){
                        if($oneSelectedTaxonParentChildren!==$oneSelectedTaxon) {
                            $oneSelectedTaxonParentChildrenNumberOfProducts = $this->entityManager->getRepository(Product::class)->countByTaxonAndEnabled($oneSelectedTaxonParentChildren);
                            $taxons['taxonSiblings'][$oneSelectedTaxonParentChildren->getCode()] = [
                                'code' => $oneSelectedTaxonParentChildren->getCode(),
                                'slug' => $oneSelectedTaxonParentChildren->getTranslations()->last()->getSlug(),
                                'name' => $oneSelectedTaxonParentChildren->getName(),
                                'nbOfProducts' => $oneSelectedTaxonParentChildrenNumberOfProducts
                            ];
                        }
                    }
                    if(isset($taxons['taxonSiblings'])) {
                        $taxons['taxonSiblings'] = array_values($taxons['taxonSiblings']);
                    }
                }
                foreach ($oneSelectedTaxon->getEnabledChildren() as $oneSelectedTaxonChildren){
                    $oneSelectedTaxonChildrenNumberOfProducts = $this->entityManager->getRepository(Product::class)->countByTaxonAndEnabled($oneSelectedTaxonChildren);
                    $taxons['taxonChildren'][$oneSelectedTaxonChildren->getCode()] = [
                        'code' => $oneSelectedTaxonChildren->getCode(),
                        'slug' => $oneSelectedTaxonChildren->getTranslations()->last()->getSlug(),
                        'name' => $oneSelectedTaxonChildren->getName(),
                        'nbOfProducts' => $oneSelectedTaxonChildrenNumberOfProducts
                    ];
                }
                if(isset($taxons['taxonChildren'])) {
                    $taxons['taxonChildren'] = array_values($taxons['taxonChildren']);
                }
            }

            if(isset($attributes)) {
                foreach ($attributes as &$attribute) {
                    $attribute['values'] = array_values($attribute['values']);
                }
            }
            $pagination = [
                'first' => 1,
                'current' => $data->getCurrentPage(),
                'last' => $data->getLastPage(),
                'previous' => $data->getCurrentPage() - 1 <= 0 ? 1 : $data->getCurrentPage() - 1,
                'next' => $data->getCurrentPage() + 1 > $data->getLastPage() ? $data->getLastPage() : $data->getCurrentPage() + 1,
                'totalItems' => $data->getTotalItems(),
                'perPage' => count($data)
            ];
            if( $oneSelectedTaxon!==null ) {
                if (isset($attributes)) {
                    $options['attributes'] = array_values($attributes);
                }/* elseif ((!isset($attributes)) && $event->getRequest()->query->has('attributes_text')) {
                    throw new NotFoundHttpException('Attribute value not found.', null, Response::HTTP_NOT_FOUND);
                }*/
            }
            $options['brands'] = array_values($brands);
            $options['prices'] = $prices;
            $res = [
                "data" => $json,
                "pagination" => $pagination,
                "filters" => [
                    $options
                ],
                "taxons" => $taxons,
                "filterTaxonName" => $filterTaxonName
            ];
            $event->setControllerResult(json_encode($res));
        }

        if (($data = $event->getRequest()->attributes->get('data')) && $data instanceof Paginator && $event->getRequest()->attributes->get('_api_resource_class') == 'App\Entity\Order\Order') {
            $json = json_decode($event->getControllerResult(), true);
            $pagination = [
                'first' => 1,
                'current' => $data->getCurrentPage(),
                'last' => $data->getLastPage(),
                'previous' => $data->getCurrentPage() - 1 <= 0 ? 1 : $data->getCurrentPage() - 1,
                'next' => $data->getCurrentPage() + 1 > $data->getLastPage() ? $data->getLastPage() : $data->getCurrentPage() + 1,
                'totalItems' => $data->getTotalItems(),
                'perPage' => count($data)
            ];

            $res = [
                "data" => $json,
                "pagination" => $pagination
            ];
            $event->setControllerResult(json_encode($res));
        }
    }

    public function getProductAttributesInAnArray(Product $product) : array
    {
        $productAttributes=[];
        foreach ($product->getAttributes() as $attribute) {
            $productAttributes[$attribute->getValue()] = $attribute->getValue();
        }
        return $productAttributes;
    }
    public function isProductInAttributesFilter
    (
        array $queryAttributeTexts,
        array $queryAttributeCodes,
        array $productAttributes,
        array $completedFilterTree
    ): bool
    {

        $currentFilterTree = $this->buildTheFilterTree($queryAttributeCodes, $queryAttributeTexts, $completedFilterTree);

        foreach ($currentFilterTree as $currentFilter) {
            $found = false;
            foreach ($currentFilter['attributeValue'] as $currentFilterAttributeValue){
                if(isset($productAttributes[$currentFilterAttributeValue->getValue()])){
                    $found=true;
                    break;
                }
            }
            if(!$found){
                return false;
            }
        }
        return true;
    }

    public function buildTheFilterTree
    (
        array $queryAttributeCodes,
        array $queryAttributeTexts,
        array $completedFilterTree
    ): array
    {
        $filterTree=[];
        foreach ($queryAttributeCodes as $queryAttributeCode){
            if($completedFilterTree[$queryAttributeCode]['attribute']!==null){
                $filterTree[$queryAttributeCode]['attribute']=$completedFilterTree[$queryAttributeCode]['attribute'];
            }
        }
        foreach ($queryAttributeTexts as $queryAttributeText){
            foreach ($filterTree as $code => $filterTreeElement){
                $productAttributeValue=null;
                foreach ($completedFilterTree[$code]['attributeValue'] as $completedFilterTreeElement){
                    if($completedFilterTreeElement->getValue()===$queryAttributeText){
                        $productAttributeValue=$completedFilterTreeElement;
                    }
                }

                if($productAttributeValue===null){
                    continue;
                }
                if($productAttributeValue->getCode()===$code){
                    $filterTree[$code]['attributeValue'][]=$productAttributeValue;
                    break;
                }
            }
        }
        return $filterTree;
    }

    public function buildTheCompletedFilterTree(array $queryAttributeCodes, array $queryAttributeTexts): array
    {
        $filterTree=[];
        foreach ($queryAttributeCodes as $queryAttributeCode){
            $productAttribute=$this->entityManager->getRepository(ProductAttribute::class)->findOneBy(['code' => $queryAttributeCode]);
            if($productAttribute!==null){
                $filterTree[$productAttribute->getCode()]['attribute']=$productAttribute;
            }
        }
        foreach ($queryAttributeTexts as $queryAttributeText){
            foreach ($filterTree as $code => $filterTreeElement){
                $productAttributeValue=$this->entityManager->getRepository(ProductAttributeValue::class)->findOneBy(['text' => $queryAttributeText, 'attribute' => $filterTree[$code]['attribute']]);
                if($productAttributeValue===null){
                    continue;
                }
                if($productAttributeValue->getCode()===$code){
                    $filterTree[$code]['attributeValue'][]=$productAttributeValue;
                    break;
                }
            }
        }
        return $filterTree;
    }

}
