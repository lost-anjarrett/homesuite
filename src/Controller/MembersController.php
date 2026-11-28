<?php

namespace App\Controller;

use App\Entity\Invitation;
use App\Entity\User;
use App\Form\EmailFieldType;
use App\Form\RegistrationType;
use App\Repository\InvitationRepository;
use App\Repository\UserRepository;
use App\Security\HouseVoter;
use App\Service\AppMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * House members: invitations (owner), removal and ownership transfer (owner), leaving (members).
 */
class MembersController extends AbstractController
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly UserRepository $users,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/house/members', name: 'house_members', methods: ['GET'])]
    public function members(#[CurrentUser] User $user): Response
    {
        return $this->renderMembers($user);
    }

    /** Owner: invite someone to join the house */
    #[Route('/house/members/invite', name: 'house_invite', methods: ['POST'])]
    public function invite(Request $request, EntityManagerInterface $manager, AppMailer $mailer, #[CurrentUser] User $user): Response
    {
        $house = $user->getHouse();
        $this->denyAccessUnlessGranted(HouseVoter::OWNER, $house);

        $form = $this->inviteForm('house_invite');
        $form->handleRequest($request);
        $email = mb_strtolower(trim((string) $form->get('email')->getData()));

        // After handleRequest(): submitting a form clears the errors added before
        if ($form->isSubmitted()) {
            foreach ($house->getHabitants() as $habitant) {
                if ($habitant->getEmail() === $email) {
                    $form->get('email')->addError(new FormError($this->translator->trans('members.already_member')));
                }
            }
        }

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderMembers($user, inviteForm: $form);
        }

        // A new invitation replaces the pending ones for the same address
        foreach ($this->invitations->findPendingForHouse($house) as $previous) {
            if ($previous->getEmail() === $email) {
                $manager->remove($previous);
            }
        }

        $token = self::newToken();
        $this->sendInvitation(Invitation::toHouse($house, $email, Invitation::hashToken($token), $user), $token, $manager, $mailer, $user);

        return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
    }

    /** Anyone: invite someone to Homesuite, to create their own house */
    #[Route('/invitations/new-house', name: 'invite_new_house', methods: ['POST'])]
    public function inviteNewHouse(Request $request, EntityManagerInterface $manager, AppMailer $mailer, #[CurrentUser] User $user): Response
    {
        $form = $this->inviteForm('invite_new_house');
        $form->handleRequest($request);
        $email = mb_strtolower(trim((string) $form->get('email')->getData()));

        if ($form->isSubmitted() && $this->users->findOneBy(['email' => $email]) !== null) {
            $form->get('email')->addError(new FormError($this->translator->trans('members.already_has_account')));
        }

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderMembers($user, newHouseForm: $form);
        }

        foreach ($this->invitations->findPendingNewHouseBy($user) as $previous) {
            if ($previous->getEmail() === $email) {
                $manager->remove($previous);
            }
        }

        $token = self::newToken();
        $this->sendInvitation(Invitation::toNewHouse($email, Invitation::hashToken($token), $user), $token, $manager, $mailer, $user);

        return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/house/invitation/{id}/cancel', name: 'house_invitation_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function cancelInvitation(Invitation $invitation, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        // A house invitation belongs to the house owner, a new-house one to the person who sent it
        if ($invitation->isForNewHouse()) {
            if ($invitation->getInvitedBy()?->getId() !== $user->getId()) {
                throw $this->createAccessDeniedException();
            }
        } else {
            $this->denyAccessUnlessGranted(HouseVoter::OWNER, $invitation->getHouse());
        }
        $this->denyUnlessCsrf('cancel-invitation-'.$invitation->getId(), $request);

        $manager->remove($invitation);
        $manager->flush();
        $this->addFlash('success', 'flash.invitation_cancelled');

        return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/house/members/{id}/remove', name: 'house_member_remove', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function removeMember(User $member, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $house = $user->getHouse();
        $this->denyAccessUnlessGranted(HouseVoter::OWNER, $house);
        $this->denyUnlessCsrf('remove-member-'.$member->getId(), $request);

        if ($member->getHouse()?->getId() !== $house->getId() || $member->getId() === $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        // The account stays: it just leaves the house (and may create or join another one)
        $house->removeHabitant($member);
        $manager->flush();
        $this->addFlash('success', 'flash.member_removed');

        return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/house/members/{id}/owner', name: 'house_member_owner', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function transferOwnership(User $member, Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $house = $user->getHouse();
        $this->denyAccessUnlessGranted(HouseVoter::OWNER, $house);
        $this->denyUnlessCsrf('owner-'.$member->getId(), $request);

        if ($member->getHouse()?->getId() !== $house->getId()) {
            throw $this->createAccessDeniedException();
        }

        $house->setOwner($member);
        $manager->flush();
        $this->addFlash('success', 'flash.owner_changed');

        return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/house/leave', name: 'house_leave', methods: ['POST'])]
    public function leave(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $this->denyUnlessCsrf('leave-house', $request);
        $house = $user->getHouse();

        // The owner hands the house over first, unless they are the last one in it
        if ($house->isOwnedBy($user) && \count($house->getHabitants()) > 1) {
            $this->addFlash('error', 'flash.owner_cannot_leave');

            return $this->redirectToRoute('house_members', status: Response::HTTP_SEE_OTHER);
        }

        if ($house->isOwnedBy($user)) {
            $house->setOwner(null);
        }
        $house->removeHabitant($user);
        $manager->flush();
        $this->addFlash('success', 'flash.house_left');

        return $this->redirectToRoute('new_house', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * The invitation link. Public: the invitee usually has no account yet.
     */
    #[Route('/invitation/{token}', name: 'invitation_accept', requirements: ['token' => '[A-Za-z0-9_-]{20,100}'], methods: ['GET', 'POST'])]
    public function accept(
        string $token,
        Request $request,
        EntityManagerInterface $manager,
        UserPasswordHasherInterface $hasher,
        Security $security,
    ): Response {
        $invitation = $this->invitations->findPendingByToken($token);
        if ($invitation === null) {
            return $this->render('members/invitation_invalid.html.twig', [], new Response(status: Response::HTTP_NOT_FOUND));
        }

        $current = $this->getUser();
        if ($current instanceof User) {
            return $this->acceptAsLoggedInUser($invitation, $current, $token, $request, $manager);
        }

        // An account exists for this address: log in first, then open the link again
        if ($this->users->findOneBy(['email' => $invitation->getEmail()]) !== null) {
            return $this->render('members/invitation_message.html.twig', [
                'invitation' => $invitation,
                'message' => $this->translator->trans('invitation.login_first', ['email' => $invitation->getEmail()]),
                'link' => $this->generateUrl('app_login'),
                'link_label' => 'login.submit',
            ]);
        }

        $user = (new User())
            ->setEmail($invitation->getEmail())
            ->setLocale($request->getLocale())
            ->setInvitedBy($invitation->getInvitedBy());
        $form = $this->createForm(RegistrationType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            // A new-house invitation creates the account only: the house is created on the next page
            $invitation->getHouse()?->addHabitant($user);
            $invitation->accept($user);
            $manager->persist($user);
            $manager->flush();

            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'flash.welcome');

            return $this->redirectToRoute($invitation->isForNewHouse() ? 'new_house' : 'home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('members/register.html.twig', [
            'invitation' => $invitation,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function acceptAsLoggedInUser(Invitation $invitation, User $current, string $token, Request $request, EntityManagerInterface $manager): Response
    {
        // Someone with an account does not need an invitation to create a house
        if ($invitation->isForNewHouse()) {
            return $this->render('members/invitation_message.html.twig', [
                'invitation' => $invitation,
                'message' => $this->translator->trans('invitation.already_has_account', ['email' => $current->getEmail()]),
                'link' => $this->generateUrl($current->getHouse() ? 'home' : 'new_house'),
                'link_label' => $current->getHouse() ? 'nav.house' : 'house.create',
            ]);
        }

        if ($current->getHouse() !== null) {
            return $this->render('members/invitation_message.html.twig', [
                'invitation' => $invitation,
                'message' => $this->translator->trans('invitation.already_in_house', [
                    'current' => $current->getHouse()->getName(),
                    'house' => $invitation->getHouse()->getName(),
                ]),
                'link' => $this->generateUrl('house_members'),
                'link_label' => 'members.title',
            ]);
        }

        if ($request->isMethod('POST')) {
            $this->denyUnlessCsrf('join-'.$invitation->getId(), $request);
            $invitation->getHouse()->addHabitant($current);
            $invitation->accept($current);
            $manager->flush();
            $this->addFlash('success', 'flash.house_joined');

            return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('members/invitation_join.html.twig', ['invitation' => $invitation, 'token' => $token]);
    }

    private function renderMembers(User $user, ?FormInterface $inviteForm = null, ?FormInterface $newHouseForm = null): Response
    {
        $house = $user->getHouse();
        $failed = $inviteForm !== null || $newHouseForm !== null;

        return $this->render('members/index.html.twig', [
            'house' => $house,
            'invitations' => $this->isGranted(HouseVoter::OWNER, $house) ? $this->invitations->findPendingForHouse($house) : [],
            'new_house_invitations' => $this->invitations->findPendingNewHouseBy($user),
            'invited_people' => $this->users->findBy(['invitedBy' => $user], ['email' => 'ASC']),
            'invite_form' => $inviteForm ?? $this->inviteForm('house_invite'),
            'new_house_form' => $newHouseForm ?? $this->inviteForm('invite_new_house'),
        ], new Response(status: $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Both invitation forms are the same email field, with their own name so errors land on the right one */
    private function inviteForm(string $route): FormInterface
    {
        return $this->container->get('form.factory')->createNamed($route, EmailFieldType::class, null, [
            'action' => $this->generateUrl($route),
        ]);
    }

    private function sendInvitation(Invitation $invitation, string $token, EntityManagerInterface $manager, AppMailer $mailer, User $user): void
    {
        $manager->persist($invitation);
        $manager->flush();
        $mailer->sendInvitation($invitation, $token, $user->getLocale());
        $this->addFlash('success', $this->translator->trans('flash.invitation_sent', ['email' => $invitation->getEmail()]));
    }

    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
