<?php

namespace App\Controller;

use App\Entity\Kostentraeger;
use App\Entity\Rechnung;
use App\Entity\Verzicht;
use App\Entity\Zahlung;
use App\Form\RechnungTyp;
use App\Form\ZahlungTyp;
use App\Repository\KostentraegerRepository;
use App\Repository\RechnungRepository;
use App\Service\Rechnungsablage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/rechnungen')]
final class RechnungController extends AbstractController
{
    /** Nur diese Dateien zeigt der Browser direkt an, alles andere wird heruntergeladen. */
    private const ANZEIGBAR = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(private readonly EntityManagerInterface $em, private readonly RechnungRepository $rechnungen, private readonly KostentraegerRepository $kostentraeger)
    {
    }

    #[Route('', name: 'rechnungen', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $alle = $this->rechnungen->findeFuerJahr();
        $offen = [];
        foreach ($this->kostentraeger->findeAlle() as $k) {
            $offen[$k->getId()] = ['kostentraeger' => $k, 'rechnungen' => array_filter($alle, static fn (Rechnung $r) => [] !== $r->nichtEingereichtBei([$k]))];
        }
        $wahl = $offen[$request->query->getInt('offen')] ?? null;

        return $this->render('rechnung/liste.html.twig', [
            'rechnungen' => $wahl['rechnungen'] ?? $alle,
            'gesamt' => \count($alle),
            'offen' => $offen,
            'wahl' => $wahl['kostentraeger'] ?? null,
        ]);
    }

    #[Route('/neu', name: 'rechnung_neu', methods: ['GET', 'POST'])]
    public function neu(Request $request): Response
    {
        return $this->formular($request, new Rechnung());
    }

    #[Route('/{id<\d{1,9}>}', name: 'rechnung', methods: ['GET'])]
    public function zeigen(Rechnung $rechnung): Response
    {
        $alle = $this->kostentraeger->findeAlle();

        return $this->render('rechnung/zeigen.html.twig', [
            'rechnung' => $rechnung,
            'endgueltig' => $rechnung->istEndgueltig($alle),
            'fehlend' => $rechnung->nichtEingereichtBei($alle),
        ]);
    }

    #[Route('/{id<\d{1,9}>}/bearbeiten', name: 'rechnung_bearbeiten', methods: ['GET', 'POST'])]
    public function bearbeiten(Request $request, Rechnung $rechnung): Response
    {
        return $this->formular($request, $rechnung);
    }

    #[Route('/{id<\d{1,9}>}/loeschen', name: 'rechnung_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function loeschen(Rechnung $rechnung): Response
    {
        if (!$rechnung->getZahlungen()->isEmpty() || !$rechnung->getPositionen()->isEmpty()) {
            $this->addFlash('fehler', 'Die Rechnung hat noch Zahlungen oder Anträge. Bitte zuerst diese entfernen.');

            return $this->redirectToRoute('rechnung', ['id' => $rechnung->getId()]);
        }
        $this->em->remove($rechnung);
        $this->em->flush();
        $this->addFlash('erfolg', 'Rechnung gelöscht. Die Datei in der Freigabe ist unverändert.');

        return $this->redirectToRoute('rechnungen');
    }

    /** Hält fest, dass die Rechnung bei einem Kostenträger bewusst nicht eingereicht wird. */
    #[Route('/{id<\d{1,9}>}/verzicht/{kostentraeger<\d{1,9}>}', name: 'verzicht', methods: ['POST'])]
    #[IsCsrfTokenValid('verzicht')]
    public function verzicht(Request $request, Rechnung $rechnung, #[MapEntity(id: 'kostentraeger')] Kostentraeger $kostentraeger): Response
    {
        if ($rechnung->nichtEingereichtBei([$kostentraeger])) {
            $verzicht = new Verzicht($rechnung, $kostentraeger);
            $verzicht->grund = mb_substr(trim($request->getPayload()->getString('grund')), 0, 200) ?: null;
            $rechnung->getVerzichte()->add($verzicht);
            $this->em->flush();
            $this->addFlash('erfolg', \sprintf('Vermerkt: Die Rechnung wird bei %s nicht eingereicht.', $kostentraeger->bezeichnung));
        }

        return $this->redirectToRoute('rechnung', ['id' => $rechnung->getId()]);
    }

    #[Route('/verzicht/{id<\d{1,9}>}/loeschen', name: 'verzicht_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function verzichtLoeschen(Verzicht $verzicht): Response
    {
        $this->em->remove($verzicht);
        $this->em->flush();
        $this->addFlash('erfolg', 'Vermerk entfernt.');

        return $this->redirectToRoute('rechnung', ['id' => $verzicht->getRechnung()->getId()]);
    }

    #[Route('/{id<\d{1,9}>}/datei', name: 'rechnung_datei', methods: ['GET'])]
    public function datei(Rechnung $rechnung, Rechnungsablage $ablage): Response
    {
        $pfad = null === $rechnung->dateipfad ? null : $ablage->finde($rechnung->dateipfad);
        if (null === $pfad) {
            throw $this->createNotFoundException('Die verlinkte Datei wurde in der Freigabe nicht gefunden.');
        }

        $typ = self::ANZEIGBAR[strtolower(pathinfo($pfad, \PATHINFO_EXTENSION))] ?? null;
        $antwort = new BinaryFileResponse($pfad, 200, [
            'Content-Type' => $typ ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], false);
        $name = str_replace('\\', '_', basename($pfad));
        $antwort->setContentDisposition(
            $typ ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            preg_replace('/[^\x20-\x7e]|%/', '_', $name),
        );

        return $antwort;
    }

    #[Route('/{id<\d{1,9}>}/zahlungen/neu', name: 'zahlung_neu', methods: ['GET', 'POST'])]
    public function zahlungNeu(Request $request, Rechnung $rechnung): Response
    {
        $zahlung = new Zahlung($rechnung);
        $zahlung->datum = new \DateTimeImmutable('today');
        $zahlung->betrag = max(0, $rechnung->getNochZuZahlen()) ?: null;

        return $this->zahlungFormular($request, $zahlung);
    }

    #[Route('/zahlungen/{id<\d{1,9}>}/bearbeiten', name: 'zahlung_bearbeiten', methods: ['GET', 'POST'])]
    public function zahlungBearbeiten(Request $request, Zahlung $zahlung): Response
    {
        return $this->zahlungFormular($request, $zahlung);
    }

    #[Route('/zahlungen/{id<\d{1,9}>}/loeschen', name: 'zahlung_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function zahlungLoeschen(Zahlung $zahlung): Response
    {
        $this->em->remove($zahlung);
        $this->em->flush();
        $this->addFlash('erfolg', 'Zahlung gelöscht.');

        return $this->redirectToRoute('rechnung', ['id' => $zahlung->getRechnung()->getId()]);
    }

    private function formular(Request $request, Rechnung $rechnung): Response
    {
        $alterPfad = $rechnung->dateipfad;
        $form = $this->createForm(RechnungTyp::class, $rechnung)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($rechnung);
            $this->em->flush();
            $this->addFlash('erfolg', 'Rechnung gespeichert.');
            if (null !== $rechnung->dateipfad && $alterPfad !== $rechnung->dateipfad && $this->rechnungen->count(['dateipfad' => $rechnung->dateipfad]) > 1) {
                $this->addFlash('hinweis', 'Dieselbe Datei ist schon mit einer anderen Rechnung verknüpft. Bitte prüfen, ob der Beleg doppelt erfasst ist.');
            }

            return $this->redirectToRoute('rechnung', ['id' => $rechnung->getId()]);
        }

        return $this->render('rechnung/formular.html.twig', ['form' => $form, 'rechnung' => $rechnung]);
    }

    private function zahlungFormular(Request $request, Zahlung $zahlung): Response
    {
        $form = $this->createForm(ZahlungTyp::class, $zahlung)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($zahlung);
            $this->em->flush();
            $this->addFlash('erfolg', 'Zahlung gespeichert.');

            return $this->redirectToRoute('rechnung', ['id' => $zahlung->getRechnung()->getId()]);
        }

        return $this->render('rechnung/zahlung.html.twig', [
            'form' => $form,
            'zahlung' => $zahlung,
            'konten' => $this->rechnungen->eigeneKonten(),
        ]);
    }
}
