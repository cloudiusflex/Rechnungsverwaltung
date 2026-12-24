<?php

namespace App\Service;

/** Umwandlung zwischen deutscher Schreibweise und Cent, ohne Fließkommazahlen. */
final class Betrag
{
    /** @throws \InvalidArgumentException */
    public static function lesen(string $text): int
    {
        $text = trim(str_replace(['€', "\u{a0}", ' '], '', $text));

        // Entweder Tausenderpunkte (1.234 oder 1.234,56) oder ein einzelnes Dezimalzeichen (12,5 oder 12.50).
        if (preg_match('/^(\d{1,3}(?:\.\d{3})+)(?:,(\d{1,2}))?$/', $text, $m) || preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $text, $m)) {
            $euro = ltrim(str_replace('.', '', $m[1]), '0');
            if (\strlen($euro) <= 7) {
                return (int) $euro * 100 + (int) str_pad($m[2] ?? '', 2, '0');
            }
        }

        throw new \InvalidArgumentException('Bitte einen Betrag wie 123,45 eingeben.');
    }

    public static function schreiben(int $cent, bool $tausenderpunkte = true): string
    {
        $abs = abs($cent);

        return ($cent < 0 ? '-' : '').number_format(intdiv($abs, 100), 0, '', $tausenderpunkte ? '.' : '').','.\sprintf('%02d', $abs % 100);
    }
}
