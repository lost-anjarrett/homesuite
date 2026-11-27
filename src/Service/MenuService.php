<?php

namespace App\Service;

use App\Entity\Breakfast;
use App\Entity\Day;
use App\Entity\Dinner;
use App\Entity\Lunch;
use App\Entity\Menu;

class MenuService
{
    public const DAYS_SHOWN = 8;

    /**
     * The planning shown from $startFrom: already planned days, completed with new empty days.
     *
     * @return list<Day> sorted by date
     */
    public function getMenuDays(Menu $menu, \DateTimeInterface $startFrom): array
    {
        $start = \DateTime::createFromInterface($startFrom)->setTime(0, 0);

        $daysByDate = [];
        foreach ($menu->getPlannedDays($start) as $day) {
            $daysByDate[$day->getDate()->format('Y-m-d')] = $day;
        }

        for ($i = 0; $i < self::DAYS_SHOWN; ++$i) {
            $date = (clone $start)->modify("+$i days");
            $daysByDate[$date->format('Y-m-d')] ??= $this->createDay($menu, $date);
        }

        ksort($daysByDate);

        return array_values($daysByDate);
    }

    private function createDay(Menu $menu, \DateTime $date): Day
    {
        $day = new Day();
        $day->setMenu($menu);
        $day->setDate($date);
        $day->addMeal(new Breakfast());
        $day->addMeal(new Lunch());
        $day->addMeal(new Dinner());

        return $day;
    }
}
