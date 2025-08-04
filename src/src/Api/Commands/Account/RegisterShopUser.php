<?php

/*
 * This file is part of the Sylius package.
 *
 * (c) Paweł Jędrzejewski
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Api\Commands\Account;

use Sylius\Bundle\ApiBundle\Command\Account\RegisterShopUser as BaseRegisterShopUser;

/**
 * @experimental
 */
class RegisterShopUser extends BaseRegisterShopUser
{

    /**
     * @psalm-immutable
     * @var string
     */
    public $phoneNumber;

    /**
     * @psalm-immutable
     * @var string
     */
    public $gender;

    public function __construct(
        string $firstName,
        string $lastName,
        string $email,
        string $password,
        string $phoneNumber,
        string $gender,
        bool $subscribedToNewsletter = false,

    ) {
        $this->gender = $gender;
        $this->phoneNumber = $phoneNumber;

        parent::__construct($firstName, $lastName, $email, $password, $subscribedToNewsletter);
    }
}
