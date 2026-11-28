<?php

namespace App\Controller;

use App\Entity\Menu;
use App\Entity\User;
use App\Service\MenuService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/menu', name: 'menu_')]
class MenuController extends AbstractController
{
    /** Navigation is limited to about one year back and forth. */
    private const MAX_DAYS_AWAY = 366;

    /** Meal fields the page can save, one at a time */
    private const FIELDS = ['description', 'notes', 'recipeUrl'];

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(Request $request, EntityManagerInterface $manager, MenuService $menuService, #[CurrentUser] User $user): Response
    {
        $menu = $this->menuOf($user, $manager);

        // Today first by default. The page is tied to an absolute date, never to "today": a tab left open
        // for days must keep saving onto the days it displays (each field carries its own date).
        $today = new \DateTime('today');
        $first = $this->date((string) $request->query->get('from', '')) ?? clone $today;

        $days = [];
        foreach ($menuService->getDays($menu, $first) as $day) {
            $meals = [];
            foreach (array_keys(MenuService::MEAL_TYPES) as $type) {
                $meals[$type] = $menuService->mealOf($day, $type);
            }
            $days[] = ['date' => $day->getDate(), 'meals' => $meals];
        }

        return $this->render('menu/index.html.twig', [
            'days' => $days,
            'first' => $first,
            'last' => (clone $first)->modify('+'.(MenuService::DAYS_SHOWN - 1).' days'),
            'previous' => (clone $first)->modify('-'.MenuService::STEP.' days'),
            'next' => (clone $first)->modify('+'.MenuService::STEP.' days'),
            'today' => $today,
        ]);
    }

    /**
     * Saves ONE field of ONE meal. Two people editing the same week never overwrite each other's other fields.
     * 204 when saved, 422 with {"error": "..."} when the value is invalid.
     */
    #[Route('/meal', name: 'meal_save', methods: ['POST'])]
    public function saveMeal(
        Request $request,
        EntityManagerInterface $manager,
        MenuService $menuService,
        ValidatorInterface $validator,
        #[CurrentUser] User $user,
    ): Response {
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid('menu-meal', $payload->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $date = $this->date($payload->getString('date'));
        $type = $payload->getString('type');
        $field = $payload->getString('field');
        if ($date === null || !isset(MenuService::MEAL_TYPES[$type]) || !\in_array($field, self::FIELDS, true)) {
            return new JsonResponse(['error' => 'Bad request'], Response::HTTP_BAD_REQUEST);
        }

        $value = trim($payload->getString('value'));
        $value = $value === '' ? null : $value;
        if ($field === 'recipeUrl' && $value !== null && !preg_match('~^https?://~i', $value)) {
            $value = 'https://'.$value;
        }

        $menu = $this->menuOf($user, $manager);
        $day = $menuService->findOrCreateDay($menu, $date);
        $meal = $menuService->mealOf($day, $type);
        $meal->{'set'.ucfirst($field)}($value);
        $meal->setCreator($meal->getCreator() ?? $user);

        $violations = $validator->validateProperty($meal, $field);
        if (\count($violations) > 0) {
            $manager->detach($meal);

            return new JsonResponse(['error' => $violations[0]->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $manager->persist($day);
        $manager->flush();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    private function menuOf(User $user, EntityManagerInterface $manager): Menu
    {
        $menu = $user->getHouse()->getMenu();
        if ($menu === null) {
            $menu = new Menu();
            $user->getHouse()->setMenu($menu);
            $manager->persist($menu);
            $manager->flush();
        }

        return $menu;
    }

    /**
     * A Y-m-d date within about one year around today, null otherwise.
     */
    private function date(string $value): ?\DateTime
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        $daysAway = abs((int) (new \DateTime('today'))->diff($date)->format('%r%a'));

        return $daysAway <= self::MAX_DAYS_AWAY ? $date : null;
    }
}
