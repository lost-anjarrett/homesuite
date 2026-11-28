<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Pages are shown in the logged-in user's language; anonymous visitors get the browser's (fr or en).
 */
final class LocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // The user is only known after the firewall (priority 8), but the translator already took the request
        // locale at priority 15: the LocaleSwitcher updates it (and \Locale, used by Twig date formatting).
        return [KernelEvents::REQUEST => ['onKernelRequest', 4]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $user = $this->security->getUser();

        $locale = $user instanceof User ? $user->getLocale() : $request->getPreferredLanguage(User::LOCALES);
        if ($locale === null || !\in_array($locale, User::LOCALES, true)) {
            return;
        }

        $request->setLocale($locale);
        $this->localeSwitcher->setLocale($locale);
    }
}
