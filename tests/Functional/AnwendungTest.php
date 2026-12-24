<?php

namespace App\Tests\Functional;

use App\Entity\Rechnung;
use App\Security\PostgresAnmeldung;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Braucht eine migrierte PostgreSQL-Testdatenbank, siehe README. */
final class AnwendungTest extends WebTestCase
{
    private const IBAN = 'DE89370400440532013000';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::getContainer()->get(Connection::class)->executeStatement('TRUNCATE rechnung, zahlung, kostentraeger, antrag, antragsposition, verzicht, zahlungsempfaenger RESTART IDENTITY');
        self::getContainer()->get('cache.rate_limiter')->clear();
        $ordner = self::getContainer()->getParameter('kernel.project_dir').'/var/test-rechnungen/2026';
        is_dir($ordner) || mkdir($ordner, 0777, true);
        file_put_contents($ordner.'/labor.pdf', '%PDF-1.4 Test');
    }

    public function testAnmeldungIstPflicht(): void
    {
        foreach (['/', '/rechnungen', '/dateien', '/uebersicht/2026/csv'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/anmelden', null, $url);
        }
    }

    public function testFalscheAnmeldungUndSperre(): void
    {
        $this->anmelden('rechnungen', 'falsch');
        self::assertSelectorExists('.meldung.fehler');
        $this->anmelden('postgres', 'test-pw');
        self::assertSelectorExists('.meldung.fehler');
        for ($i = 0; $i < 5; ++$i) {
            $this->anmelden('rechnungen', 'falsch');
        }
        $this->anmelden('rechnungen', 'test-pw');
        self::assertSelectorTextContains('.meldung.fehler', 'fehlgeschlagene Anmeldeversuche');
    }

    public function testOhnePasswortpruefungBleibtDieAnmeldungGesperrt(): void
    {
        $anmeldung = new class(self::getContainer()->get(Connection::class), new NullLogger()) extends PostgresAnmeldung {
            protected function verbinde(string $passwort): bool
            {
                return true; // wie "trust" in pg_hba.conf
            }
        };
        self::assertFalse($anmeldung->pruefe('irgendwas'));
    }

    public function testVonDerRechnungBisZurErstattung(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        self::assertSelectorTextContains('h1', 'Erstattungsanträge');

        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'Beihilfe', 'kontonummer' => 'DE89 3704 0044 0532 0130 00']);
        foreach (['L-1' => '1.200,50', 'L-2' => '80'] as $nummer => $betrag) {
            $this->senden('/rechnungen/neu', 'rechnung_typ', [
                'zahlungsempfaenger' => 'Labor Süd', 'rechnungsnummer' => $nummer, 'rechnungsdatum' => '2026-01-10',
                'faelligkeit' => '2026-02-10', 'betrag' => $betrag, 'dateipfad' => '\\\\nas\\rechnungen\\2026\\labor.pdf',
            ]);
            self::assertSelectorTextContains('.meldung.erfolg', 'Rechnung gespeichert');
        }
        $this->client->request('GET', '/rechnungen/1/datei');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        $this->senden('/rechnungen/1/zahlungen/neu', 'zahlung_typ', ['datum' => '2026-02-01', 'betrag' => '1000', 'kontonummer' => self::IBAN]);
        self::assertSelectorTextContains('main', 'Teilbezahlt');
        $this->senden('/rechnungen/1/zahlungen/neu', 'zahlung_typ', ['datum' => '2026-02-02', 'kontonummer' => self::IBAN]);
        self::assertSelectorTextContains('main', 'Bezahlt');

        // Gleicher Name, andere Schreibweise: kein zweiter Zahlungsempfänger, doppelte Nummer wird erkannt
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'labor süd', 'rechnungsnummer' => 'L-1', 'rechnungsdatum' => '2026-01-10', 'betrag' => '1'], false);
        self::assertSelectorTextContains('form.formular', 'schon erfasst');
        $this->client->request('GET', '/zahlungsempfaenger');
        self::assertSelectorCount(1, 'main tbody tr');

        // Entwurf, danach Einreichung und Austausch der Rechnungen
        $this->senden('/antraege/neu', 'antrag_typ', ['kostentraeger' => '1', 'rechnungen' => ['1', '2']]);
        self::assertSelectorTextContains('h1', 'Entwurf');
        $this->client->request('GET', '/antraege/1/erklaerung');
        self::assertResponseRedirects('/antraege/1/bearbeiten');
        $this->senden('/antraege/1/bearbeiten', 'antrag_typ', ['datum' => '2026-02-05', 'rechnungen' => ['1']]);
        self::assertSelectorTextContains('h1', 'Eingereicht');
        self::assertSelectorCount(1, 'main tbody tr');

        $this->client->request('GET', '/uebersicht/2026');
        self::assertSelectorTextContains('main tbody', 'Vorläufig, Erklärung fehlt');

        $crawler = $this->client->request('GET', '/antraege/1/erklaerung');
        $form = $crawler->selectButton('Speichern')->form();
        $form['erklaerung_typ[erklaerungsdatum]'] = '2026-03-01';
        $form['erklaerung_typ[eingangsdatum]'] = '2026-03-05';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422, 'Betrag und Empfängerkonto fehlen');
        $form['erklaerung_typ[positionen][0][erstattungsbetrag]'] = '600,25';
        $form['erklaerung_typ[empfaengerkonto]'] = self::IBAN;
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Erstattung eingegangen');

        $this->client->request('GET', '/uebersicht/2026');
        self::assertSelectorTextContains('main tbody', 'Endgültig seit 01.03.2026');
        self::assertSelectorTextContains('main tfoot', '600,25');
        $this->client->request('GET', '/uebersicht/2025');
        self::assertSelectorTextContains('main', 'keine Rechnung');
        $this->client->request('GET', '/uebersicht/2026/csv');
        self::assertStringContainsString('600,25;"Endgültig seit', $this->client->getResponse()->getContent());
        $this->client->request('GET', '/uebersicht/2026/pdf');
        self::assertStringStartsWith('%PDF', $this->client->getResponse()->getContent());

        // Filter nach Phase und Datum
        foreach (['' => 1, '?phase=eingegangen' => 1, '?phase=entwurf' => 0, '?nach=erklaerungsdatum&von=2026-03-01&bis=2026-03-01' => 1, '?nach=eingangsdatum&bis=2026-03-04' => 0, '?von=quatsch&phase[]=x' => 400] as $filter => $anzahl) {
            $this->client->request('GET', '/'.$filter);
            400 === $anzahl ? self::assertResponseStatusCodeSame(400) : self::assertSelectorCount($anzahl, 'main tbody tr');
        }

        // Mit Erklärung sind die Rechnungen festgeschrieben, auch gegen manipulierte Eingaben
        $this->senden('/antraege/1/bearbeiten', 'antrag_typ', ['datum' => '2026-02-05', 'rechnungen' => ['2']]);
        self::assertSelectorTextContains('main tbody', 'L-1');
        $this->client->request('GET', '/antraege/1');
        $this->client->submitForm('Erklärung entfernen');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Eingereicht');

        // Löschen nur, wenn nichts mehr daran hängt
        $this->client->request('GET', '/rechnungen/1');
        $this->client->submit($this->client->getCrawler()->filter('.gefahr')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.meldung.fehler', 'noch Zahlungen');
        $this->client->request('GET', '/antraege/1');
        $this->client->submitForm('Löschen');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(2, $em->getRepository(Rechnung::class)->count());
        $this->client->request('POST', '/rechnungen/2/loeschen');
        self::assertSame(2, $em->getRepository(Rechnung::class)->count(), 'Ohne CSRF-Token wird nichts gelöscht.');
    }

    public function testZweiterAntragVerzichtUndSchnelleintraege(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        foreach (['Beihilfe', 'PKV'] as $name) {
            $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => $name, 'kontonummer' => self::IBAN]);
        }
        foreach (['R-1', 'R-2'] as $nummer) {
            $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'Praxis', 'rechnungsnummer' => $nummer, 'rechnungsdatum' => '2026-01-10', 'betrag' => '100']);
        }
        $this->senden('/antraege/neu?kostentraeger=1', 'antrag_typ', ['rechnungen' => ['1', '2']]);

        // Schnelleintrag: ohne Datum passiert nichts, mit Datum ist der Antrag eingereicht
        $this->client->submitForm('Als eingereicht eintragen', ['einreichung_typ[datum]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('h1', 'Entwurf');
        $this->client->submitForm('Als eingereicht eintragen', ['einreichung_typ[datum]' => '2026-02-01']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Eingereicht');
        self::assertSelectorNotExists('.naechster');

        // R-2 geht nicht an die PKV: nur R-1 wird übernommen
        $this->client->request('GET', '/rechnungen/2');
        $this->client->submitForm('Wird nicht eingereicht', ['grund' => 'Selbstbehalt']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.vermerke', 'PKV: wird nicht eingereicht (Selbstbehalt)');
        $this->client->request('GET', '/rechnungen?offen=2');
        self::assertSelectorCount(1, 'main tbody tr');
        $crawler = $this->client->request('GET', '/antraege/neu?vorlage=1');
        self::assertSame('2', $crawler->filter('#antrag_typ_kostentraeger option[selected]')->attr('value'));
        self::assertSame(['1'], $crawler->filter('#rechnungswahl input[checked]')->extract(['value']));
        self::assertSame('1 2', $crawler->filter('#rechnungswahl input[value="2"]')->attr('data-erledigt'));

        // Wer doch einreicht, hebt den Vermerk auf
        $this->senden('/antraege/neu?vorlage=1', 'antrag_typ', ['rechnungen' => ['1', '2']]);
        $this->client->request('GET', '/rechnungen/2');
        self::assertSelectorNotExists('.vermerke');

        // Zahlungseingang direkt am Antrag, falsche IBAN wird abgewiesen
        $form = $this->client->request('GET', '/antraege/1/erklaerung')->selectButton('Speichern')->form();
        $form['erklaerung_typ[erklaerungsdatum]'] = '2026-03-01';
        $form['erklaerung_typ[positionen][0][erstattungsbetrag]'] = '50';
        $form['erklaerung_typ[positionen][1][erstattungsbetrag]'] = '50';
        $this->client->submit($form);
        $this->client->followRedirect();
        $this->client->submitForm('Zahlungseingang eintragen', ['eingang_typ[eingangsdatum]' => '2026-03-05', 'eingang_typ[empfaengerkonto]' => 'DE00']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('h1', 'Erklärung erhalten');
        $this->client->submitForm('Zahlungseingang eintragen', ['eingang_typ[eingangsdatum]' => '2026-03-05', 'eingang_typ[empfaengerkonto]' => self::IBAN]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Erstattung eingegangen');
    }

    public function testAltesFensterUeberschreibtNichts(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'PKV', 'kontonummer' => self::IBAN]);
        foreach (['A', 'B', 'C'] as $nummer) {
            $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'Praxis', 'rechnungsnummer' => $nummer, 'rechnungsdatum' => '2026-01-10', 'betrag' => '100']);
        }
        $this->senden('/antraege/neu', 'antrag_typ', ['kostentraeger' => '1', 'datum' => '2026-02-01', 'rechnungen' => ['1', '2']]);

        // Die Erklärung ist offen, da wird die Rechnungsauswahl geändert. Die Beträge gehörten sonst zu falschen Rechnungen.
        $alt = $this->client->request('GET', '/antraege/1/erklaerung')->selectButton('Speichern')->form();
        $this->senden('/antraege/1/bearbeiten', 'antrag_typ', ['rechnungen' => ['2', '3']]);
        $alt['erklaerung_typ[erklaerungsdatum]'] = '2026-03-01';
        $alt['erklaerung_typ[positionen][0][erstattungsbetrag]'] = '80';
        $alt['erklaerung_typ[positionen][1][erstattungsbetrag]'] = '0';
        $this->client->submit($alt);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form.formular', 'inzwischen geändert');

        // Auch der Geldeingang gilt nur für die Beträge, die beim Öffnen zu sehen waren.
        $this->senden('/antraege/1/erklaerung', 'erklaerung_typ', ['erklaerungsdatum' => '2026-03-01', 'positionen' => [['erstattungsbetrag' => '80'], ['erstattungsbetrag' => '0']]]);
        $eingang = $this->client->getCrawler()->selectButton('Zahlungseingang eintragen')->form(['eingang_typ[eingangsdatum]' => '2026-03-05', 'eingang_typ[empfaengerkonto]' => self::IBAN]);
        $this->senden('/antraege/1/erklaerung', 'erklaerung_typ', ['positionen' => [['erstattungsbetrag' => '60'], ['erstattungsbetrag' => '0']]]);
        $this->client->submit($eingang);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'inzwischen geändert');

        $alt = $this->client->request('GET', '/rechnungen/1/bearbeiten')->selectButton('Speichern')->form();
        $this->senden('/rechnungen/1/bearbeiten', 'rechnung_typ', ['betrag' => '150']);
        $alt['rechnung_typ[kontoinhaber]'] = 'Dr. Muster';
        $this->client->submit($alt);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(15000, (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT betrag FROM rechnung WHERE id = 1'));
    }

    public function testDatenUndDublettenWerdenGeprueft(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'Beihilfe', 'kontonummer' => self::IBAN]);
        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'beihilfe'], false);
        self::assertSelectorTextContains('form.formular', 'gibt es schon');

        $rechnung = ['zahlungsempfaenger' => 'Praxis', 'rechnungsnummer' => 'RE-1', 'rechnungsdatum' => '2026-01-10', 'betrag' => '100'];
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['rechnungsdatum' => '0026-01-10'] + $rechnung, false);
        self::assertSelectorTextContains('form.formular', 'vierstellig');
        $this->senden('/rechnungen/neu', 'rechnung_typ', $rechnung);
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['rechnungsnummer' => 're-1'] + $rechnung, false);
        self::assertSelectorTextContains('form.formular', 'schon erfasst');

        $this->senden('/antraege/neu', 'antrag_typ', ['kostentraeger' => '1', 'datum' => '2026-02-01', 'rechnungen' => ['1']]);
        $erklaerung = ['erklaerungsdatum' => '2026-03-01', 'positionen' => [['erstattungsbetrag' => '130', 'bemerkung' => '']]];
        $this->senden('/antraege/1/erklaerung', 'erklaerung_typ', ['bearbeitungsnummer' => str_repeat('x', 101)] + $erklaerung, false);
        self::assertResponseStatusCodeSame(422);
        $this->senden('/antraege/1/erklaerung', 'erklaerung_typ', $erklaerung);
        self::assertSelectorTextContains('.meldung.hinweis', 'höher als der Rechnungsbetrag');
        $this->client->submitForm('Zahlungseingang eintragen', ['eingang_typ[eingangsdatum]' => '2025-03-05', 'eingang_typ[empfaengerkonto]' => self::IBAN]);
        self::assertResponseStatusCodeSame(422);
        $this->senden('/antraege/1/bearbeiten', 'antrag_typ', ['datum' => '2026-04-01'], false);
        self::assertSelectorTextContains('form.formular', 'nicht vor der Einreichung');

        // Der alte Antrag behält das Konto, von dem er erstattet wurde.
        $this->senden('/kostentraeger/1/bearbeiten', 'kostentraeger_typ', ['kontonummer' => 'DE75512108001245126199']);
        $this->client->request('GET', '/antraege/1');
        self::assertSelectorTextContains('.daten', 'DE89 3704');
    }

    public function testBelegdatumZiehtFaelligkeitMit(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['belegart' => 'taxi', 'zahlungsempfaenger' => 'Taxi', 'rechnungsdatum' => '2026-12-28', 'betrag' => '18,40']);
        $this->senden('/rechnungen/1/bearbeiten', 'rechnung_typ', ['rechnungsdatum' => '2025-12-28']);
        self::assertSame('2025-12-28', self::getContainer()->get(Connection::class)->fetchOne('SELECT faelligkeit FROM rechnung'));
    }

    public function testVermerkSchuetztKostentraegerUndAbgelaufeneAnmeldungWirdGemeldet(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'PKV']);
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'Praxis', 'rechnungsnummer' => '1', 'rechnungsdatum' => '2026-01-10', 'betrag' => '100']);
        $this->client->submitForm('Wird nicht eingereicht');
        $this->client->request('GET', '/kostentraeger');
        $this->client->submitForm('Löschen');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.meldung.fehler', 'Vermerke');

        $form = $this->client->request('GET', '/rechnungen/neu')->selectButton('Speichern')->form();
        $this->client->getCookieJar()->clear();
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.meldung.fehler', 'Nicht gespeichert');
    }

    public function testVerzichtZuruecknehmen(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/kostentraeger/neu', 'kostentraeger_typ', ['bezeichnung' => 'Beihilfe', 'kontonummer' => self::IBAN]);
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'Praxis', 'rechnungsnummer' => '1', 'rechnungsdatum' => '2026-01-10', 'betrag' => '100']);
        $this->client->request('POST', '/rechnungen/1/verzicht/1');
        $this->client->request('GET', '/rechnungen/1');
        self::assertSelectorNotExists('.vermerke', 'Ohne CSRF-Token passiert nichts.');
        $this->client->submitForm('Wird nicht eingereicht');
        $this->client->followRedirect();
        self::assertSelectorExists('.vermerke');
        $this->client->submitForm('Zurücknehmen');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.vermerke');
        self::assertSelectorTextContains('main', 'Noch nicht eingereicht bei Beihilfe');
    }

    public function testBarBezahlterTaxibeleg(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/rechnungen/neu', 'rechnung_typ', ['belegart' => 'taxi', 'zahlungsempfaenger' => 'Taxi Huber', 'rechnungsdatum' => '2026-05-04', 'betrag' => '23,50']);
        self::assertSelectorTextContains('h1', 'Taxi Huber, Taxibeleg vom 04.05.2026');
        $this->senden('/rechnungen/1/zahlungen/neu', 'zahlung_typ', ['zahlungsart' => 'karte'], false);
        self::assertSelectorTextContains('form.formular', 'außer bei Barzahlung');
        $this->senden('/rechnungen/1/zahlungen/neu', 'zahlung_typ', ['zahlungsart' => 'bar']);
        $this->client->request('GET', '/uebersicht/2026');
        self::assertSelectorTextContains('main tfoot', '23,50');

        $this->senden('/rechnungen/neu', 'rechnung_typ', ['zahlungsempfaenger' => 'Praxis', 'rechnungsdatum' => '2026-05-04', 'betrag' => '5'], false);
        self::assertResponseStatusCodeSame(422, 'Eine Rechnung braucht eine Nummer.');
    }

    public function testFehlerhafteEingaben(): void
    {
        $this->anmelden('rechnungen', 'test-pw');
        $this->senden('/rechnungen/neu', 'rechnung_typ', [
            'zahlungsempfaenger' => 'X', 'rechnungsnummer' => '1', 'rechnungsdatum' => '2026-02-10', 'faelligkeit' => '2026-01-01',
            'betrag' => 'viel', 'kontonummer' => 'DE00', 'dateipfad' => 'Z:\\a.pdf',
        ], false);
        self::assertResponseStatusCodeSame(422);
        foreach (['Fälligkeit darf nicht', 'Betrag wie 123,45', 'IBAN', 'Laufwerksbuchstaben'] as $text) {
            self::assertSelectorTextContains('form.formular', $text);
        }
        $this->client->request('GET', '/dateien?ordner=../..');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/dateien?ordner=2026');
        self::assertSame(['ordner' => [], 'dateien' => ['labor.pdf']], json_decode($this->client->getResponse()->getContent(), true));
    }

    private function anmelden(string $name, string $passwort): void
    {
        $this->client->request('GET', '/anmelden');
        $this->client->submitForm('Anmelden', ['benutzername' => $name, 'passwort' => $passwort]);
        $this->client->followRedirect();
    }

    private function senden(string $url, string $name, array $werte, bool $weiter = true): void
    {
        $form = $this->client->request('GET', $url)->selectButton('Speichern')->form();
        $daten = $form->getPhpValues();
        $daten[$name] = array_replace($daten[$name], $werte);
        $this->client->request('POST', $url, $daten);
        if ($weiter) {
            self::assertResponseRedirects();
            $this->client->followRedirect();
        }
    }
}
