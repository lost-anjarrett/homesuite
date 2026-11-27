<?php

namespace App\Controller;

use App\Entity\House;
use App\Entity\User;
use App\Form\NameType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class HouseController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(#[CurrentUser] User $user): Response
    {
        return $this->render('house/index.html.twig', ['house' => $user->getHouse()]);
    }

    #[Route('/new-house', name: 'new_house', methods: ['GET', 'POST'])]
    public function newHouse(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        if ($user->getHouse() !== null) {
            return $this->redirectToRoute('home');
        }

        $house = new House();
        $form = $this->createForm(NameType::class, $house, ['data_class' => House::class]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $house->addHabitant($user);
            $manager->persist($house);
            $manager->flush();
            $this->addFlash('success', 'Welcome home!');

            return $this->redirectToRoute('home');
        }

        return $this->render('house/new.html.twig', ['form' => $form]);
    }
}
