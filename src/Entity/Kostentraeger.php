<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[UniqueEntity(fields: ['bezeichnung'], message: 'Diesen Kostenträger gibt es schon.')]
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

    public function getId(): ?int
    {
        return $this->id;
    }
}
