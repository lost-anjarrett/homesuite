<?php

namespace App\Entity;

use App\Repository\BreakfastRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BreakfastRepository::class)]
class Breakfast extends Meal
{
    public function getType(): string
    {
        return 'breakfast';
    }
}
