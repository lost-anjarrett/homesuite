<?php

namespace App\Controller;

use App\Entity\Freezer;
use App\Entity\FreezerItem;
use App\Entity\User;
use App\Form\FreezerItemType;
use App\Form\NameType;
use App\Security\HouseVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/freezer', name: 'freezer_')]
class FreezerController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(#[CurrentUser] User $user): Response
    {
        $freezers = $user->getHouse()->getFreezers();

        // Only one freezer: go straight to it
        if (\count($freezers) === 1) {
            return $this->redirectToRoute('freezer_freezer', ['id' => $freezers->first()->getId()]);
        }

        return $this->render('freezer/index.html.twig', ['house' => $user->getHouse()]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function newFreezer(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $freezer = new Freezer();
        $form = $this->createForm(NameType::class, $freezer, ['data_class' => Freezer::class]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->getHouse()->addFreezer($freezer);
            $manager->persist($freezer);
            $manager->flush();
            $this->addFlash('success', 'Freezer created');

            return $this->redirectToRoute('freezer_freezer', ['id' => $freezer->getId()]);
        }

        return $this->render('freezer/new-freezer.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'freezer', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function freezer(Freezer $freezer): Response
    {
        return $this->render('freezer/freezer.html.twig', ['freezer' => $freezer]);
    }

    #[Route('/{id}/item/add', name: 'item_add', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function addItem(Freezer $freezer, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $item = new FreezerItem();
        $item->setFreezer($freezer);
        $item->setCreator($user);
        $item->setDateExpiry(new \DateTime('today'));

        $form = $this->createForm(FreezerItemType::class, $item, [
            'action' => $this->generateUrl('freezer_item_add', ['id' => $freezer->getId()]),
            'freezers' => $user->getHouse()->getFreezers(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->persist($item);
            $manager->flush();
            $this->addFlash('success', 'New item added to freezer');

            return $this->redirectToRoute('freezer_freezer', ['id' => $item->getFreezer()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('freezer/item-form.html.twig', [
            'form' => $form,
            'freezer' => $freezer,
            'item' => $item,
            'title' => 'Add an item',
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/item/{id}/update', name: 'item_update', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'item')]
    public function updateItem(FreezerItem $item, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(FreezerItemType::class, $item, [
            'action' => $this->generateUrl('freezer_item_update', ['id' => $item->getId()]),
            'freezers' => $user->getHouse()->getFreezers(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Quantity at zero means the item is gone
            if ($item->getQuantity() === 0) {
                $item->setDateRemoval(new \DateTime());
                $this->addFlash('success', 'Item removed');
            } else {
                $this->addFlash('success', 'Item updated');
            }
            $manager->flush();

            return $this->redirectToRoute('freezer_freezer', ['id' => $item->getFreezer()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('freezer/item-form.html.twig', [
            'form' => $form,
            'freezer' => $item->getFreezer(),
            'item' => $item,
            'title' => 'Update item',
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/item/{id}/remove', name: 'item_remove', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'item')]
    public function removeItem(FreezerItem $item, Request $request, EntityManagerInterface $manager): Response
    {
        // Checked here rather than with #[IsCsrfTokenValid]: that attribute runs before #[IsGranted]
        // and its failure redirects to the login page instead of answering 403.
        if (!$this->isCsrfTokenValid('remove-item-'.$item->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $item->setDateRemoval(new \DateTime());
        $manager->flush();
        $this->addFlash('success', 'Item removed');

        return $this->redirectToRoute('freezer_freezer', ['id' => $item->getFreezer()->getId()], Response::HTTP_SEE_OTHER);
    }
}
