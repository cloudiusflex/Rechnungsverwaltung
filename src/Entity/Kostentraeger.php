<?php

namespace App\Entity;

use App\Repository\KostentraegerRepository;
use App\Validator\Datum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: KostentraegerRepository::class)]
#[UniqueEntity(fields: ['bezeichnung'], repositoryMethod: 'findeGleiche', message: 'Diesen Kostenträger gibt es schon.')]
class Kostentraeger
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 200)]
    public ?string $bezeichnung = null;

    /** Konto, von dem aus erstattet wird. */
    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban]
    public ?string $kontonummer = null;

    /** Zuständig für Rechnungen mit Rechnungsdatum ab hier. Leer: von Anfang an. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Datum]
    public ?\DateTimeImmutable $zustaendigAb = null;

    /** Zuständig bis einschließlich. Leer: weiterhin. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'zustaendigAb', message: 'Das Ende darf nicht vor dem Beginn liegen.')]
    #[Datum]
    public ?\DateTimeImmutable $zustaendigBis = null;

    public function istZustaendigFuer(Rechnung $rechnung): bool
    {
        return (!$this->zustaendigAb || $rechnung->rechnungsdatum >= $this->zustaendigAb)
            && (!$this->zustaendigBis || $rechnung->rechnungsdatum <= $this->zustaendigBis);
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
