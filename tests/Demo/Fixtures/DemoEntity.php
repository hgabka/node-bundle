<?php

namespace Hgabka\NodeBundle\Tests\Demo\Fixtures;

use DateTime;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\MediaBundle\Entity\Media;

/**
 * Every kind of field the value generator knows (and some it leaves alone).
 */
#[ORM\Entity]
class DemoEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public ?string $heading = null;

    #[ORM\Column(length: 255)]
    public ?string $contactEmail = null;

    #[ORM\Column(length: 12)]
    public ?string $websiteUrl = null;

    #[ORM\Column(length: 255)]
    public ?string $phone = null;

    #[ORM\Column(length: 255)]
    public ?string $themeColor = null;

    #[ORM\Column(length: 255)]
    public ?string $intro = null;

    #[ORM\Column(type: 'text')]
    public ?string $body = null;

    #[ORM\Column(type: 'text')]
    public ?string $notes = null;

    #[ORM\Column]
    public ?int $count = null;

    #[ORM\Column]
    public ?int $foundedYear = null;

    #[ORM\Column]
    public ?int $position = null;

    #[ORM\Column]
    public ?bool $active = null;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    public ?string $price = null;

    #[ORM\Column(type: 'float')]
    public ?float $ratio = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public ?DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: 'date_immutable')]
    public ?DateTimeImmutable $startsOn = null;

    #[ORM\Column(type: 'datetime')]
    public ?DateTime $legacyDate = null;

    #[ORM\Column(enumType: DemoStatus::class)]
    public ?DemoStatus $status = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    public array $settings = [];

    #[ORM\ManyToOne(targetEntity: Media::class)]
    public ?Media $image = null;

    #[ORM\ManyToOne(targetEntity: DemoAuthor::class)]
    public ?DemoAuthor $author = null;

    /** @var Collection<int, DemoAuthor> */
    #[ORM\ManyToMany(targetEntity: DemoAuthor::class)]
    public Collection $editors;

    public function __construct()
    {
        $this->editors = new ArrayCollection();
    }
}
