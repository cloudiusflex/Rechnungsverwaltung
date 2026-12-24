<?php

namespace App\Controller;

use App\Entity\Rechnung;
use App\Repository\KostentraegerRepository;
use App\Repository\RechnungRepository;
use App\Service\Jahresuebersicht;
use App\Service\Rechnungsablage;
use Dompdf\Dompdf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class UebersichtController extends AbstractController
{
    public function __construct(private readonly RechnungRepository $rechnungen, private readonly KostentraegerRepository $kostentraeger)
    {
    }

    #[Route('/uebersicht', name: 'uebersicht', methods: ['GET'])]
    #[Route('/uebersicht/{jahr}', name: 'uebersicht_jahr', requirements: ['jahr' => '(?!0000)\d{4}'], methods: ['GET'])]
    public function zeigen(?int $jahr = null): Response
    {
        return $this->render('uebersicht/zeigen.html.twig', [
            'uebersicht' => $this->uebersicht($jahr ?? (int) date('Y')),
            'jahre' => $this->rechnungen->jahre(),
        ]);
    }

    #[Route('/uebersicht/{jahr}/csv', name: 'uebersicht_csv', requirements: ['jahr' => '(?!0000)\d{4}'], methods: ['GET'])]
    public function csv(int $jahr, Rechnungsablage $ablage): Response
    {
        $datei = static fn (Rechnung $r) => null === $r->dateipfad ? '' : $ablage->sambaPfad($r->dateipfad).(!$ablage->istErreichbar() || $ablage->finde($r->dateipfad) ? '' : ' (nicht gefunden)');

        return $this->download($this->uebersicht($jahr)->csv($datei), 'text/csv; charset=UTF-8', "restbetraege-$jahr.csv");
    }

    #[Route('/uebersicht/{jahr}/pdf', name: 'uebersicht_pdf', requirements: ['jahr' => '(?!0000)\d{4}'], methods: ['GET'])]
    public function pdf(Request $request, int $jahr, #[Autowire('%kernel.cache_dir%/dompdf')] string $schriftcache): Response
    {
        // Sonst warten alle anderen Seiten, bis die PDF fertig ist.
        $request->getSession()->save();
        // Dompdf hält das ganze Dokument im Speicher. Ein Jahr mit 300 Restbeträgen passt nicht in die üblichen 128 MB.
        ini_set('memory_limit', '768M');
        set_time_limit(300);
        // Sonst schreibt Dompdf in vendor/, wo der Webserver keine Schreibrechte hat.
        is_dir($schriftcache) || mkdir($schriftcache, 0777, true);
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'fontCache' => $schriftcache]);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml($this->renderView('uebersicht/pdf.html.twig', ['uebersicht' => $this->uebersicht($jahr)]));
        $pdf->render();

        return $this->download($pdf->output(), 'application/pdf', "restbetraege-$jahr.pdf");
    }

    private function uebersicht(int $jahr): Jahresuebersicht
    {
        return new Jahresuebersicht($jahr, $this->rechnungen->findeFuerJahr($jahr), $this->kostentraeger->findeAlle());
    }

    private function download(string $inhalt, string $typ, string $name): Response
    {
        return new Response($inhalt, 200, ['Content-Type' => $typ, 'Content-Disposition' => "attachment; filename=\"$name\""]);
    }
}
