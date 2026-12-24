<?php

namespace App\Controller;

use App\Entity\Antrag;
use App\Enum\Antragsdatum;
use App\Enum\Antragsphase;
use App\Form\AntragTyp;
use App\Form\ErklaerungTyp;
use App\Repository\AntragRepository;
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
    public function neu(Request $request): Response
    {
        return $this->formular($request, new Antrag());
    }

    #[Route('/antraege/{id<\d+>}', name: 'antrag', methods: ['GET'])]
    public function zeigen(Antrag $antrag): Response
    {
        return $this->render('antrag/zeigen.html.twig', ['antrag' => $antrag]);
    }

    #[Route('/antraege/{id<\d+>}/bearbeiten', name: 'antrag_bearbeiten', methods: ['GET', 'POST'])]
    public function bearbeiten(Request $request, Antrag $antrag): Response
    {
        return $this->formular($request, $antrag);
    }

    #[Route('/antraege/{id<\d+>}/erklaerung', name: 'antrag_erklaerung', methods: ['GET', 'POST'])]
    public function erklaerung(Request $request, Antrag $antrag, RechnungRepository $rechnungen): Response
    {
        if (null === $antrag->datum) {
            $this->addFlash('fehler', 'Der Antrag ist noch ein Entwurf. Bitte zuerst das Einreichungsdatum eintragen.');

            return $this->redirectToRoute('antrag_bearbeiten', ['id' => $antrag->getId()]);
        }
        $form = $this->createForm(ErklaerungTyp::class, $antrag)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('erfolg', 'Kostenübernahmeerklärung gespeichert.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }

        return $this->render('antrag/erklaerung.html.twig', ['form' => $form, 'antrag' => $antrag, 'konten' => $rechnungen->eigeneKonten()]);
    }

    #[Route('/antraege/{id<\d+>}/erklaerung/verwerfen', name: 'antrag_erklaerung_verwerfen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function erklaerungVerwerfen(Antrag $antrag): Response
    {
        $antrag->erklaerungVerwerfen();
        $this->em->flush();
        $this->addFlash('erfolg', 'Kostenübernahmeerklärung entfernt.');

        return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
    }

    #[Route('/antraege/{id<\d+>}/loeschen', name: 'antrag_loeschen', methods: ['POST'])]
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

    private function formular(Request $request, Antrag $antrag): Response
    {
        $form = $this->createForm(AntragTyp::class, $antrag)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($antrag);
            $this->em->flush();
            $this->addFlash('erfolg', 'Antrag gespeichert.');

            return $this->redirectToRoute('antrag', ['id' => $antrag->getId()]);
        }

        return $this->render('antrag/formular.html.twig', ['form' => $form, 'antrag' => $antrag]);
    }
}
