<?php

namespace App\Entity;

use App\Repository\InvitationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An email invitation, of one of two kinds:
 * - MEMBER: join the inviter's house (sent by the house owner);
 * - NEW_HOUSE: open an account and create one's own house (any user can send it).
 * Only a hash of the token sent by email is stored. Who invited whom is kept: invitedBy, acceptedBy.
 */
#[ORM\Entity(repositoryClass: InvitationRepository::class)]
class Invitation implements HouseOwnedInterface
{
    public const LIFETIME = '+7 days';
    public const MEMBER = 'member';
    public const NEW_HOUSE = 'new_house';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private string $kind;

    /** The house to join; null for a NEW_HOUSE invitation */
    #[ORM\ManyToOne(targetEntity: House::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?House $house;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email;

    /** sha256 of the token in the invitation link */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $invitedBy;

    /** The account that used the invitation */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $acceptedBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    private function __construct(string $kind, ?House $house, string $email, string $tokenHash, ?User $invitedBy)
    {
        $this->kind = $kind;
        $this->house = $house;
        $this->email = mb_strtolower(trim($email));
        $this->tokenHash = $tokenHash;
        $this->invitedBy = $invitedBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $this->createdAt->modify(self::LIFETIME);
    }

    /** Join $house */
    public static function toHouse(House $house, string $email, string $tokenHash, User $invitedBy): self
    {
        return new self(self::MEMBER, $house, $email, $tokenHash, $invitedBy);
    }

    /** Open an account and create one's own house */
    public static function toNewHouse(string $email, string $tokenHash, User $invitedBy): self
    {
        return new self(self::NEW_HOUSE, null, $email, $tokenHash, $invitedBy);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function isForNewHouse(): bool
    {
        return $this->kind === self::NEW_HOUSE;
    }

    public function getHouse(): ?House
    {
        return $this->house;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getInvitedBy(): ?User
    {
        return $this->invitedBy;
    }

    public function getAcceptedBy(): ?User
    {
        return $this->acceptedBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function isPending(): bool
    {
        return $this->acceptedAt === null && $this->expiresAt > new \DateTimeImmutable();
    }

    public function accept(User $user): void
    {
        $this->acceptedAt = new \DateTimeImmutable();
        $this->acceptedBy = $user;
    }
}
