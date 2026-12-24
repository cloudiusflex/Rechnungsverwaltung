<?php

namespace App\Tests\Unit;

use App\Service\Rechnungsablage;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RechnungsablageTest extends TestCase
{
    private string $basis;
    private Rechnungsablage $ablage;

    protected function setUp(): void
    {
        $this->basis = sys_get_temp_dir().'/ablage-'.bin2hex(random_bytes(6));
        mkdir($this->basis.'/freigabe/2026', 0777, true);
        touch($this->basis.'/geheim.pdf');
        touch($this->basis.'/freigabe/2026/Müller.pdf');
        symlink($this->basis.'/geheim.pdf', $this->basis.'/freigabe/link.pdf');
        $this->ablage = new Rechnungsablage('\\\\nas\\rechnungen', $this->basis.'/freigabe');
    }

    protected function tearDown(): void
    {
        unlink($this->basis.'/freigabe/link.pdf');
        unlink($this->basis.'/freigabe/2026/Müller.pdf');
        unlink($this->basis.'/geheim.pdf');
        rmdir($this->basis.'/freigabe/2026');
        rmdir($this->basis.'/freigabe');
        rmdir($this->basis);
    }

    #[TestWith(['\\\\nas\\rechnungen\\2026\\Müller.pdf'])]
    #[TestWith(['"\\\\NAS\\Rechnungen\\2026\\Müller.pdf"'])]
    #[TestWith(['//nas/rechnungen/2026/Müller.pdf'])]
    #[TestWith(['smb://nas/rechnungen/2026/Müller.pdf'])]
    #[TestWith(['smb://nas/rechnungen/2026/M%C3%BCller.pdf'])]
    #[TestWith(['2026/Müller.pdf'])]
    public function testSchreibweisenDesPfads(string $eingabe): void
    {
        self::assertSame('2026/Müller.pdf', $this->ablage->relativerPfad($eingabe));
    }

    #[TestWith(['Z:\\2026\\a.pdf'])]
    #[TestWith(['\\\\anderer\\rechnungen\\a.pdf'])]
    #[TestWith(['\\\\nas\\rechnungen-alt\\a.pdf'])]
    #[TestWith(['../geheim.pdf'])]
    #[TestWith(['\\\\nas\\rechnungen\\'])]
    public function testUngueltigerPfad(string $eingabe): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ablage->relativerPfad($eingabe);
    }

    public function testBleibtInDerFreigabe(): void
    {
        self::assertNotNull($this->ablage->finde('2026/Müller.pdf'));
        self::assertNotNull($this->ablage->finde("2026/Mu\u{308}ller.pdf"), 'Umlaut in der Schreibweise des Mac');
        self::assertNull($this->ablage->finde('../geheim.pdf'));
        self::assertNull($this->ablage->finde('link.pdf'));
        self::assertNull($this->ablage->inhalt('..'));
        self::assertSame(['ordner' => [], 'dateien' => ['Müller.pdf']], $this->ablage->inhalt('2026'));
    }
}
