<?php

namespace App\Security;

use App\Entity\HouseOwnedInterface;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants access to anything that belongs to the current user's house.
 *
 * @extends Voter<string, HouseOwnedInterface>
 */
final class HouseVoter extends Voter
{
    public const MEMBER = 'HOUSE_MEMBER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MEMBER && $subject instanceof HouseOwnedInterface;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || $user->getHouse() === null) {
            return false;
        }

        $house = $subject->getHouse();

        return $house !== null && $house->getId() === $user->getHouse()->getId();
    }
}
