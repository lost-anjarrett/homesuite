<?php

namespace App\Controller;

use App\Entity\Freezer;
use App\Entity\House;
use App\Entity\Rack;
use App\Entity\User;
use App\Form\NameType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

class HouseController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(#[CurrentUser] User $user): Response
    {
        return $this->render('house/index.html.twig', [
            'house' => $user->getHouse(),
            'rename_form' => $this->renameForm($user->getHouse()),
        ]);
    }

    #[Route('/house/rename', name: 'house_rename', methods: ['POST'])]
    public function rename(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $house = $user->getHouse();
        $form = $this->renameForm($house);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->flush();
            $this->addFlash('success', 'flash.house_renamed');
        } else {
            $manager->refresh($house);
            $this->addFlash('error', 'flash.name_invalid');
        }

        return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
    }

    private function renameForm(House $house): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('house', NameType::class, $house, [
            'data_class' => House::class,
            'action' => $this->generateUrl('house_rename'),
        ]);
    }

    #[Route('/new-house', name: 'new_house', methods: ['GET', 'POST'])]
    public function newHouse(Request $request, EntityManagerInterface $manager, TranslatorInterface $translator, #[CurrentUser] User $user): Response
    {
        if ($user->getHouse() !== null) {
            return $this->redirectToRoute('home');
        }

        $house = new House();
        $form = $this->createForm(NameType::class, $house, ['data_class' => House::class]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $house->addHabitant($user);
            $house->setOwner($user);
            // Ready to use: one freezer with a first rack
            $freezer = (new Freezer())->setName($translator->trans('nav.freezer'));
            $freezer->addRack((new Rack())->setName($translator->trans('rack.default_name', ['number' => 1])));
            $house->addFreezer($freezer);
            $manager->persist($house);
            $manager->persist($freezer);
            $manager->flush();
            $this->addFlash('success', 'flash.house_created');

            return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('house/new.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/settings/locale', name: 'settings_locale', methods: ['POST'])]
    public function changeLocale(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('settings-locale', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $locale = $request->getPayload()->getString('locale');
        if (\in_array($locale, User::LOCALES, true)) {
            $user->setLocale($locale);
            $manager->flush();
        }

        return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
    }
}
