<?php

namespace App\Service;

use App\Entity\Invitation;
use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;

/**
 * Every email the application sends, each in the language of its reader.
 */
class AppMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
        #[Autowire('%env(MAILER_FROM)%')]
        private readonly string $from,
    ) {
    }

    /** The invitee has no account yet: the email is in the inviter's language. */
    public function sendInvitation(Invitation $invitation, string $token, string $locale): void
    {
        $this->send(
            $invitation->getEmail(),
            $locale,
            $invitation->isForNewHouse() ? 'email.new_house.subject' : 'email.invitation.subject',
            'email/invitation.html.twig',
            ['invitation' => $invitation, 'token' => $token],
            [
                'house' => (string) $invitation->getHouse()?->getName(),
                'inviter' => $invitation->getInvitedBy()?->getDisplayName() ?? 'Homesuite',
            ],
        );
    }

    public function sendPasswordReset(User $user, ResetPasswordToken $token): void
    {
        $this->send($user->getEmail(), $user->getLocale(), 'email.reset_password.subject', 'email/reset_password.html.twig', [
            'user' => $user,
            'token' => $token->getToken(),
        ]);
    }

    public function sendEmailChangeConfirmation(User $user, string $newEmail, string $signedUrl): void
    {
        $this->send($newEmail, $user->getLocale(), 'email.email_change.subject', 'email/email_change.html.twig', [
            'user' => $user,
            'new_email' => $newEmail,
            'url' => $signedUrl,
        ]);
    }

    /**
     * @param array<string, mixed>  $context
     * @param array<string, string> $subjectParameters
     */
    private function send(string $to, string $locale, string $subjectKey, string $template, array $context, array $subjectParameters = []): void
    {
        // Subject and template are rendered in the reader's language, whatever the current page's language is
        $this->localeSwitcher->runWithLocale($locale, function () use ($to, $locale, $subjectKey, $template, $context, $subjectParameters): void {
            $email = (new TemplatedEmail())
                ->from(new Address($this->from, 'Homesuite'))
                ->to($to)
                ->subject($this->translator->trans($subjectKey, $subjectParameters))
                ->htmlTemplate($template)
                ->locale($locale)
                ->context($context);

            $this->mailer->send($email);
        });
    }
}
