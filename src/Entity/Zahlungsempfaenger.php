<?php

namespace App\Entity;

use App\Repository\ZahlungsempfaengerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Praxis, Labor, Apotheke usw. Die Bankverbindung hier ist der Vorschlag für neue Rechnungen. */
#[ORM\Entity(repositoryClass: ZahlungsempfaengerRepository::class)]
#[UniqueEntity(fields: ['name'], repositoryMethod: 'findeGleiche', message: 'Diesen Zahlungsempfänger gibt es schon.')]
class Zahlungsempfaenger
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 200)]
    public ?string $name = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    public ?string $kontoinhaber = null;

    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban]
    public ?string $kontonummer = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
