<?php

namespace App\Entity;

use App\Repository\SigningPointRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[ORM\Entity(repositoryClass: SigningPointRepository::class)]
class SigningPoint
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    // Unique per festival, not globally (two festivals may both have "Signing Tent").
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $location = null;

    #[ORM\OneToMany(targetEntity: AutographSession::class, mappedBy: 'signingPoint')]
    private Collection $autographSessions;

    #[ORM\ManyToOne(inversedBy: 'signingPoints')]
    private ?Festival $festival = null;

    public function __construct()
    {
        $this->autographSessions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): static
    {
        $this->location = $location;

        return $this;
    }

    /**
     * @return Collection<int, AutographSession>
     */
    public function getAutographSessions(): Collection
    {
        return $this->autographSessions;
    }

    public function addAutographSession(AutographSession $autographSession): static
    {
        if (!$this->autographSessions->contains($autographSession)) {
            $this->autographSessions->add($autographSession);
            $autographSession->setSigningPoint($this);
        }

        return $this;
    }

    public function removeAutographSession(AutographSession $autographSession): static
    {
        if ($this->autographSessions->removeElement($autographSession)) {
            // set the owning side to null (unless already changed)
            if ($autographSession->getSigningPoint() === $this) {
                $autographSession->setSigningPoint(null);
            }
        }

        return $this;
    }

    public function getFestival(): ?Festival
    {
        return $this->festival;
    }

    public function setFestival(?Festival $festival): static
    {
        $this->festival = $festival;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
