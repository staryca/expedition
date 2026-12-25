<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Type\VideoStatus;
use App\Repository\VideoRepository;
use Carbon\Carbon;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VideoRepository::class)]
class Video
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'video', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    private ?FileMarker $marker = null;

    #[ORM\Column(length: 20, unique: true, nullable: false)]
    private string $code = '';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $status = VideoStatus::NEED_CHECK;

    #[ORM\Column(type: 'carbon', nullable: true)]
    private ?Carbon $publishAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?bool $updated = null;

    #[ORM\Column(nullable: true)]
    private ?bool $active = null;

    #[ORM\Column(nullable: true)]
    private ?bool $scheduled = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function setStatus(int $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getMarker(): ?FileMarker
    {
        return $this->marker;
    }

    public function setMarker(FileMarker $marker): static
    {
        $this->marker = $marker;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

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
}
