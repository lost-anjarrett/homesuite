<?php

namespace App\Controller;

use App\Entity\Freezer;
use App\Entity\FreezerItem;
use App\Entity\Rack;
use App\Entity\User;
use App\Form\FreezerItemType;
use App\Form\NameType;
use App\Form\RackNameType;
use App\Repository\FreezerItemRepository;
use App\Security\HouseVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/freezer', name: 'freezer_')]
class FreezerController extends AbstractController
{
    /** Pseudo rack showing what to eat soon, all racks together */
    public const VIEW_SOON = 'soon';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(#[CurrentUser] User $user): Response
    {
        $freezers = $user->getHouse()->getFreezers();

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
            $freezer->addRack((new Rack())->setName($this->translator->trans('rack.default_name', ['number' => 1])));
            $manager->persist($freezer);
            $manager->flush();
            $this->addFlash('success', 'flash.freezer_created');

            return $this->redirectToRoute('freezer_racks', ['id' => $freezer->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('freezer/new-freezer.html.twig', ['form' => $form], $this->statusFor($form->isSubmitted()));
    }

    #[Route('/{id}', name: 'freezer', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function freezer(Freezer $freezer, Request $request): Response
    {
        $view = $request->query->getString('rack');
        $toEatSoon = $freezer->getItemsToEatSoon();

        if ($view === self::VIEW_SOON) {
            $rack = null;
            $items = $toEatSoon;
        } else {
            $rack = $this->findRack($freezer, $view) ?? $freezer->getRacks()->first() ?: null;
            $items = $rack?->getActualItems()->toArray() ?? [];
        }

        return $this->render('freezer/freezer.html.twig', [
            'freezer' => $freezer,
            'rack' => $rack,
            'items' => $items,
            'to_eat_soon' => $toEatSoon,
            'view_soon' => $view === self::VIEW_SOON,
        ]);
    }

    #[Route('/{id}/racks', name: 'racks', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function racks(Freezer $freezer, Request $request, EntityManagerInterface $manager): Response
    {
        $newRack = (new Rack())->setName($this->translator->trans('rack.default_name', ['number' => \count($freezer->getRacks()) + 1]));
        $addForm = $this->createForm(RackNameType::class, $newRack);
        $addForm->handleRequest($request);

        if ($addForm->isSubmitted() && $addForm->isValid()) {
            $freezer->addRack($newRack);
            $manager->persist($newRack);
            $manager->flush();
            $this->addFlash('success', 'flash.rack_added');

            return $this->redirectToRoute('freezer_racks', ['id' => $freezer->getId()], Response::HTTP_SEE_OTHER);
        }

        $renameForms = [];
        foreach ($freezer->getRacks() as $rack) {
            $renameForms[$rack->getId()] = $this->container->get('form.factory')
                ->createNamed('rack_'.$rack->getId(), RackNameType::class, $rack, [
                    'action' => $this->generateUrl('freezer_rack_rename', ['id' => $rack->getId()]),
                ])
                ->createView();
        }

        return $this->render('freezer/racks.html.twig', [
            'freezer' => $freezer,
            'add_form' => $addForm,
            'rename_forms' => $renameForms,
            'freezer_form' => $this->freezerNameForm($freezer)->createView(),
        ], $this->statusFor($addForm->isSubmitted()));
    }

    #[Route('/{id}/rename', name: 'rename', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function renameFreezer(Freezer $freezer, Request $request, EntityManagerInterface $manager): Response
    {
        $form = $this->freezerNameForm($freezer);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->flush();
            $this->addFlash('success', 'flash.freezer_renamed');
        } else {
            $manager->refresh($freezer);
            $this->addFlash('error', 'flash.name_invalid');
        }

        return $this->redirectToRoute('freezer_racks', ['id' => $freezer->getId()], Response::HTTP_SEE_OTHER);
    }

    private function freezerNameForm(Freezer $freezer): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('freezer', NameType::class, $freezer, [
            'data_class' => Freezer::class,
            'action' => $this->generateUrl('freezer_rename', ['id' => $freezer->getId()]),
        ]);
    }

    #[Route('/rack/{id}/rename', name: 'rack_rename', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'rack')]
    public function renameRack(Rack $rack, Request $request, EntityManagerInterface $manager): Response
    {
        $form = $this->container->get('form.factory')->createNamed('rack_'.$rack->getId(), RackNameType::class, $rack);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->flush();
            $this->addFlash('success', 'flash.rack_renamed');
        } else {
            $manager->refresh($rack);
            $this->addFlash('error', 'flash.rack_name_invalid');
        }

        return $this->redirectToRoute('freezer_racks', ['id' => $rack->getFreezer()->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/rack/{id}/delete', name: 'rack_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'rack')]
    public function deleteRack(Rack $rack, Request $request, EntityManagerInterface $manager): Response
    {
        $this->denyUnlessCsrf('delete-rack-'.$rack->getId(), $request);
        $freezer = $rack->getFreezer();

        // Never lose items: only empty racks (history included) can go, and a freezer keeps at least one rack
        if (!$rack->getItems()->isEmpty() || \count($freezer->getRacks()) <= 1) {
            $this->addFlash('error', 'flash.rack_not_empty');
        } else {
            $freezer->removeRack($rack);
            $manager->remove($rack);
            $manager->flush();
            $this->addFlash('success', 'flash.rack_deleted');
        }

        return $this->redirectToRoute('freezer_racks', ['id' => $freezer->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/item/add', name: 'item_add', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'freezer')]
    public function addItem(
        Freezer $freezer,
        Request $request,
        EntityManagerInterface $manager,
        FreezerItemRepository $items,
        #[CurrentUser] User $user,
    ): Response {
        $item = new FreezerItem();
        $item->setCreator($user);
        $item->setQuantity(1);
        $item->setUnit('persons');
        $item->setDateExpiry(new \DateTime('today'));
        $item->setRack($this->findRack($freezer, $request->query->getString('rack')) ?? $freezer->getRacks()->first() ?: null);

        $form = $this->createForm(FreezerItemType::class, $item, [
            'racks' => $freezer->getRacks(),
            'add_another' => $request->query->getBoolean('again'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->persist($item);
            $manager->flush();
            $this->addFlash('success', $this->translator->trans('flash.item_added', [
                'item' => $item->getDescription(),
                'rack' => $item->getRack()->getName(),
            ]));

            if ($form->get('addAnother')->getData()) {
                return $this->redirectToRoute('freezer_item_add', [
                    'id' => $freezer->getId(),
                    'rack' => $item->getRack()->getId(),
                    'again' => 1,
                ], Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('freezer_freezer', ['id' => $freezer->getId(), 'rack' => $item->getRack()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('freezer/item-form.html.twig', [
            'form' => $form,
            'freezer' => $freezer,
            'item' => $item,
            'suggestions' => $items->findPastDescriptions($user->getHouse()),
        ], $this->statusFor($form->isSubmitted()));
    }

    #[Route('/item/{id}/update', name: 'item_update', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'item')]
    public function updateItem(FreezerItem $item, Request $request, EntityManagerInterface $manager): Response
    {
        $freezer = $item->getFreezer();
        $form = $this->createForm(FreezerItemType::class, $item, ['racks' => $freezer->getRacks()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Quantity at zero means the item is gone
            if ($item->getQuantity() === 0) {
                $item->setDateRemoval(new \DateTime());
                $this->addFlash('success', 'flash.item_removed');
            } else {
                $this->addFlash('success', 'flash.item_updated');
            }
            $manager->flush();

            return $this->redirectToRoute('freezer_freezer', ['id' => $freezer->getId(), 'rack' => $item->getRack()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('freezer/item-form.html.twig', [
            'form' => $form,
            'freezer' => $freezer,
            'item' => $item,
            'suggestions' => [],
        ], $this->statusFor($form->isSubmitted()));
    }

    /**
     * The +/- buttons of the item list. Answers the item row only (a Turbo Frame); an empty frame once the
     * quantity reaches 0 and the item leaves the freezer.
     */
    #[Route('/item/{id}/quantity', name: 'item_quantity', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'item')]
    public function changeQuantity(FreezerItem $item, Request $request, EntityManagerInterface $manager): Response
    {
        $this->denyUnlessCsrf('item-quantity', $request);

        if ($item->getDateRemoval() === null) {
            $direction = $request->getPayload()->getString('direction') === 'down' ? -1 : 1;
            $item->setQuantity(max(0, $item->getQuantity() + $direction * $item->getQuantityStep()));
            if ($item->getQuantity() === 0) {
                $item->setDateRemoval(new \DateTime());
            }
            $manager->flush();
        }

        return $this->render('freezer/_item_row.html.twig', ['item' => $item, 'frame' => true]);
    }

    #[Route('/item/{id}/remove', name: 'item_remove', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'item')]
    public function removeItem(FreezerItem $item, Request $request, EntityManagerInterface $manager): Response
    {
        // Checked here rather than with #[IsCsrfTokenValid]: that attribute runs before #[IsGranted]
        // and its failure redirects to the login page instead of answering 403.
        $this->denyUnlessCsrf('remove-item-'.$item->getId(), $request);

        $item->setDateRemoval(new \DateTime());
        $manager->flush();
        $this->addFlash('success', 'flash.item_removed');

        return $this->redirectToRoute('freezer_freezer', ['id' => $item->getFreezer()->getId(), 'rack' => $item->getRack()->getId()], Response::HTTP_SEE_OTHER);
    }

    private function findRack(Freezer $freezer, string $id): ?Rack
    {
        foreach ($freezer->getRacks() as $rack) {
            if ((string) $rack->getId() === $id) {
                return $rack;
            }
        }

        return null;
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function statusFor(bool $submitted): Response
    {
        return new Response(status: $submitted ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
