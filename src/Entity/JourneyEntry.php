<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\JourneyEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: JourneyEntryRepository::class)]
#[ORM\Table(name: 'journey_entry')]
#[ORM\Index(name: 'idx_journey_section_published_position', columns: ['section', 'is_published', 'position'])]
#[ORM\HasLifecycleCallbacks]
class JourneyEntry implements SortableEntityInterface
{
    public const SECTION_STAGES = 'stages';
    public const SECTION_EXPERIENCES = 'experiences';
    public const SECTION_BENEVOLAT = 'benevolat';
    public const SECTION_FORMATIONS = 'formations';

    public const SECTIONS = [
        self::SECTION_STAGES => 'Stage en communication',
        self::SECTION_EXPERIENCES => 'Expériences professionnelles',
        self::SECTION_BENEVOLAT => 'Bénévolat',
        self::SECTION_FORMATIONS => 'Formations',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\Length(max: 30, maxMessage: 'La rubrique ne peut pas dépasser {{ limit }} caractères.')]
    private string $section = self::SECTION_EXPERIENCES;

    #[ORM\Column(length: 180)]
    #[Assert\Length(max: 180, maxMessage: 'L’intitulé ne peut pas dépasser {{ limit }} caractères.')]
    private string $title = '';

    #[ORM\Column(length: 180)]
    #[Assert\Length(max: 180, maxMessage: 'L’établissement ou l’organisation ne peut pas dépasser {{ limit }} caractères.')]
    private string $organization = '';

    #[ORM\Column(length: 80)]
    #[Assert\Length(max: 80, maxMessage: 'La période ne peut pas dépasser {{ limit }} caractères.')]
    private string $period = '';

    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80, maxMessage: 'Le badge ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $badge = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $bullets = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $skills = [];

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Le chemin de la photo ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $image = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Le texte alternatif de la photo ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $imageAlt = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPortrait = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $isUpcoming = false;

    #[ORM\Column]
    private int $position = 1;

    #[ORM\Column(options: ['default' => true])]
    private bool $isPublished = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->updatedAt ??= new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(PreUpdateEventArgs $event): void
    {
        if (!$event->hasChangedField('updatedAt')) {
            $this->updatedAt = new \DateTimeImmutable();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSection(): string
    {
        return $this->section;
    }

    public function setSection(string $section): self
    {
        if (!array_key_exists($section, self::SECTIONS)) {
            throw new \InvalidArgumentException(sprintf('Section invalide : "%s".', $section));
        }
        $this->section = $section;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getOrganization(): string
    {
        return $this->organization;
    }

    public function setOrganization(string $organization): self
    {
        $this->organization = $organization;

        return $this;
    }

    public function getPeriod(): string
    {
        return $this->period;
    }

    public function setPeriod(string $period): self
    {
        $this->period = $period;

        return $this;
    }

    public function getBadge(): ?string
    {
        return $this->badge;
    }

    public function setBadge(?string $badge): self
    {
        $badge = $badge !== null ? trim($badge) : null;
        $this->badge = $badge !== '' ? $badge : null;

        return $this;
    }

    /** @return list<string> */
    public function getBullets(): array
    {
        return $this->bullets;
    }

    /** @param list<string> $bullets */
    public function setBullets(array $bullets): self
    {
        $this->bullets = array_values(array_filter(array_map('trim', $bullets), static fn (string $v): bool => $v !== ''));

        return $this;
    }

    /** @return list<string> */
    public function getSkills(): array
    {
        return $this->skills;
    }

    /** @param list<string> $skills */
    public function setSkills(array $skills): self
    {
        $this->skills = array_values(array_filter(array_map('trim', $skills), static fn (string $v): bool => $v !== ''));

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): self
    {
        $image = $image !== null ? trim($image) : null;
        $this->image = $image !== '' ? $image : null;

        return $this;
    }

    public function getImageAlt(): ?string
    {
        return $this->imageAlt;
    }

    public function setImageAlt(?string $imageAlt): self
    {
        $imageAlt = $imageAlt !== null ? trim($imageAlt) : null;
        $this->imageAlt = $imageAlt !== '' ? $imageAlt : null;

        return $this;
    }

    public function isPortrait(): bool
    {
        return $this->isPortrait;
    }

    public function setIsPortrait(bool $isPortrait): self
    {
        $this->isPortrait = $isPortrait;

        return $this;
    }

    public function isUpcoming(): bool
    {
        return $this->isUpcoming;
    }

    public function setIsUpcoming(bool $isUpcoming): self
    {
        $this->isUpcoming = $isUpcoming;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->isPublished;
    }

    public function setIsPublished(bool $isPublished): self
    {
        $this->isPublished = $isPublished;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toViewArray(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->title,
            'org' => $this->organization,
            'period' => $this->period,
            'badge' => $this->badge,
            'upcoming' => $this->isUpcoming,
            'portrait' => $this->isPortrait,
            'image' => $this->image,
            'imageAlt' => $this->imageAlt ?? $this->title,
            'bullets' => $this->bullets,
            'skills' => $this->skills,
        ];
    }
}
