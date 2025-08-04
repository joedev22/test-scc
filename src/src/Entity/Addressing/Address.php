<?php

declare(strict_types=1);

namespace App\Entity\Addressing;

use App\Utils\Tools;
use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\Address as BaseAddress;

/**
 * @ORM\Entity
 * @ORM\Table(name="sylius_address")
 */
class Address extends BaseAddress
{
    /** @ORM\Column(type="string", nullable=true) */
    private $alias;

    public function getAlias(): ?string
    {
        return $this->alias;
    }

    public function setAlias($alias): void
    {
        $this->alias = $alias;
    }

    /**
     * @ORM\Column(type="string", nullable=true)
     */
    private $code;

    public function getCode()
    {
        return $this->code;
    }

    public function setCode($code)
    {
        $this->code = $code;
        return $this->code;
    }

    public function __construct()
    {
        parent::__construct();
        $this->code = Tools::generateCode('A');
    }
}

