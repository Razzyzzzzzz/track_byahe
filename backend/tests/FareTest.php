<?php
declare(strict_types=1);

use App\Services\FareService;
use PHPUnit\Framework\TestCase;

final class FareTest extends TestCase
{
    public function testBaseFareCoversFirstKilometers(): void
    {
        $this->assertSame(13.0, FareService::compute(13, 1.8, 3.2, 4));
        $this->assertSame(13.0, FareService::compute(13, 1.8, 4.0, 4));
    }
    public function testPerKmAfterBase(): void
    {
        $this->assertSame(18.4, FareService::compute(13, 1.8, 7.0, 4));   // 13 + 1.8*3 = 18.4
    }
    public function testTwentyPercentDiscount(): void
    {
        $this->assertSame(10.4, FareService::compute(13, 1.8, 2.0, 4, true, 20));
        $this->assertSame(14.72, FareService::compute(13, 1.8, 7.0, 4, true, 20));
    }
}
