<?php

namespace App\Entity;

/**
 * Anything that belongs to one house: access is granted to that house's habitants only.
 */
interface HouseOwnedInterface
{
    public function getHouse(): ?House;
}
