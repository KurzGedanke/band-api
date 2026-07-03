<?php

namespace App\Entity;

use App\Repository\FestivalRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[ORM\Entity(repositoryClass: FestivalRepository::class)]
class Festival
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    private ?\DateTimeInterface $startDate = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    private ?\DateTimeInterface $endDate = null;

    #[ORM\ManyToMany(targetEntity: Band::class, inversedBy: 'festivals', cascade: ['persist'])]
    private Collection $bands;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\OneToMany(targetEntity: Stage::class, mappedBy: 'festival')]
    private Collection $stages;

    #[ORM\OneToMany(targetEntity: SigningPoint::class, mappedBy: 'festival')]
    private Collection $signingPoints;

    public function __construct()
    {
        $this->bands = new ArrayCollection();
        $this->stages = new ArrayCollection();
        $this->signingPoints = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeInterface $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    /**
     * @return Collection<int, Band>
     */
    public function getBands(): Collection
    {
        return $this->bands;
    }

    public function addBand(band $band): static
    {
        if (!$this->bands->contains($band)) {
            $this->bands->add($band);
        }

        return $this;
    }

    public function removeBand(band $band): static
    {
        $this->bands->removeElement($band);

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        // Slug is derived from the name (auto-generated, see API routes).
        $this->slug = (new AsciiSlugger())->slug($name)->lower()->toString();

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function __toString()
    {
        return $this->name;
    }

    /**
     * @return Collection<int, Stage>
     */
    public function getStages(): Collection
    {
        return $this->stages;
    }

    public function addStage(Stage $stage): static
    {
        if (!$this->stages->contains($stage)) {
            $this->stages->add($stage);
            $stage->setFestival($this);
        }

        return $this;
    }

    public function removeStage(Stage $stage): static
    {
        if ($this->stages->removeElement($stage)) {
            // set the owning side to null (unless already changed)
            if ($stage->getFestival() === $this) {
                $stage->setFestival(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SigningPoint>
     */
    public function getSigningPoints(): Collection
    {
        return $this->signingPoints;
    }

    public function addSigningPoint(SigningPoint $signingPoint): static
    {
        if (!$this->signingPoints->contains($signingPoint)) {
            $this->signingPoints->add($signingPoint);
            $signingPoint->setFestival($this);
        }

        return $this;
    }

    public function removeSigningPoint(SigningPoint $signingPoint): static
    {
        if ($this->signingPoints->removeElement($signingPoint)) {
            // set the owning side to null (unless already changed)
            if ($signingPoint->getFestival() === $this) {
                $signingPoint->setFestival(null);
            }
        }

        return $this;
    }
}
