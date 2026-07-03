<?php

namespace App\Entity;

use App\Repository\AutographSessionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AutographSessionRepository::class)]
class AutographSession
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $startTime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $endTime = null;

    #[ORM\ManyToOne(inversedBy: 'autographSessions')]
    private ?Band $band = null;

    #[ORM\ManyToOne(inversedBy: 'autographSessions')]
    private ?SigningPoint $signingPoint = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartTime(): ?\DateTimeInterface
    {
        return $this->startTime;
    }

    public function setStartTime(\DateTimeInterface $startTime): static
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): ?\DateTimeInterface
    {
        return $this->endTime;
    }

    public function setEndTime(?\DateTimeInterface $endTime): static
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getBand(): ?Band
    {
        return $this->band;
    }

    public function setBand(?Band $band): static
    {
        $this->band = $band;

        return $this;
    }

    public function getSigningPoint(): ?SigningPoint
    {
        return $this->signingPoint;
    }

    public function setSigningPoint(?SigningPoint $signingPoint): static
    {
        $this->signingPoint = $signingPoint;

        return $this;
    }

    // Festival is derived through the signing point, mirroring TimeSlot::getFestival().
    public function getFestival(): ?Festival
    {
        return $this->signingPoint?->getFestival();
    }

    public function getName(): string
    {
        return date_format($this->startTime, 'd H:i');
    }

    public function __toString(): string
    {
        return date_format($this->startTime, 'd H:i');
    }
}
