<?php

namespace App\Controller;

use App\Entity\Rechnung;
use App\Entity\Zahlungsempfaenger;
use App\Form\ZahlungsempfaengerTyp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/zahlungsempfaenger')]
final class ZahlungsempfaengerController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'zahlungsempfaenger', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->render('zahlungsempfaenger/liste.html.twig', [
            'liste' => $this->em->getRepository(Zahlungsempfaenger::class)->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/neu', name: 'zahlungsempfaenger_neu', methods: ['GET', 'POST'])]
    public function neu(Request $request): Response
    {
        return $this->formular($request, new Zahlungsempfaenger());
    }

    #[Route('/{id<\d{1,9}>}/bearbeiten', name: 'zahlungsempfaenger_bearbeiten', methods: ['GET', 'POST'])]
    public function bearbeiten(Request $request, Zahlungsempfaenger $zahlungsempfaenger): Response
    {
        return $this->formular($request, $zahlungsempfaenger);
    }

    #[Route('/{id<\d{1,9}>}/loeschen', name: 'zahlungsempfaenger_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function loeschen(Zahlungsempfaenger $zahlungsempfaenger): Response
    {
        if ($this->em->getRepository(Rechnung::class)->count(['zahlungsempfaenger' => $zahlungsempfaenger])) {
            $this->addFlash('fehler', 'Für diesen Zahlungsempfänger gibt es Rechnungen, er kann nicht gelöscht werden.');
        } else {
            $this->em->remove($zahlungsempfaenger);
            $this->em->flush();
            $this->addFlash('erfolg', 'Zahlungsempfänger gelöscht.');
        }

        return $this->redirectToRoute('zahlungsempfaenger');
    }

    private function formular(Request $request, Zahlungsempfaenger $zahlungsempfaenger): Response
    {
        $form = $this->createForm(ZahlungsempfaengerTyp::class, $zahlungsempfaenger)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($zahlungsempfaenger);
            $this->em->flush();
            $this->addFlash('erfolg', 'Zahlungsempfänger gespeichert.');

            return $this->redirectToRoute('zahlungsempfaenger');
        }

        return $this->render('zahlungsempfaenger/formular.html.twig', ['form' => $form, 'zahlungsempfaenger' => $zahlungsempfaenger]);
    }
}
