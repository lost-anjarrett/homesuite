<?php

namespace App\Entity;

use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Creation and update dates, filled by Doctrine lifecycle callbacks.
 * Entities using it must carry #[ORM\HasLifecycleCallbacks].
 */
trait DefaultDatetimeTrait
{
    #[ORM\Column(type: Types::DATETIME_MUTABLE, options: ['default' => new CurrentTimestamp()])]
    protected ?\DateTime $dateCreation = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, options: ['default' => new CurrentTimestamp()])]
    protected ?\DateTime $dateUpdate = null;

    public function getInsertDate(): ?\DateTime
    {
        return $this->dateCreation;
    }

    #[ORM\PrePersist]
    public function setInsertDate(): static
    {
        $this->dateCreation = new \DateTime();

        return $this;
    }

    public function getUpdateDate(): ?\DateTime
    {
        return $this->dateUpdate;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function setUpdateDate(): static
    {
        $this->dateUpdate = new \DateTime();

        return $this;
    }
}
