<?php

namespace App\Service;

use App\Entity\Breakfast;
use App\Entity\Day;
use App\Entity\Dinner;
use App\Entity\Lunch;
use App\Entity\Meal;
use App\Entity\Menu;

class MenuService
{
    public const DAYS_SHOWN = 7;

    /** Meal types in display order, with their class */
    public const MEAL_TYPES = [
        'breakfast' => Breakfast::class,
        'lunch' => Lunch::class,
        'dinner' => Dinner::class,
    ];

    /** Monday of the week holding $date */
    public static function weekStart(\DateTimeInterface $date): \DateTime
    {
        return \DateTime::createFromInterface($date)->setTime(0, 0)->modify('monday this week');
    }

    /**
     * The 7 days from $monday: planned days from the database, completed with unsaved empty ones.
     * Every day has its three meals, in MEAL_TYPES order.
     *
     * @return list<Day>
     */
    public function getWeek(Menu $menu, \DateTimeInterface $monday): array
    {
        $start = \DateTime::createFromInterface($monday)->setTime(0, 0);
        $end = (clone $start)->modify('+'.self::DAYS_SHOWN.' days');

        $planned = [];
        foreach ($menu->getPlannedDays($start) as $day) {
            if ($day->getDate() < $end) {
                $planned[$day->getDate()->format('Y-m-d')] ??= $day;
            }
        }

        $week = [];
        for ($i = 0; $i < self::DAYS_SHOWN; ++$i) {
            $date = (clone $start)->modify("+$i days");
            $day = $planned[$date->format('Y-m-d')] ?? (new Day())->setMenu($menu)->setDate($date);
            foreach (array_keys(self::MEAL_TYPES) as $type) {
                $this->mealOf($day, $type);
            }
            $week[] = $day;
        }

        return $week;
    }

    /**
     * The day of the menu at $date, created (not yet flushed) when nothing is planned yet.
     */
    public function findOrCreateDay(Menu $menu, \DateTimeInterface $date): Day
    {
        $start = \DateTime::createFromInterface($date)->setTime(0, 0);
        foreach ($menu->getPlannedDays($start) as $day) {
            if ($day->getDate()->format('Y-m-d') === $start->format('Y-m-d')) {
                return $day;
            }
        }

        $day = (new Day())->setDate($start);
        $menu->addDay($day);

        return $day;
    }

    /**
     * The meal of that type in the day, added when missing.
     */
    public function mealOf(Day $day, string $type): Meal
    {
        foreach ($day->getMeals() as $meal) {
            if ($meal->getType() === $type) {
                return $meal;
            }
        }

        $class = self::MEAL_TYPES[$type] ?? throw new \InvalidArgumentException("Unknown meal type \"$type\".");
        $meal = new $class();
        $day->addMeal($meal);

        return $meal;
    }
}
