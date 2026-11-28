<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\EmailFieldType;
use App\Form\NewPasswordType;
use App\Repository\UserRepository;
use App\Service\AppMailer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

#[Route('/reset-password')]
class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(private readonly ResetPasswordHelperInterface $resetPasswordHelper)
    {
    }

    #[Route('', name: 'app_forgot_password_request', methods: ['GET', 'POST'])]
    public function request(Request $request, UserRepository $users, AppMailer $mailer, LoggerInterface $logger): Response
    {
        $form = $this->createForm(EmailFieldType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $users->findOneBy(['email' => mb_strtolower(trim($form->get('email')->getData()))]);

            // Same answer whether the account exists or not: the page must not reveal who has an account
            if ($user instanceof User && $user->isActive()) {
                try {
                    $mailer->sendPasswordReset($user, $this->resetPasswordHelper->generateResetToken($user));
                } catch (ResetPasswordExceptionInterface $e) {
                    // Too many requests: say nothing, the previous email is still valid
                    $logger->info('Password reset not sent: {reason}', ['reason' => $e->getReason()]);
                }
            }

            return $this->redirectToRoute('app_check_email', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('reset_password/request.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/check-email', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig');
    }

    #[Route('/reset/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $manager, ?string $token = null): Response
    {
        if ($token !== null) {
            // Keep the token out of the URL (browser history, referrer)
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_reset_password');
        }

        $token = $this->getTokenFromSession();
        if ($token === null) {
            throw $this->createNotFoundException();
        }

        try {
            /** @var User $user */
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->addFlash('error', 'reset.invalid_link');

            return $this->redirectToRoute('app_forgot_password_request');
        }

        $form = $this->createFormBuilder()->add('plainPassword', NewPasswordType::class)->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->resetPasswordHelper->removeResetRequest($token);
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $manager->flush();
            $this->cleanSessionAfterReset();
            $this->addFlash('success', 'reset.done');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('reset_password/reset.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? 422 : 200));
    }
}
