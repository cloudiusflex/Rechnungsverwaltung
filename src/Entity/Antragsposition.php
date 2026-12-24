<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Eine eingereichte Rechnung und das, was der Kostenträger dafür erstattet. */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['antrag_id', 'rechnung_id'])]
class Antragsposition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'positionen')]
    #[ORM\JoinColumn(nullable: false)]
    private Antrag $antrag;

    #[ORM\ManyToOne(inversedBy: 'positionen')]
    #[ORM\JoinColumn(nullable: false)]
    private Rechnung $rechnung;

    /** In Cent. Null: noch keine Erklärung. 0: abgelehnt. */
    #[ORM\Column(nullable: true)]
    #[Assert\NotNull(message: 'Bitte einen Betrag eintragen, bei Ablehnung 0.', groups: ['erklaerung'])]
    #[Assert\PositiveOrZero(groups: ['erklaerung'])]
    public ?int $erstattungsbetrag = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500, groups: ['erklaerung'])]
    public ?string $bemerkung = null;

    public function __construct(Antrag $antrag, Rechnung $rechnung)
    {
        $this->antrag = $antrag;
        $this->rechnung = $rechnung;
    }

    public function isUebererstattet(): bool
    {
        return $this->erstattungsbetrag > $this->rechnung->betrag;
    }

    /** Entscheidung des Kostenträgers für diese Rechnung, null ohne Erklärung. */
    public function getEntscheidung(): ?string
    {
        return match ($this->erstattungsbetrag) {
            null => null,
            0 => 'Abgewiesen',
            default => 'Genehmigt',
        };
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAntrag(): Antrag
    {
        return $this->antrag;
    }

    public function getRechnung(): Rechnung
    {
        return $this->rechnung;
    }
}
