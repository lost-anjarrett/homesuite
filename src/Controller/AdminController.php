<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\HouseRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Super-admin: every house and account of the application.
 */
#[Route('/admin', name: 'admin_')]
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    #[Route('', name: 'home', methods: ['GET'])]
    public function home(UserRepository $users, HouseRepository $houses): Response
    {
        return $this->render('admin/index.html.twig', [
            'users' => $users->findBy([], ['email' => 'ASC']),
            'houses' => $houses->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/user/{id}/active', name: 'user_active', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function toggleActive(User $account, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $admin): Response
    {
        $this->denyUnlessCsrf('admin-active-'.$account->getId(), $request);
        if ($account->getId() === $admin->getId()) {
            $this->addFlash('error', 'admin.not_yourself');
        } else {
            $account->setActive(!$account->isActive());
            $manager->flush();
            $this->addFlash('success', $account->isActive() ? 'admin.activated' : 'admin.deactivated');
        }

        return $this->redirectToRoute('admin_home', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/user/{id}/admin', name: 'user_admin', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function toggleAdmin(User $account, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $admin): Response
    {
        $this->denyUnlessCsrf('admin-role-'.$account->getId(), $request);
        if ($account->getId() === $admin->getId()) {
            $this->addFlash('error', 'admin.not_yourself');
        } else {
            $roles = array_values(array_diff($account->getRoles(), ['ROLE_USER', 'ROLE_ADMIN']));
            if (!\in_array('ROLE_ADMIN', $account->getRoles(), true)) {
                $roles[] = 'ROLE_ADMIN';
            }
            $account->setRoles($roles);
            $manager->flush();
            $this->addFlash('success', 'admin.roles_changed');
        }

        return $this->redirectToRoute('admin_home', status: Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
