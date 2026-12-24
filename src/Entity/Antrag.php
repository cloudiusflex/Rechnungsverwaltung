<?php

namespace App\Entity;

use App\Enum\Antragsphase;
use App\Repository\AntragRepository;
use App\Validator\Datum;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Erstattungsantrag bei genau einem Kostenträger, samt dessen Kostenübernahmeerklärung.
 *
 * Dieselbe Rechnung darf in mehreren Anträgen stehen (weitere Kostenträger, erneute Einreichung).
 */
#[ORM\Entity(repositoryClass: AntragRepository::class)]
class Antrag
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    public ?Kostentraeger $kostentraeger = null;

    /** Tag der Einreichung. Leer bedeutet Entwurf. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\When(
        expression: 'this.erklaerungsdatum !== null',
        constraints: [new Assert\NotNull(message: 'Zu diesem Antrag gibt es schon eine Erklärung, er braucht ein Einreichungsdatum.')],
    )]
    #[Datum]
    public ?\DateTimeImmutable $datum = null;

    /** Vergibt der Kostenträger, ist beim Einreichen also meist noch unbekannt. */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    public ?string $bearbeitungsnummer = null;

    /** Stichtag, ab dem feststeht, was erstattet wird und welcher Betrag offen bleibt. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\NotNull(groups: ['erklaerung'])]
    #[Assert\GreaterThanOrEqual(propertyPath: 'datum', message: 'Die Erklärung kann nicht vor der Einreichung liegen.')]
    #[Datum]
    public ?\DateTimeImmutable $erklaerungsdatum = null;

    /** Konto, von dem dieser Antrag erstattet wird. Bleibt stehen, wenn der Kostenträger später die Bank wechselt. */
    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban(groups: ['erklaerung'])]
    public ?string $erstattungskonto = null;

    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban(groups: ['erklaerung'])]
    #[Assert\When(
        expression: 'this.eingangsdatum !== null',
        constraints: [new Assert\NotBlank(message: 'Bitte das Konto angeben, auf dem das Geld eingegangen ist.', groups: ['erklaerung'])],
        groups: ['erklaerung'],
    )]
    public ?string $empfaengerkonto = null;

    /** Zahlungseingang der Gesamtsumme. Leer bedeutet offen. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'datum', message: 'Das Geld kann nicht vor der Einreichung eingegangen sein.')]
    #[Datum]
    public ?\DateTimeImmutable $eingangsdatum = null;

    /** @var Collection<int, Antragsposition> */
    #[ORM\OneToMany(targetEntity: Antragsposition::class, mappedBy: 'antrag', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Count(min: 1, minMessage: 'Bitte mindestens eine Rechnung auswählen.')]
    #[Assert\Valid(groups: ['erklaerung'])]
    private Collection $positionen;

    public function __construct()
    {
        $this->positionen = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return Collection<int, Antragsposition> */
    public function getPositionen(): Collection
    {
        return $this->positionen;
    }

    /** @return list<Rechnung> */
    public function getRechnungen(): array
    {
        return array_values($this->positionen->map(static fn (Antragsposition $p) => $p->getRechnung())->toArray());
    }

    /** @param iterable<Rechnung> $rechnungen */
    public function setRechnungen(iterable $rechnungen): void
    {
        $neu = [...$rechnungen];
        foreach ($this->positionen as $position) {
            if (!\in_array($position->getRechnung(), $neu, true)) {
                $this->positionen->removeElement($position);
            }
        }
        foreach ($neu as $rechnung) {
            if (!\in_array($rechnung, $this->getRechnungen(), true)) {
                $this->positionen->add(new Antragsposition($this, $rechnung));
            }
        }
    }

    public function getErstattungssumme(): int
    {
        return array_sum($this->positionen->map(static fn (Antragsposition $p) => (int) $p->erstattungsbetrag)->toArray());
    }

    public function getRechnungssumme(): int
    {
        return array_sum(array_map(static fn (Rechnung $r) => (int) $r->betrag, $this->getRechnungen()));
    }

    /** Was mit diesem Antrag nicht übernommen wurde, je Rechnung gerechnet. Steht erst mit der Erklärung fest. */
    public function getNichtUebernommen(): ?int
    {
        return null === $this->erklaerungsdatum ? null : array_sum($this->positionen->map(
            static fn (Antragsposition $p) => max(0, (int) $p->getRechnung()->betrag - (int) $p->erstattungsbetrag),
        )->toArray());
    }

    public function getPhase(): Antragsphase
    {
        return match (true) {
            null === $this->erklaerungsdatum => null === $this->datum ? Antragsphase::Entwurf : Antragsphase::Eingereicht,
            0 === $this->getErstattungssumme() => Antragsphase::Abgelehnt,
            null === $this->eingangsdatum => Antragsphase::ErklaerungErhalten,
            default => Antragsphase::ErstattungEingegangen,
        };
    }

    public function erklaerungVerwerfen(): void
    {
        $this->erklaerungsdatum = $this->eingangsdatum = $this->empfaengerkonto = $this->erstattungskonto = null;
        foreach ($this->positionen as $position) {
            $position->erstattungsbetrag = $position->bemerkung = null;
        }
    }
}
