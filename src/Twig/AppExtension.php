<?php

namespace App\Twig;

use App\Entity\Rechnung;
use App\Service\Betrag;
use App\Service\Rechnungsablage;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function __construct(private readonly Rechnungsablage $ablage)
    {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('euro', static fn (?int $cent) => null === $cent ? '–' : Betrag::schreiben($cent)."\u{a0}€"),
            new TwigFilter('iban', static fn (?string $iban) => $iban ? trim(chunk_split($iban, 4, ' ')) : '–'),
            new TwigFilter('sambapfad', $this->ablage->sambaPfad(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('freigabe_erreichbar', $this->ablage->istErreichbar(...)),
            new TwigFunction('datei_vorhanden', fn (Rechnung $r) => null !== $r->dateipfad && null !== $this->ablage->finde($r->dateipfad)),
        ];
    }
}
