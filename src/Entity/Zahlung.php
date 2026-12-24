<?php

namespace App\Entity;

use App\Enum\Zahlungsart;
use App\Validator\Datum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Zahlung
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'zahlungen')]
    #[ORM\JoinColumn(nullable: false)]
    private Rechnung $rechnung;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Datum]
    public ?\DateTimeImmutable $datum = null;

    #[ORM\Column]
    #[Assert\NotNull, Assert\Positive]
    public ?int $betrag = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotNull]
    public ?Zahlungsart $zahlungsart = Zahlungsart::Ueberweisung;

    /** Konto, von dem gezahlt wurde. Bei Barzahlung leer. */
    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban]
    #[Assert\When(
        expression: 'this.zahlungsart !== enum("App\\\\Enum\\\\Zahlungsart::Bar")',
        constraints: [new Assert\NotBlank(message: 'Bitte das Konto angeben, außer bei Barzahlung.')],
    )]
    public ?string $kontonummer = null;

    public function __construct(Rechnung $rechnung)
    {
        $this->rechnung = $rechnung;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRechnung(): Rechnung
    {
        return $this->rechnung;
    }
}
