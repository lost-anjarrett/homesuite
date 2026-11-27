<?php

namespace App\Entity;

use App\Repository\FreezerItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: FreezerItemRepository::class)]
#[ORM\HasLifecycleCallbacks]
class FreezerItem implements HouseOwnedInterface
{
    use DefaultDatetimeTrait;

    public const UNITS = [
        'persons' => 'persons',
        'grams' => 'grams',
        'milliliters' => 'milliliters',
        'percents' => 'percents',
        'units' => 'units',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: FreezerItemCategory::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choose a category.')]
    private ?FreezerItemCategory $category = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    private ?int $quantity = null;

    #[ORM\Column(length: 11)]
    #[Assert\Choice(choices: self::UNITS, message: 'Choose a valid unit.')]
    private ?string $unit = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull]
    private ?\DateTime $dateExpiry = null;

    // Nullable as the legacy freezer_id was: never drop old rows that might lack one
    #[ORM\ManyToOne(targetEntity: Rack::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: true)]
    #[Assert\NotNull(message: 'Choose a rack.')]
    private ?Rack $rack = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTime $dateRemoval = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $creator = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getHouse(): ?House
    {
        return $this->rack?->getHouse();
    }

    public function getCategory(): ?FreezerItemCategory
    {
        return $this->category;
    }

    public function setCategory(?FreezerItemCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(?int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function setUnit(?string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function getDateExpiry(): ?\DateTime
    {
        return $this->dateExpiry;
    }

    public function setDateExpiry(?\DateTimeInterface $dateExpiry): static
    {
        $this->dateExpiry = $dateExpiry === null ? null : \DateTime::createFromInterface($dateExpiry);

        return $this;
    }

    public function getRack(): ?Rack
    {
        return $this->rack;
    }

    public function setRack(?Rack $rack): static
    {
        $this->rack = $rack;

        return $this;
    }

    public function getFreezer(): ?Freezer
    {
        return $this->rack?->getFreezer();
    }

    /**
     * +/- step for the quantity buttons: grams and millilitres go by 100, percents by 25.
     */
    public function getQuantityStep(): int
    {
        return match ($this->unit) {
            'grams', 'milliliters' => 100,
            'percents' => 25,
            default => 1,
        };
    }

    public function getDateRemoval(): ?\DateTime
    {
        return $this->dateRemoval;
    }

    public function setDateRemoval(?\DateTimeInterface $dateRemoval): static
    {
        $this->dateRemoval = $dateRemoval === null ? null : \DateTime::createFromInterface($dateRemoval);

        return $this;
    }

    public function getCreator(): ?User
    {
        return $this->creator;
    }

    public function setCreator(?User $creator): static
    {
        $this->creator = $creator;

        return $this;
    }

    /**
     * "Soon" depends on the category's shelf life: 7 days for short-lived food, up to 30 for long-lived.
     */
    public function expiresSoon(): bool
    {
        if ($this->dateExpiry === null || $this->hasExpired()) {
            return false;
        }

        $validity = (int) $this->category?->getDefaultValidity();
        $soonDays = match (true) {
            $validity <= 30 => 7,
            $validity <= 60 => 15,
            default => 30,
        };

        return $this->dateExpiry->getTimestamp() - time() < $soonDays * 86400;
    }

    /**
     * Whole days from today to the expiry date: negative once expired, 0 on the expiry day.
     */
    public function getDaysLeft(): ?int
    {
        if ($this->dateExpiry === null) {
            return null;
        }
        $today = new \DateTimeImmutable('today');
        $expiry = \DateTimeImmutable::createFromMutable($this->dateExpiry)->setTime(0, 0);

        return (int) $today->diff($expiry)->format('%r%a');
    }

    /** "ok", "soon" or "expired", for display */
    public function getExpiryState(): string
    {
        return match (true) {
            $this->hasExpired() => 'expired',
            $this->expiresSoon() => 'soon',
            default => 'ok',
        };
    }

    public function hasExpired(): bool
    {
        return $this->dateExpiry !== null && $this->dateExpiry->getTimestamp() <= time();
    }
}
