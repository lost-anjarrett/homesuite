<?php

namespace App\Entity;

use App\Repository\LunchRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LunchRepository::class)]
class Lunch extends Meal
{
    public function getType(): string
    {
        return 'lunch';
    }
}
