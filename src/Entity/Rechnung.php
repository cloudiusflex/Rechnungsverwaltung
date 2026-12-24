<?php

namespace App\Entity;

use App\Enum\Antragsphase;
use App\Enum\Belegart;
use App\Enum\Zahlungsstatus;
use App\Repository\RechnungRepository;
use App\Validator\Datum;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Alle Beträge sind ganze Cent, damit beim Abgleich keine Rundungsfehler entstehen.
 */
#[ORM\Entity(repositoryClass: RechnungRepository::class)]
#[ORM\UniqueConstraint(columns: ['zahlungsempfaenger_id', 'rechnungsnummer'])]
#[ORM\Index(columns: ['faelligkeit'])]
#[UniqueEntity(fields: ['rechnungsnummer', 'zahlungsempfaenger'], repositoryMethod: 'findeGleiche', message: 'Diese Rechnungsnummer ist für den Zahlungsempfänger schon erfasst.')]
class Rechnung
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotNull]
    public ?Belegart $belegart = Belegart::Rechnung;

    #[ORM\ManyToOne(cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull, Assert\Valid]
    public ?Zahlungsempfaenger $zahlungsempfaenger = null;

    /** Fehlt oft bei Taxibelegen und Rezepten. */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Assert\When(
        expression: 'this.belegart === enum("App\\\\Enum\\\\Belegart::Rechnung")',
        constraints: [new Assert\NotBlank()],
    )]
    public ?string $rechnungsnummer = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Datum]
    public ?\DateTimeImmutable $rechnungsdatum = null;

    /** Bestimmt, in welches Kalenderjahr die Rechnung fällt. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(propertyPath: 'rechnungsdatum', message: 'Die Fälligkeit darf nicht vor dem Rechnungsdatum liegen.')]
    #[Datum]
    public ?\DateTimeImmutable $faelligkeit = null;

    /** 0 ist erlaubt, etwa wenn eine Behandlung nach dem Bescheid ganz storniert wird. */
    #[ORM\Column]
    #[Assert\NotNull, Assert\PositiveOrZero]
    public ?int $betrag = null;

    /** Konto des Zahlungsempfängers. */
    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    public ?string $kontoinhaber = null;

    #[ORM\Column(length: 34, nullable: true)]
    #[Assert\Iban]
    public ?string $kontonummer = null;

    /** Pfad innerhalb der Samba-Freigabe, mit "/" getrennt. Die Datei selbst wird nie kopiert. */
    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\Length(max: 1000)]
    public ?string $dateipfad = null;

    /** @var Collection<int, Zahlung> */
    #[ORM\OneToMany(targetEntity: Zahlung::class, mappedBy: 'rechnung')]
    #[ORM\OrderBy(['datum' => 'ASC', 'id' => 'ASC'])]
    private Collection $zahlungen;

    /** @var Collection<int, Antragsposition> */
    #[ORM\OneToMany(targetEntity: Antragsposition::class, mappedBy: 'rechnung')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $positionen;

    /** @var Collection<int, Verzicht> */
    #[ORM\OneToMany(targetEntity: Verzicht::class, mappedBy: 'rechnung', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $verzichte;

    public function __construct()
    {
        $this->zahlungen = new ArrayCollection();
        $this->positionen = new ArrayCollection();
        $this->verzichte = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return Collection<int, Zahlung> */
    public function getZahlungen(): Collection
    {
        return $this->zahlungen;
    }

    /** @return Collection<int, Antragsposition> */
    public function getPositionen(): Collection
    {
        return $this->positionen;
    }

    /** @return Collection<int, Verzicht> */
    public function getVerzichte(): Collection
    {
        return $this->verzichte;
    }

    public function verzichtBei(Kostentraeger $kostentraeger): ?Verzicht
    {
        return $this->verzichte->findFirst(static fn ($i, Verzicht $v) => $v->getKostentraeger() === $kostentraeger);
    }

    public function stehtInAntragBei(Kostentraeger $kostentraeger): bool
    {
        return $this->positionen->exists(static fn ($i, Antragsposition $p) => $p->getAntrag()->kostentraeger === $kostentraeger);
    }

    public function getBezahlt(): int
    {
        return array_sum($this->zahlungen->map(static fn (Zahlung $z) => (int) $z->betrag)->toArray());
    }

    /** Zahlungsempfänger mit Nummer oder, wenn es keine gibt, Belegart und Datum. */
    public function getBezeichnung(): string
    {
        return $this->zahlungsempfaenger->name.', '.($this->rechnungsnummer ?? $this->belegart->bezeichnung().' vom '.$this->rechnungsdatum->format('d.m.Y'));
    }

    /** Positiv: noch zu zahlen. Negativ: zu viel gezahlt. */
    public function getNochZuZahlen(): int
    {
        return (int) $this->betrag - $this->getBezahlt();
    }

    public function getZahlungsstatus(): Zahlungsstatus
    {
        $offen = $this->getNochZuZahlen();

        return match (true) {
            $offen < 0 => Zahlungsstatus::Ueberzahlt,
            0 === $offen => Zahlungsstatus::Bezahlt,
            $this->getBezahlt() > 0 => Zahlungsstatus::Teilbezahlt,
            default => Zahlungsstatus::Offen,
        };
    }

    /** Summe aller bewilligten Erstattungen, auch wenn das Geld noch nicht eingegangen ist. */
    public function getBewilligt(): int
    {
        return array_sum($this->positionen->map(static fn (Antragsposition $p) => (int) $p->erstattungsbetrag)->toArray());
    }

    /** Teil der bewilligten Erstattungen, der schon auf dem Empfängerkonto ist. */
    public function getEingegangen(): int
    {
        return array_sum($this->positionen
            ->filter(static fn (Antragsposition $p) => null !== $p->getAntrag()->eingangsdatum)
            ->map(static fn (Antragsposition $p) => (int) $p->erstattungsbetrag)->toArray());
    }

    /** Vom Anwender gezahlt und von keinem Kostenträger übernommen. Zu viel Gezahltes zählt nicht mit. */
    public function getRestbetrag(): int
    {
        return max(0, min($this->getBezahlt(), (int) $this->betrag) - $this->getBewilligt());
    }

    public function isUebererstattet(): bool
    {
        return $this->getBewilligt() > $this->betrag;
    }

    /** Eingereicht, aber noch ohne Kostenübernahmeerklärung. */
    public function hatLaufendenAntrag(): bool
    {
        return $this->positionen->exists(static fn ($i, Antragsposition $p) => Antragsphase::Eingereicht === $p->getAntrag()->getPhase());
    }

    /**
     * Zuständige Kostenträger, bei denen die Rechnung in keinem Antrag steht und auf die auch nicht verzichtet wird.
     *
     * @param iterable<Kostentraeger> $alle
     *
     * @return list<Kostentraeger>
     */
    public function nichtEingereichtBei(iterable $alle): array
    {
        $erledigt = [
            ...$this->positionen->map(static fn (Antragsposition $p) => $p->getAntrag()->kostentraeger)->toArray(),
            ...$this->verzichte->map(static fn (Verzicht $v) => $v->getKostentraeger())->toArray(),
        ];

        $offen = [];
        foreach ($alle as $kostentraeger) {
            if ($kostentraeger->istZustaendigFuer($this) && !\in_array($kostentraeger, $erledigt, true)) {
                $offen[] = $kostentraeger;
            }
        }

        return $offen;
    }

    /**
     * Ob der Restbetrag feststeht: voll bezahlt, jeder Antrag hat eine Erklärung (auch Entwürfe zählen als offen),
     * und bei jedem zuständigen Kostenträger wurde eingereicht oder bewusst verzichtet. War am Rechnungstag keiner
     * zuständig, gibt es nichts abzuwarten. Solange noch gar kein Kostenträger angelegt ist, bleibt alles vorläufig.
     *
     * @param list<Kostentraeger> $alle
     */
    public function istEndgueltig(array $alle): bool
    {
        return $this->getNochZuZahlen() <= 0
            && ([] !== $alle || !$this->positionen->isEmpty() || !$this->verzichte->isEmpty())
            && $this->positionen->forAll(static fn ($i, Antragsposition $p) => null !== $p->getAntrag()->erklaerungsdatum)
            && !$this->nichtEingereichtBei($alle);
    }

    /** Tag, an dem die Rechnung voll bezahlt war, null solange etwas offen ist. */
    private function getVollBezahltAm(): ?\DateTimeImmutable
    {
        $zahlungen = $this->zahlungen->toArray();
        usort($zahlungen, static fn (Zahlung $a, Zahlung $b) => $a->datum <=> $b->datum);
        $summe = 0;
        foreach ($zahlungen as $zahlung) {
            if (($summe += (int) $zahlung->betrag) >= $this->betrag) {
                return $zahlung->datum;
            }
        }

        return null;
    }

    /** Seit wann der Restbetrag feststeht: letzte Kostenübernahmeerklärung oder letzte nötige Zahlung. Null ohne Erklärung oder bei einem Verzicht. */
    public function getStichtag(): ?\DateTimeImmutable
    {
        $daten = array_filter($this->positionen->map(static fn (Antragsposition $p) => $p->getAntrag()->erklaerungsdatum)->toArray());

        // Ein Verzicht hat kein Datum. Der Betrag kann also auch erst später festgestanden haben.
        return $daten && $this->verzichte->isEmpty() ? max([...$daten, $this->getVollBezahltAm()]) : null;
    }

    /** Ob ein Teil in einem anderen Kalenderjahr bezahlt wurde als dem der Fälligkeit. */
    public function istInAnderemJahrBezahlt(): bool
    {
        return $this->zahlungen->exists(fn ($i, Zahlung $z) => $z->datum->format('Y') !== $this->faelligkeit->format('Y'));
    }
}
