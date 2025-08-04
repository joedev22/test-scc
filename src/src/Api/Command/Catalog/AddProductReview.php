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

namespace App\Api\Command\Catalog;

use Sylius\Bundle\ApiBundle\Command\CustomerEmailAwareInterface;
use Sylius\Bundle\ApiBundle\Command\IriToIdentifierConversionAwareInterface;

/** @experimental */
class AddProductReview implements IriToIdentifierConversionAwareInterface, CustomerEmailAwareInterface
{
    /**
     * @psalm-immutable
     *
     * @var string|null
     */
    public $title;

    /**
     * @psalm-immutable
     *
     * @var int|null
     */
    public $rating;

    /**
     * @psalm-immutable
     *
     * @var string|null
     */
    public $comment;

    /**
     * @psalm-immutable
     *
     * @var string
     */
    public $productCode;

    /**
     * @psalm-immutable
     *
     * @var string|null
     */
    public $email;

    /**
     * @psalm-immutable
     *
     * @var bool|null
     */
    public $iRecommend;

    public function __construct(
        ?string $title,
        ?int $rating,
        ?string $comment,
        string $productCode,
        ?string $email = null,
        bool $iRecommend = false,
    ) {
        $this->title = $title;
        $this->rating = $rating;
        $this->comment = $comment;
        $this->productCode = $productCode;
        $this->email = $email;
        $this->iRecommend = $iRecommend;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = $email;
    }
}
