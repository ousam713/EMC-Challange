<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Enum\CopyCondition;
use App\Enum\CopyStatus;
use App\Exception\InvalidCopyTransitionException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Copy
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Library $library = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank]
    private string $inventoryCode = '';

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::AVAILABLE;

    #[ORM\Column(name: 'item_condition', length: 20, enumType: CopyCondition::class)]
    private CopyCondition $condition = CopyCondition::GOOD;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $shelfLocation = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $acquiredAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getLibrary(): ?Library
    {
        return $this->library;
    }

    public function setLibrary(?Library $library): static
    {
        $this->library = $library;

        return $this;
    }

    public function getInventoryCode(): string
    {
        return $this->inventoryCode;
    }

    public function setInventoryCode(string $inventoryCode): static
    {
        $this->inventoryCode = $inventoryCode;

        return $this;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function getCondition(): CopyCondition
    {
        return $this->condition;
    }

    public function setCondition(CopyCondition $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function getShelfLocation(): ?string
    {
        return $this->shelfLocation;
    }

    public function setShelfLocation(?string $shelfLocation): static
    {
        $this->shelfLocation = $shelfLocation;

        return $this;
    }

    public function getAcquiredAt(): ?\DateTimeImmutable
    {
        return $this->acquiredAt;
    }

    public function setAcquiredAt(?\DateTimeImmutable $acquiredAt): static
    {
        $this->acquiredAt = $acquiredAt;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function markLoaned(): void
    {
        if (!\in_array($this->status, [CopyStatus::AVAILABLE, CopyStatus::RESERVED_HOLD], true)) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::BORROWED);
        }

        $this->status = CopyStatus::BORROWED;
    }

    public function markReturned(): void
    {
        if (CopyStatus::BORROWED !== $this->status) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::AVAILABLE);
        }

        $this->status = CopyStatus::AVAILABLE;
    }

    public function markReservedHold(): void
    {
        if (CopyStatus::AVAILABLE !== $this->status) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::RESERVED_HOLD);
        }

        $this->status = CopyStatus::RESERVED_HOLD;
    }

    public function releaseHold(): void
    {
        if (CopyStatus::RESERVED_HOLD !== $this->status) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::AVAILABLE);
        }

        $this->status = CopyStatus::AVAILABLE;
    }

    public function completeTransfer(): void
    {
        if (CopyStatus::IN_TRANSIT !== $this->status) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::AVAILABLE);
        }

        $this->status = CopyStatus::AVAILABLE;
    }

    public function markInTransit(): void
    {
        if (!\in_array($this->status, [CopyStatus::AVAILABLE, CopyStatus::RESERVED_HOLD], true)) {
            throw InvalidCopyTransitionException::from($this->status, CopyStatus::IN_TRANSIT);
        }

        $this->status = CopyStatus::IN_TRANSIT;
    }

    public function markDamaged(): void
    {
        $this->status = CopyStatus::DAMAGED;
    }

    public function markLost(): void
    {
        $this->status = CopyStatus::LOST;
    }

    public function markRetired(): void
    {
        $this->status = CopyStatus::RETIRED;
    }
}
