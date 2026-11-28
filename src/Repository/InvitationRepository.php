<?php

namespace App\Repository;

use App\Entity\House;
use App\Entity\Invitation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    /** The invitation of that link, if still usable */
    public function findPendingByToken(string $token): ?Invitation
    {
        $invitation = $this->findOneBy(['tokenHash' => Invitation::hashToken($token)]);

        return $invitation?->isPending() ? $invitation : null;
    }

    /**
     * Pending invitations to join the house.
     *
     * @return list<Invitation>
     */
    public function findPendingForHouse(House $house): array
    {
        return $this->pending()
            ->andWhere('i.house = :house')
            ->setParameter('house', $house)
            ->getQuery()
            ->getResult();
    }

    /**
     * Pending "create your own house" invitations sent by $user.
     *
     * @return list<Invitation>
     */
    public function findPendingNewHouseBy(User $user): array
    {
        return $this->pending()
            ->andWhere('i.kind = :kind')
            ->andWhere('i.invitedBy = :user')
            ->setParameter('kind', Invitation::NEW_HOUSE)
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    private function pending(): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->where('i.acceptedAt IS NULL')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('i.createdAt', 'DESC');
    }
}
