<?php

namespace App\Controller;

use App\Entity\Antrag;
use App\Entity\Kostentraeger;
use App\Entity\Verzicht;
use App\Form\KostentraegerTyp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/kostentraeger')]
final class KostentraegerController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'kostentraeger', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->render('kostentraeger/liste.html.twig', [
            'liste' => $this->em->getRepository(Kostentraeger::class)->findBy([], ['bezeichnung' => 'ASC']),
        ]);
    }

    #[Route('/neu', name: 'kostentraeger_neu', methods: ['GET', 'POST'])]
    public function neu(Request $request): Response
    {
        return $this->formular($request, new Kostentraeger());
    }

    #[Route('/{id<\d{1,9}>}/bearbeiten', name: 'kostentraeger_bearbeiten', methods: ['GET', 'POST'])]
    public function bearbeiten(Request $request, Kostentraeger $kostentraeger): Response
    {
        return $this->formular($request, $kostentraeger);
    }

    #[Route('/{id<\d{1,9}>}/loeschen', name: 'kostentraeger_loeschen', methods: ['POST'])]
    #[IsCsrfTokenValid('loeschen')]
    public function loeschen(Kostentraeger $kostentraeger): Response
    {
        if ($this->em->getRepository(Antrag::class)->count(['kostentraeger' => $kostentraeger])) {
            $this->addFlash('fehler', 'Für diesen Kostenträger gibt es Anträge, er kann nicht gelöscht werden.');
        } elseif ($anzahl = $this->em->getRepository(Verzicht::class)->count(['kostentraeger' => $kostentraeger])) {
            $this->addFlash('fehler', \sprintf('Für diesen Kostenträger gibt es Vermerke „Wird nicht eingereicht“ (%d). Mit ihm gingen sie verloren, deshalb kann er nicht gelöscht werden. Ist er nicht mehr zuständig, trage bitte „Zuständig bis“ ein.', $anzahl));
        } else {
            $this->em->remove($kostentraeger);
            $this->em->flush();
            $this->addFlash('erfolg', 'Kostenträger gelöscht.');
        }

        return $this->redirectToRoute('kostentraeger');
    }

    private function formular(Request $request, Kostentraeger $kostentraeger): Response
    {
        $form = $this->createForm(KostentraegerTyp::class, $kostentraeger)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($kostentraeger);
            $this->em->flush();
            $this->addFlash('erfolg', 'Kostenträger gespeichert.');

            return $this->redirectToRoute('kostentraeger');
        }

        return $this->render('kostentraeger/formular.html.twig', ['form' => $form, 'kostentraeger' => $kostentraeger]);
    }
}
