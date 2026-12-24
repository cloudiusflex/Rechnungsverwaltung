<?php

namespace App\Controller;

use App\Service\Rechnungsablage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class DateiController extends AbstractController
{
    /** Ordnerinhalt für die Dateiauswahl im Rechnungsformular. */
    #[Route('/dateien', name: 'dateien', methods: ['GET'])]
    public function dateien(Rechnungsablage $ablage, #[MapQueryParameter] string $ordner = ''): JsonResponse
    {
        $inhalt = $ablage->inhalt($ordner);

        return null === $inhalt
            ? $this->json(['fehler' => $ablage->istErreichbar() ? 'Diesen Ordner gibt es nicht.' : 'Die Rechnungsfreigabe ist auf dem Server nicht erreichbar.'], 404)
            : $this->json($inhalt);
    }
}
