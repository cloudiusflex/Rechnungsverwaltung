<?php

namespace App\Controller;

use App\Entity\Antrag;
use App\Entity\Kostentraeger;
use App\Entity\Rechnung;
use App\Enum\Antragsdatum;
use App\Enum\Antragsphase;
use App\Form\AntragTyp;
use App\Form\EingangTyp;
use App\Form\EinreichungTyp;
use App\Form\ErklaerungTyp;
use App\Repository\AntragRepository;
use App\Repository\KostentraegerRepository;
use App\Repository\RechnungRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class AntragController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Startseite: alle Anträge, filterbar nach Phase und Zeitraum. */
    #[Route('/', name: 'antraege', methods: ['GET'])]
    public function liste(Request $request, AntragRepository $antraege): Response
    {
        $phase = Antragsphase::tryFrom($request->query->getString('phase'));
        $nach = Antragsdatum::tryFrom($request->query->getString('nach')) ?? Antragsdatum::Eingereicht;
        $von = $this->tag($request->query->getString('von'));
        $bis = $this->tag($request->query->getString('bis'));

        $imZeitraum = array_filter($antraege->findeAlle(), static function (Antrag $a) use ($nach, $von, $bis) {
            $datum = $a->{$nach->value};

            return (!$von && !$bis) || ($datum && (!$von || $datum >= $von) && (!$bis || $datum <= $bis));
        });

        return $this->render('antrag/liste.html.twig', [
            'antraege' => array_filter($imZeitraum, static fn (Antrag $a) => null === $phase || $a->getPhase() === $phase),
            'anzahlen' => array_count_values(array_map(static fn (Antrag $a) => $a->getPhase()->value, $imZeitraum)),
            'gesamt' => \count($imZeitraum),
            'phasen' => Antragsphase::cases(),
            'phase' => $phase,
            'daten' => Antragsdatum::cases(),
            'nach' => $nach,
            'von' => $von,
            'bis' => $bis,
        ]);
    }

    #[Route('/antraege/neu', name: 'antrag_neu', methods: ['GET', 'POST'])]
    public function neu(Request $request, AntragRepository $antraege, KostentraegerRepository $kostentraeger): Response
    {
        $antrag = new Antrag();
        if ($id = $this->nummer($request, 'kostentraeger')) {
            $antrag->kostentraeger = $kostentraeger->find($id);
        }
        // Gleiche Rechnungen bei einem anderen Kostenträger einreichen, einzelne lassen sich abwählen.
        if (($id = $this->nummer($request, 'vorlage')) && $vorlage = $antraege->find($id)) {
            $rechnungen = $vorlage->getRechnungen();
            $andere = array_values(array_filter($kostentraeger->findeAlle(), static fn (Kostentraeger $k) => $k !== $vorlage->kostentraeger
                && [] !== array_filter($rechnungen, $k->istZustaendigFuer(...))));
            // Bei mehreren zur Auswahl hakt app.js nach der Wahl ab, was dort schon erledigt ist.
            if (1 === \count($andere)) {
                $antrag->kostentraeger = $andere[0];
                $rechnungen = array_filter($rechnungen, static fn (Rechnung $r) => [] !== $r->nichtEingereichtBei($andere));
            }
            $antrag->setRechnungen($rechnungen);
        }

        return $this->formular($request, $antrag);
    }

    #[Route('/antraege/{id<\d{1,9}>}', name: 'antrag', methods: ['GET', 'POST'])]
    public function zeigen(Request $request, Antrag $antrag, AntragRepository $antraege, RechnungRepository $rechnungen): Response
    {
        // Der nächste Schritt lässt sich direkt hier eintragen.
        $heute = new \DateTimeImmutable('today');
        $form = match ($antrag->getPhase()) {
            Antragsphase::Entwurf => $this->createForm(EinreichungTyp::class, ['datum' => $heute], ['stand_von' => $antrag]),
            Antragsphase::ErklaerungErhalten => $this->createForm(EingangTyp::class, [
                'eingangsdatum' => $heute,
                'empfaengerkonto' => $antrag->empfaengerkonto ?? $antraege->letztesEmpfaengerkonto(),
            ], ['eingereicht_am' => $antrag->datum, 'stand_von' => $antrag]),
            default => null,
        };
        $form?->handleRequest($request);
        // Der Schritt wurde schon in einem anderen Fenster eingetragen, sein Formular gibt es nicht mehr.
        if ($request->isMethod('POST') && !$form?->isSubmitted()) {
            $this->addFlash('fehler', 'Nicht gespeichert: Der Antrag wurde inzwischen geändert. Hier steht der aktuelle Stand.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }
        if ($form?->isSubmitted() && $form->isValid()) {
            foreach ($form->getData() as $feld => $wert) {
                $antrag->$feld = $wert;
            }
            $this->em->flush();
            $this->addFlash('erfolg', Antragsphase::Eingereicht === $antrag->getPhase() ? 'Antrag als eingereicht eingetragen.' : 'Zahlungseingang eingetragen.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }

        return $this->render('antrag/zeigen.html.twig', ['antrag' => $antrag, 'form' => $form, 'konten' => $rechnungen->eigeneKonten()]);
    }

    #[Route('/antraege/{id<\d{1,9}>}/bearbeiten', name: 'antrag_bearbeiten', methods: ['GET', 'POST'])]
    public function bearbeiten(Request $request, Antrag $antrag): Response
    {
        return $this->formular($request, $antrag);
    }

    #[Route('/antraege/{id<\d{1,9}>}/erklaerung', name: 'antrag_erklaerung', methods: ['GET', 'POST'])]
    public function erklaerung(Request $request, Antrag $antrag, RechnungRepository $rechnungen): Response
    {
        if (null === $antrag->datum) {
            $this->addFlash('fehler', 'Der Antrag ist noch ein Entwurf. Bitte zuerst das Einreichungsdatum eintragen.');

            return $this->redirectToRoute('antrag_bearbeiten', ['id' => $antrag->getId()]);
        }
        $antrag->erstattungskonto ??= $antrag->kostentraeger->kontonummer;
        $form = $this->createForm(ErklaerungTyp::class, $antrag)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('erfolg', 'Kostenübernahmeerklärung gespeichert.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }

        return $this->render('antrag/erklaerung.html.twig', ['form' => $form, 'antrag' => $antrag, 'konten' => $rechnungen->eigeneKonten()]);
    }

    #[Route('/antraege/{id<\d{1,9}>}/erklaerung/verwerfen', name: 'antrag_erklaerung_verwerfen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function erklaerungVerwerfen(Antrag $antrag): Response
    {
        $antrag->erklaerungVerwerfen();
        $this->em->flush();
        $this->addFlash('erfolg', 'Kostenübernahmeerklärung entfernt.');

        return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
    }

    #[Route('/antraege/{id<\d{1,9}>}/loeschen', name: 'antrag_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function loeschen(Antrag $antrag): Response
    {
        if (null !== $antrag->erklaerungsdatum) {
            $this->addFlash('fehler', 'Zu diesem Antrag gibt es eine Kostenübernahmeerklärung. Bitte zuerst diese entfernen.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }
        $this->em->remove($antrag);
        $this->em->flush();
        $this->addFlash('erfolg', 'Antrag gelöscht.');

        return $this->redirectToRoute('antraege');
    }

    private function tag(string $wert): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $wert) ?: null;
    }

    /** Nummer aus der Adresszeile, 0 wenn sie fehlt oder für die Datenbank zu groß ist. */
    private function nummer(Request $request, string $name): int
    {
        $nummer = $request->query->getInt($name);

        return $nummer > 0 && $nummer <= 2147483647 ? $nummer : 0;
    }

    private function formular(Request $request, Antrag $antrag): Response
    {
        $form = $this->createForm(AntragTyp::class, $antrag)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Wer doch einreicht, verzichtet nicht mehr.
            foreach ($antrag->getRechnungen() as $rechnung) {
                if ($verzicht = $rechnung->verzichtBei($antrag->kostentraeger)) {
                    $rechnung->getVerzichte()->removeElement($verzicht);
                }
            }
            $this->em->persist($antrag);
            $this->em->flush();
            $this->addFlash('erfolg', 'Antrag gespeichert.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }

        return $this->render('antrag/formular.html.twig', ['form' => $form, 'antrag' => $antrag]);
    }
}
