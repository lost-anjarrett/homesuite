<?php

namespace App\Entity;

use App\Repository\DinnerRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DinnerRepository::class)]
class Dinner extends Meal
{
    public function getType(): string
    {
        return 'dinner';
    }
}
