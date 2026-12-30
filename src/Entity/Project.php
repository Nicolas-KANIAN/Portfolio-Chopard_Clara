<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProjectCategory;
use App\Enum\ProjectTemplate;
use App\Repository\ProjectRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: 'project')]
#[ORM\Index(name: 'idx_project_published_position', columns: ['published', 'position'])]
#[ORM\HasLifecycleCallbacks]
class Project implements SortableEntityInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    #[Assert\Length(max: 120, maxMessage: 'L’adresse web courte (slug) ne peut pas dépasser {{ limit }} caractères.')]
    private string $slug = '';

    #[ORM\Column]
    private int $position = 1;

    #[ORM\Column(length: 40)]
    #[Assert\Length(max: 40, maxMessage: 'Le numéro du projet ne peut pas dépasser {{ limit }} caractères.')]
    private string $numberLabel = '';

    #[ORM\Column(length: 180)]
    #[Assert\Length(max: 180, maxMessage: 'Le titre du projet ne peut pas dépasser {{ limit }} caractères.')]
    private string $title = '';

    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255, maxMessage: 'Le sous-titre ne peut pas dépasser {{ limit }} caractères.')]
    private string $subtitle = '';

    #[ORM\Column(type: 'string', length: 40, enumType: ProjectCategory::class)]
    private ProjectCategory $category = ProjectCategory::Universitaire;

    #[ORM\Column(length: 80)]
    #[Assert\Length(max: 80, maxMessage: 'Le libellé de catégorie ne peut pas dépasser {{ limit }} caractères.')]
    private string $categoryLabel = '';

    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100, maxMessage: 'La discipline ne peut pas dépasser {{ limit }} caractères.')]
    private string $discipline = '';

    #[ORM\Column(length: 30)]
    #[Assert\Length(max: 30, maxMessage: 'L’année ne peut pas dépasser {{ limit }} caractères.')]
    private string $yearLabel = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $summary = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $contextShort = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $deliverablesShort = '';

    #[ORM\Column(length: 80)]
    #[Assert\Length(max: 80, maxMessage: 'Le titre de note ne peut pas dépasser {{ limit }} caractères.')]
    private string $noteLabel = '';

    #[ORM\Column(length: 160)]
    #[Assert\Length(max: 160, maxMessage: 'Le texte de note ne peut pas dépasser {{ limit }} caractères.')]
    private string $noteText = '';

    #[ORM\Column(length: 30)]
    #[Assert\Length(max: 30, maxMessage: 'Le type de maquette ne peut pas dépasser {{ limit }} caractères.')]
    private string $mockup = 'editorial';

    #[ORM\Column(type: 'string', length: 30, enumType: ProjectTemplate::class)]
    private ProjectTemplate $template = ProjectTemplate::Editorial;

    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255, maxMessage: 'Le chemin de l’image de couverture ne peut pas dépasser {{ limit }} caractères.')]
    private string $cover = '';

    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255, maxMessage: 'Le texte alternatif de la couverture ne peut pas dépasser {{ limit }} caractères.')]
    private string $coverAlt = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $description = [];

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON)]
    private array $ingredients = [];

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $media = [];

    /** @var list<array{type: string, label: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $tools = [];

    /** @var list<string> */
    #[ORM\Column(name: 'skills', type: Types::JSON)]
    private array $skills = [];

    /** @var list<array<string, mixed>> */
    #[ORM\Column(name: 'content_blocks', type: Types::JSON)]
    private array $contentBlocks = [];

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Le lien externe ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $externalUrl = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120, maxMessage: 'Le libellé du lien externe ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $externalLabel = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'La note de lien externe ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $externalNote = null;

    #[ORM\Column]
    private bool $published = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): self
    {
        $this->slug = $slug;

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

    public function getNumberLabel(): string
    {
        return $this->numberLabel;
    }

    public function setNumberLabel(string $numberLabel): self
    {
        $this->numberLabel = $numberLabel;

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

    public function getSubtitle(): string
    {
        return $this->subtitle;
    }

    public function setSubtitle(string $subtitle): self
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function getCategory(): ProjectCategory
    {
        return $this->category;
    }

    public function setCategory(ProjectCategory $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getCategoryLabel(): string
    {
        return $this->categoryLabel;
    }

    public function setCategoryLabel(string $categoryLabel): self
    {
        $this->categoryLabel = $categoryLabel;

        return $this;
    }

    public function getDiscipline(): string
    {
        return $this->discipline;
    }

    public function setDiscipline(string $discipline): self
    {
        $this->discipline = $discipline;

        return $this;
    }

    public function getYearLabel(): string
    {
        return $this->yearLabel;
    }

    public function setYearLabel(string $yearLabel): self
    {
        $this->yearLabel = $yearLabel;

        return $this;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): self
    {
        $this->summary = $summary;

        return $this;
    }

    public function getContextShort(): string
    {
        return $this->contextShort;
    }

    public function setContextShort(string $contextShort): self
    {
        $this->contextShort = $contextShort;

        return $this;
    }

    public function getDeliverablesShort(): string
    {
        return $this->deliverablesShort;
    }

    public function setDeliverablesShort(string $deliverablesShort): self
    {
        $this->deliverablesShort = $deliverablesShort;

        return $this;
    }

    public function getNoteLabel(): string
    {
        return $this->noteLabel;
    }

    public function setNoteLabel(string $noteLabel): self
    {
        $this->noteLabel = $noteLabel;

        return $this;
    }

    public function getNoteText(): string
    {
        return $this->noteText;
    }

    public function setNoteText(string $noteText): self
    {
        $this->noteText = $noteText;

        return $this;
    }

    public function getMockup(): string
    {
        return $this->mockup;
    }

    public function setMockup(string $mockup): self
    {
        $this->mockup = $mockup;

        return $this;
    }

    public function getTemplate(): ProjectTemplate
    {
        return $this->template;
    }

    public function setTemplate(ProjectTemplate $template): self
    {
        $this->template = $template;

        return $this;
    }

    public function getCover(): string
    {
        return $this->cover;
    }

    public function setCover(string $cover): self
    {
        $this->cover = $cover;

        return $this;
    }

    public function getCoverAlt(): string
    {
        return $this->coverAlt;
    }

    public function setCoverAlt(string $coverAlt): self
    {
        $this->coverAlt = $coverAlt;

        return $this;
    }

    /** @return list<string> */
    public function getDescription(): array
    {
        return $this->description;
    }

    /** @param list<string> $description */
    public function setDescription(array $description): self
    {
        $this->description = $description;

        return $this;
    }

    /** @return array<string, string> */
    public function getIngredients(): array
    {
        return $this->ingredients;
    }

    /** @param array<string, string> $ingredients */
    public function setIngredients(array $ingredients): self
    {
        $this->ingredients = $ingredients;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getMedia(): array
    {
        return $this->media;
    }

    /** @param array<string, mixed> $media */
    public function setMedia(array $media): self
    {
        $this->media = $media;

        return $this;
    }

    /** @return list<array{type: string, label: string}> */
    public function getTools(): array
    {
        return $this->tools;
    }

    /** @param list<array{type: string, label: string}> $tools */
    public function setTools(array $tools): self
    {
        $this->tools = $tools;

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

    /** @return list<array<string, mixed>> */
    public function getContentBlocks(): array
    {
        return $this->contentBlocks;
    }

    /** @param list<array<string, mixed>> $contentBlocks */
    public function setContentBlocks(array $contentBlocks): self
    {
        $this->contentBlocks = array_values($contentBlocks);

        return $this;
    }

    public function getExternalUrl(): ?string
    {
        return $this->externalUrl;
    }

    public function setExternalUrl(?string $externalUrl): self
    {
        $this->externalUrl = $externalUrl;

        return $this;
    }

    public function getExternalLabel(): ?string
    {
        return $this->externalLabel;
    }

    public function setExternalLabel(?string $externalLabel): self
    {
        $this->externalLabel = $externalLabel;

        return $this;
    }

    public function getExternalNote(): ?string
    {
        return $this->externalNote;
    }

    public function setExternalNote(?string $externalNote): self
    {
        $this->externalNote = $externalNote;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): self
    {
        $this->published = $published;

        return $this;
    }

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

    /**
     * Conversion en tableau pratique compatible avec les templates Twig existants.
     *
     * @return array<string, mixed>
     */
    public function toViewArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'index' => sprintf('%02d', $this->position),
            'number' => $this->numberLabel,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'category' => $this->category->value,
            'categoryLabel' => $this->categoryLabel,
            'categoryBadgeClass' => $this->category->badgeClass(),
            'discipline' => $this->discipline,
            'year' => $this->yearLabel,
            'summary' => $this->summary,
            'ingredientsShort' => $this->contextShort,
            'dressageShort' => $this->deliverablesShort,
            'noteLabel' => $this->noteLabel,
            'noteText' => $this->noteText,
            'mockup' => $this->mockup,
            'template' => $this->template->value,
            'cover' => $this->cover,
            'coverAlt' => $this->coverAlt,
            'description' => $this->description,
            'ingredients' => $this->ingredients,
            'gallery' => $this->media['gallery'] ?? [],
            'bookSheets' => $this->media['bookSheets'] ?? [],
            'coverVariant' => $this->media['coverVariant'] ?? null,
            'videoPath' => $this->media['videoPath'] ?? null,
            'videoNote' => $this->media['videoNote'] ?? null,
            'videoCaptions' => $this->media['videoCaptions'] ?? null,
            'videoTranscript' => $this->media['videoTranscript'] ?? null,
            'audioPath' => $this->media['audioPath'] ?? null,
            'audioTitle' => $this->media['audioTitle'] ?? null,
            'audioDuration' => $this->media['audioDuration'] ?? null,
            'audiovisualSpecs' => $this->media['audiovisualSpecs'] ?? null,
            'tools' => $this->tools,
            'skills' => $this->skills,
            'contentBlocks' => $this->contentBlocks,
            'externalUrl' => $this->externalUrl,
            'externalLabel' => $this->externalLabel,
            'externalNote' => $this->externalNote,
        ];
    }
}
