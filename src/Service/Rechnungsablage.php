<?php

namespace App\Service;

/**
 * Lesender Zugriff auf die Rechnungsdateien in der Samba-Freigabe.
 *
 * Gespeichert wird nur der Pfad innerhalb der Freigabe. So bleiben die Verknüpfungen gültig,
 * wenn sich der Name des Servers oder der Freigabe ändert.
 */
final class Rechnungsablage
{
    public function __construct(private readonly string $sambaPfad, private readonly string $ordner)
    {
    }

    /**
     * Macht aus einem eingegebenen Samba-Pfad den Pfad innerhalb der Freigabe.
     *
     * @throws \InvalidArgumentException mit einer Meldung für den Anwender
     */
    public function relativerPfad(string $eingabe): string
    {
        $pfad = str_replace('\\', '/', trim($eingabe, " \t\r\n\""));
        if (preg_match('~^(smb|file):/*(.*)$~is', $pfad, $m)) {
            // Aus dem Dateimanager kopierte Adressen sind URL-kodiert.
            $pfad = '//'.rawurldecode($m[2]);
        }

        if (preg_match('~^[a-z]:~i', $pfad)) {
            throw new \InvalidArgumentException(\sprintf('Laufwerksbuchstaben kennt der Server nicht. Bitte den Pfad mit %s beginnen.', $this->sambaPfad));
        }
        if (str_starts_with($pfad, '/')) {
            $freigabe = rtrim(str_replace('\\', '/', $this->sambaPfad), '/').'/';
            // Windows unterscheidet bei Server und Freigabe nicht zwischen Groß- und Kleinschreibung.
            if (0 !== mb_stripos($pfad, $freigabe)) {
                throw new \InvalidArgumentException(\sprintf('Die Datei muss in der Freigabe %s liegen.', $this->sambaPfad));
            }
            $pfad = mb_substr($pfad, mb_strlen($freigabe));
        }

        $teile = array_values(array_filter(explode('/', $pfad), static fn (string $t) => '' !== $t && '.' !== $t));
        if (!$teile || \in_array('..', $teile, true) || str_contains($pfad, "\0")) {
            throw new \InvalidArgumentException('Das ist kein gültiger Dateipfad.');
        }

        return implode('/', $teile);
    }

    public function sambaPfad(string $relativ): string
    {
        return rtrim($this->sambaPfad, '\\/').'\\'.str_replace('/', '\\', $relativ);
    }

    public function istErreichbar(): bool
    {
        return is_dir($this->ordner) && is_readable($this->ordner);
    }

    /** Pfad auf dem Server, oder null, wenn die Datei fehlt oder außerhalb der Freigabe liegt. */
    public function finde(string $relativ): ?string
    {
        $pfad = $this->aufloesen($relativ);

        return null !== $pfad && is_file($pfad) && is_readable($pfad) ? $pfad : null;
    }

    /** @return array{ordner: list<string>, dateien: list<string>}|null */
    public function inhalt(string $relativ): ?array
    {
        $pfad = $this->aufloesen($relativ);
        if (null === $pfad || !is_dir($pfad) || false === $namen = @scandir($pfad)) {
            return null;
        }

        $inhalt = ['ordner' => [], 'dateien' => []];
        foreach ($namen as $name) {
            // Versteckte Einträge und Namen, die JSON nicht darstellen kann, auslassen.
            if (str_starts_with($name, '.') || !mb_check_encoding($name, 'UTF-8')) {
                continue;
            }
            $inhalt[is_dir($pfad.'/'.$name) ? 'ordner' : 'dateien'][] = $name;
        }
        natcasesort($inhalt['ordner']);
        natcasesort($inhalt['dateien']);

        return ['ordner' => array_values($inhalt['ordner']), 'dateien' => array_values($inhalt['dateien'])];
    }

    private function aufloesen(string $relativ): ?string
    {
        if (str_contains($relativ, "\0") || false === $wurzel = realpath($this->ordner)) {
            return null;
        }
        // Umlaute aus einem Mac bestehen aus zwei Zeichen, getippte aus einem. Beides sieht gleich aus.
        $pfad = false;
        foreach (array_unique(array_filter([$relativ, normalizer_normalize($relativ, \Normalizer::FORM_C), normalizer_normalize($relativ, \Normalizer::FORM_D)], is_string(...))) as $schreibweise) {
            if (false !== $pfad = realpath($wurzel.'/'.$schreibweise)) {
                break;
            }
        }

        // realpath löst ".." und Symlinks auf, danach muss der Pfad noch in der Freigabe liegen.
        return false !== $pfad && ($pfad === $wurzel || str_starts_with($pfad, $wurzel.'/')) ? $pfad : null;
    }
}
