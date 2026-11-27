<?php

namespace App\Controller;

use App\Entity\Menu;
use App\Entity\User;
use App\Form\PlanningType;
use App\Service\MenuService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/menu', name: 'menu_')]
class MenuController extends AbstractController
{
    /** Navigation is limited to about one year back and forth. */
    private const MAX_OFFSET = 366;

    #[Route('/', name: 'home', methods: ['GET', 'POST'])]
    public function home(
        Request $request,
        EntityManagerInterface $manager,
        MenuService $menuService,
        #[CurrentUser] User $user,
    ): Response {
        $menu = $user->getHouse()->getMenu();
        if ($menu === null) {
            $menu = new Menu();
            $user->getHouse()->setMenu($menu);
            $manager->persist($menu);
            $manager->flush();
        }

        $offset = $request->query->filter('offset', 0, \FILTER_VALIDATE_INT, ['flags' => \FILTER_NULL_ON_FAILURE]) ?? 0;
        $offset = max(-self::MAX_OFFSET, min(self::MAX_OFFSET, $offset));
        $startFrom = (new \DateTime('today'))->modify(sprintf('%+d days', $offset));
        $plannedDays = $menuService->getMenuDays($menu, $startFrom);

        $form = $this->createForm(PlanningType::class, ['days' => $plannedDays], [
            'action' => $this->generateUrl('menu_home', ['offset' => $offset]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                foreach ($form->getData()['days'] as $day) {
                    foreach ($day->getMeals() as $meal) {
                        $meal->setCreator($meal->getCreator() ?? $user);
                    }
                    $manager->persist($day);
                }
                $manager->flush();

                if ($request->isXmlHttpRequest()) {
                    return new Response('', Response::HTTP_NO_CONTENT);
                }

                return $this->redirectToRoute('menu_home', ['offset' => $offset], Response::HTTP_SEE_OTHER);
            }

            if ($request->isXmlHttpRequest()) {
                return $this->json(['errors' => $this->collectErrors($form)], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        return $this->render('menu/index.html.twig', [
            'form' => $form,
            'offset' => $offset,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Errors keyed by the HTML id of the field they belong to ("" for errors not tied to a field),
     * so the autosave script can show each one under its field.
     *
     * @return array<string, list<string>>
     */
    private function collectErrors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin();
            $errors[$origin === null || $origin->isRoot() ? '' : $this->fieldId($origin)][] = $error->getMessage();
        }

        return $errors;
    }

    /** Same rule as Symfony's BaseType: parent id + "_" + name. */
    private function fieldId(FormInterface $field): string
    {
        $names = [];
        for ($f = $field; $f !== null; $f = $f->getParent()) {
            $names[] = $f->getName();
        }

        return implode('_', array_reverse($names));
    }
}
