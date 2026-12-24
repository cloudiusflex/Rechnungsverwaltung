<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AnmeldungController extends AbstractController
{
    #[Route('/anmelden', name: 'anmelden', methods: ['GET', 'POST'])]
    public function anmelden(AuthenticationUtils $utils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('antraege');
        }

        return $this->render('sicherheit/anmelden.html.twig', [
            'fehler' => $utils->getLastAuthenticationError(),
            'benutzername' => $utils->getLastUsername(),
        ]);
    }

    #[Route('/abmelden', name: 'abmelden', methods: ['POST'])]
    public function abmelden(): never
    {
        throw new \LogicException('Übernimmt die Firewall.');
    }
}
