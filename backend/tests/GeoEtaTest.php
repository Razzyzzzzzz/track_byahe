<?php
declare(strict_types=1);

use App\Services\Geo;
use PHPUnit\Framework\TestCase;

final class GeoEtaTest extends TestCase
{
    public function testHaversineKnownDistance(): void
    {
        // 0.01 degree of latitude ≈ 1.1119 km
        $this->assertEqualsWithDelta(1.1119, Geo::haversine(14.95, 120.90, 14.96, 120.90), 0.005);
        $this->assertSame(0.0, Geo::haversine(14.95, 120.90, 14.95, 120.90));
    }
    public function testBearingNorthAndEast(): void
    {
        $this->assertEqualsWithDelta(0.0, Geo::bearing(14.95, 120.9, 14.96, 120.9), 0.5);
        $this->assertEqualsWithDelta(90.0, Geo::bearing(14.95, 120.9, 14.95, 120.91), 0.5);
    }
    public function testProjectionAndEtaFormula(): void
    {
        $pts = [[14.95, 120.90], [14.96, 120.90], [14.97, 120.90]];     // straight north, ≈ 2.224 km
        $cum = Geo::cumulative($pts);
        $this->assertEqualsWithDelta(2.2238, end($cum), 0.01);

        $vehicle = Geo::project($pts, $cum, 14.955, 120.9001);           // ≈ 0.556 km along
        $stop = Geo::project($pts, $cum, 14.965, 120.8999);              // ≈ 1.668 km along
        $remaining = $stop['along'] - $vehicle['along'];
        $this->assertEqualsWithDelta(1.112, $remaining, 0.02);

        $speed = 20.0;                                                    // km/h
        $etaSeconds = $remaining / $speed * 3600;                         // ETA = distance / speed
        $this->assertEqualsWithDelta(200, $etaSeconds, 5);
    }
    public function testPointAt(): void
    {
        $pts = [[14.95, 120.90], [14.96, 120.90]];
        $cum = Geo::cumulative($pts);
        [$lat] = Geo::pointAt($pts, $cum, $cum[1] / 2);
        $this->assertEqualsWithDelta(14.955, $lat, 0.0001);
    }
}
