<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Entity\Type\FileType;
use App\Entity\Type\FileStatus;
use App\Repository\FileRepository;
use Carbon\Carbon;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FileRepository::class)]
#[ApiResource]
class File
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'files')]
    private ?Subject $subject = null;

    #[ORM\ManyToOne(inversedBy: 'files')]
    private ?ReportBlock $reportBlock = null;

    #[ORM\Column(name: 'name', length: 255, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(length: 300, nullable: true)]
    private ?string $path = null;

    #[ORM\Column]
    private int $type;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $status = FileStatus::NEED_CHECK;

    #[ORM\Column(type: 'carbon', nullable: true)]
    private ?Carbon $publishAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    #[ORM\Column]
    private ?bool $isProcessed = null;

    /**
     * @var Collection<int, FileMarker>
     */
    #[ORM\OneToMany(targetEntity: FileMarker::class, mappedBy: 'file', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $fileMarkers;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class)]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    private Collection $tags;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $sizeText = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isDeny = null;

    #[ORM\Column(nullable: true)]
    private ?array $additional = null;

    #[ORM\Column(nullable: true)]
    private ?bool $updated = null;

    #[ORM\Column(nullable: true)]
    private ?bool $active = null;

    #[ORM\Column(nullable: true)]
    private ?bool $scheduled = null;

    public function __construct(int $type)
    {
        $this->fileMarkers = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $this->type = $type;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): int
    {
        return $this->type;
    }

    public function isVirtualContent(): bool
    {
        return FileType::TYPE_VIRTUAL_CONTENT_LIST === $this->type;
    }

    public function isYoutube(): bool
    {
        return FileType::TYPE_YOUTUBE === $this->type;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function setStatus(int $status): void
    {
        $this->status = $status;
    }

    public function getPublishAt(): ?Carbon
    {
        return $this->publishAt;
    }

    public function isPublished(): bool
    {
        $date = $this->getPublishAt();

        return null === $date || $date->isPast();
    }

    public function getPublishDateText(): string
    {
        return $this->publishAt ? $this->publishAt->format('d.m.Y') : 'manual';
    }

    public function setPublishAt(?Carbon $publishAt): static
    {
        $this->publishAt = $publishAt;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getPath(): ?string
    {
        return $this->path;
    }

    public function setPath(?string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function getFullFileName(): string
    {
        return ($this->path ? $this->path . '/' : '') . ($this->name ?? '');
    }

    public function isProcessed(): ?bool
    {
        return $this->isProcessed;
    }

    public function setProcessed(bool $isProcessed): static
    {
        $this->isProcessed = $isProcessed;

        return $this;
    }

    public function getReportBlock(): ?ReportBlock
    {
        return $this->reportBlock;
    }

    public function setReportBlock(?ReportBlock $reportBlock): static
    {
        $this->reportBlock = $reportBlock;

        return $this;
    }

    /**
     * @return Collection<int, FileMarker>
     */
    public function getFileMarkers(): Collection
    {
        return $this->fileMarkers;
    }

    public function addFileMarker(FileMarker $fileMarker): static
    {
        if (!$this->fileMarkers->contains($fileMarker)) {
            $this->fileMarkers->add($fileMarker);
        }

        return $this;
    }

    public function getSubject(): ?Subject
    {
        return $this->subject;
    }

    public function setSubject(?Subject $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function isDeny(): ?bool
    {
        return $this->isDeny;
    }

    public function setDeny(?bool $isDeny): static
    {
        $this->isDeny = $isDeny;

        return $this;
    }

    public function getSizeText(): ?string
    {
        return $this->sizeText;
    }

    public function setSizeText(?string $sizeText): static
    {
        $this->sizeText = $sizeText;

        return $this;
    }

    public function getAdditional(): ?array
    {
        return $this->additional;
    }

    public function setAdditional(?array $additional): static
    {
        $this->additional = $additional;

        return $this;
    }

    public function isUpdated(): ?bool
    {
        return $this->updated;
    }

    public function setUpdated(?bool $updated): static
    {
        $this->updated = $updated;

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->active;
    }

    public function setActive(?bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function isScheduled(): ?bool
    {
        return $this->scheduled;
    }

    public function setScheduled(?bool $scheduled): static
    {
        $this->scheduled = $scheduled;

        return $this;
    }
}
