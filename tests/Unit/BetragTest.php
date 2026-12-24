<?php

namespace App\Tests\Unit;

use App\Service\Betrag;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BetragTest extends TestCase
{
    #[TestWith(['12,5', 1250])]
    #[TestWith(['12.50', 1250])]
    #[TestWith(['1.234', 123400])]
    #[TestWith(['1.234,56 €', 123456])]
    #[TestWith(['0', 0])]
    #[TestWith(['0,07', 7])]
    public function testLesen(string $text, int $cent): void
    {
        self::assertSame($cent, Betrag::lesen($text));
    }

    #[TestWith(['-5'])]
    #[TestWith(['1,234'])]
    #[TestWith(['1.23,4'])]
    #[TestWith(['abc'])]
    #[TestWith(['99999999'])]
    public function testUngueltig(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Betrag::lesen($text);
    }

    public function testSchreiben(): void
    {
        self::assertSame('1.234,05', Betrag::schreiben(123405));
        self::assertSame('1234,05', Betrag::schreiben(123405, false));
        self::assertSame('-0,50', Betrag::schreiben(-50));
    }
}
