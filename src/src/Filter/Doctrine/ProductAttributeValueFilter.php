<?php

declare(strict_types=1);

namespace App\Filter\Doctrine;

use ApiPlatform\Core\Api\IriConverterInterface;
use ApiPlatform\Core\Bridge\Doctrine\Orm\Filter\AbstractContextAwareFilter;
use ApiPlatform\Core\Bridge\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use App\Entity\Product\ProductAttributeValue;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/** @experimental */
final class ProductAttributeValueFilter extends AbstractContextAwareFilter
{
    /**
     * @var EntityManagerInterface
     */
    private $entityManager;
    public function __construct(
        private IriConverterInterface $iriConverter,
        ManagerRegistry $managerRegistry,
        EntityManagerInterface $entityManager,
        ?RequestStack $requestStack = null,
        LoggerInterface $logger = null,
        array $properties = null,
        NameConverterInterface $nameConverter = null,
    ) {
        parent::__construct($managerRegistry, $requestStack, $logger, $properties, $nameConverter);
        $this->entityManager = $entityManager;
    }

    protected function filterProperty(
        string $property,
               $value,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        string $operationName = null,
    ): void {
        if ($property !== 'attributes.text') {
            return;
        }

        $value = (array) $value;

        $rootAlias = $queryBuilder->getRootAliases()[0];

        $attributeValueAlias = 'av';

        $queryBuilder
            ->join($rootAlias . '.attributes', $attributeValueAlias)
        ;

        $attributeValues=[];
        foreach ($value as $index => $attributeValue) {
            $productAttributeValue = $this->entityManager->getRepository(ProductAttributeValue::class)->findOneBy(['text' => $attributeValue]);
            $productAttribute=$productAttributeValue->getAttribute();
            if(!isset($attributeValues[$productAttribute->getCode()])||!isset($attributeValues[$productAttribute->getCode()][$productAttributeValue->getValue()])){
                $attributeValues[$productAttribute->getCode()][$productAttributeValue->getValue()]=$productAttributeValue->getValue();
            }
        }

        $k=0;
        $orConditions = [];
        $parameters = [];
        foreach($attributeValues as $attributeValueKey => $attributeValue){
            $k++;
            $attributeValueAlias = 'av_'.$k;
            $queryBuilder
                ->join($rootAlias . '.attributes', $attributeValueAlias)
            ;
            foreach ($attributeValue as  $attributeValueKeySecond => $attributeValueSecond) {
                if(sizeof($attributeValue)===1) {
                    $parameterName = $queryNameGenerator->generateParameterName($property);
                    $queryBuilder
                        ->andWhere(sprintf(':%s = %s.text', $parameterName, $attributeValueAlias))
                        ->setParameter($parameterName, $attributeValueSecond);
                }else{
                    $parameterName = $queryNameGenerator->generateParameterName($property);
                    $orConditions[$k][] = sprintf('%s.text = :%s', $attributeValueAlias, $parameterName);
                    $parameters[$parameterName] = $attributeValueSecond;
                }
            }
        }

        if (!empty($orConditions)) {
            foreach ($parameters as $parameterName => $value) {
                $queryBuilder->setParameter($parameterName, $value);
            }

            foreach ($orConditions as $orCondition => $value) {
                $queryBuilder->andWhere(implode(' OR ', $value));
            }
        }
    }

    public function getDescription(string $resourceClass): array
    {
        return [
            'attributes.text' => [
                'type' => 'string',
                'required' => false,
                'property' => 'attributes.text',
                'schema' => [
                    'type' => 'string',
                ],
            ],
            'attributes.text[]' => [
                'type' => 'string',
                'required' => false,
                'property' => 'attributes.text',
                'is_collection' => true,
            ],
        ];
    }
}
