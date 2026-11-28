<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangeEmailType;
use App\Form\ChangePasswordType;
use App\Form\ProfileType;
use App\Repository\UserRepository;
use App\Service\AppMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/profile', name: 'profile')]
class ProfileController extends AbstractController
{
    /** An email change link works for one day (UriSigner reads a bare int as an absolute timestamp) */
    private const EMAIL_LINK_LIFETIME = 'P1D';

    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function profile(
        Request $request,
        EntityManagerInterface $manager,
        UserPasswordHasherInterface $hasher,
        UserRepository $users,
        UriSigner $signer,
        AppMailer $mailer,
        TranslatorInterface $translator,
        #[CurrentUser] User $user,
    ): Response {
        $factory = $this->container->get('form.factory');
        $profileForm = $factory->createNamed('profile', ProfileType::class, $user);
        $passwordForm = $factory->createNamed('password', ChangePasswordType::class);
        $emailForm = $factory->createNamed('email', ChangeEmailType::class);

        $profileForm->handleRequest($request);
        if ($profileForm->isSubmitted()) {
            if ($profileForm->isValid()) {
                $manager->flush();
                $this->addFlash('success', 'flash.profile_saved');

                return $this->redirectToRoute('profile', status: Response::HTTP_SEE_OTHER);
            }
            $manager->refresh($user);
        }

        $passwordForm->handleRequest($request);
        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $passwordForm->get('plainPassword')->getData()));
            $manager->flush();
            $this->addFlash('success', 'flash.password_changed');

            return $this->redirectToRoute('profile', status: Response::HTTP_SEE_OTHER);
        }

        $emailForm->handleRequest($request);
        if ($emailForm->isSubmitted()) {
            $newEmail = mb_strtolower(trim((string) $emailForm->get('newEmail')->getData()));
            if ($newEmail === $user->getEmail() || $users->findOneBy(['email' => $newEmail]) !== null) {
                $emailForm->get('newEmail')->addError(new FormError($translator->trans('profile.email_taken')));
            }

            if ($emailForm->isValid()) {
                $url = $signer->sign($this->generateUrl('profile_email_confirm', [
                    'user' => $user->getId(),
                    'email' => $newEmail,
                ], UrlGeneratorInterface::ABSOLUTE_URL), new \DateInterval(self::EMAIL_LINK_LIFETIME));
                $mailer->sendEmailChangeConfirmation($user, $newEmail, $url);
                $this->addFlash('success', $translator->trans('flash.email_change_sent', ['email' => $newEmail]));

                return $this->redirectToRoute('profile', status: Response::HTTP_SEE_OTHER);
            }
        }

        $submitted = $profileForm->isSubmitted() || $passwordForm->isSubmitted() || $emailForm->isSubmitted();

        return $this->render('profile/index.html.twig', [
            'profile_form' => $profileForm,
            'password_form' => $passwordForm,
            'email_form' => $emailForm,
        ], new Response(status: $submitted ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * The link of the email change confirmation, signed and time-limited.
     */
    #[Route('/email/confirm', name: '_email_confirm', methods: ['GET'])]
    public function confirmEmail(Request $request, UriSigner $signer, UserRepository $users, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        if (!$signer->checkRequest($request) || $request->query->getInt('user') !== $user->getId()) {
            $this->addFlash('error', 'flash.email_link_invalid');

            return $this->redirectToRoute('profile');
        }

        $newEmail = $request->query->getString('email');
        if ($users->findOneBy(['email' => $newEmail]) !== null) {
            $this->addFlash('error', 'profile.email_taken');

            return $this->redirectToRoute('profile');
        }

        $user->setEmail($newEmail);
        $manager->flush();
        $this->addFlash('success', 'flash.email_changed');

        return $this->redirectToRoute('profile');
    }
}
