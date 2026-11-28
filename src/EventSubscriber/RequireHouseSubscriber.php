<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Logged-in users without a house are sent to the house creation page,
 * so controllers can rely on $user->getHouse() being set.
 */
final class RequireHouseSubscriber implements EventSubscriberInterface
{
    /** Pages that make sense without a house: create or join one, account, security */
    private const ALLOWED_ROUTES = ['new_house', 'invitation_accept', 'profile', 'profile_email_confirm', 'settings_locale'];
    private const ALLOWED_PREFIXES = ['_', 'app_', 'admin_'];

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // after the firewall (priority 8) so the user is known
        return [KernelEvents::REQUEST => ['onKernelRequest', 0]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = (string) $event->getRequest()->attributes->get('_route');
        if ($route === '' || \in_array($route, self::ALLOWED_ROUTES, true)) {
            return;
        }
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return;
            }
        }

        $user = $this->security->getUser();
        if ($user instanceof User && $user->getHouse() === null) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('new_house')));
        }
    }
}
