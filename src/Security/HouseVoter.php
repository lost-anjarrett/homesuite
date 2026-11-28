<?php

namespace App\Security;

use App\Entity\House;
use App\Entity\HouseOwnedInterface;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * HOUSE_MEMBER: anything that belongs to the current user's house.
 * HOUSE_OWNER: managing the house members. A house without owner (its owner's account was deleted)
 * can be managed by any member, so it never gets stuck.
 *
 * @extends Voter<string, HouseOwnedInterface>
 */
final class HouseVoter extends Voter
{
    public const MEMBER = 'HOUSE_MEMBER';
    public const OWNER = 'HOUSE_OWNER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::MEMBER => $subject instanceof HouseOwnedInterface,
            self::OWNER => $subject instanceof House,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || $user->getHouse() === null) {
            return false;
        }

        $house = $subject->getHouse();
        if ($house === null || $house->getId() !== $user->getHouse()->getId()) {
            return false;
        }

        return $attribute === self::MEMBER || $house->getOwner() === null || $house->isOwnedBy($user);
    }
}
