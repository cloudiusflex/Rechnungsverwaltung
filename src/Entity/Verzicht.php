<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Bewusste Entscheidung, eine Rechnung bei einem Kostenträger nicht einzureichen. */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['rechnung_id', 'kostentraeger_id'])]
class Verzicht
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'verzichte')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Rechnung $rechnung;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Kostentraeger $kostentraeger;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    public ?string $grund = null;

    public function __construct(Rechnung $rechnung, Kostentraeger $kostentraeger)
    {
        $this->rechnung = $rechnung;
        $this->kostentraeger = $kostentraeger;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRechnung(): Rechnung
    {
        return $this->rechnung;
    }

    public function getKostentraeger(): Kostentraeger
    {
        return $this->kostentraeger;
    }
}
