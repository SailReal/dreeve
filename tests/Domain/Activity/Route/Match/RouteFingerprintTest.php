<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Match;

use App\Domain\Activity\Route\Match\RouteFingerprint;
use App\Infrastructure\Serialization\Json;
use App\Tests\Domain\Activity\Route\Signature\ActivityRouteSignatureBuilder;
use PHPUnit\Framework\TestCase;

class RouteFingerprintTest extends TestCase
{
    public function testMatchesTheSameRoute(): void
    {
        $this->assertTrue($this->fingerprint(range(1, 20))->matches($this->fingerprint(range(1, 20))));
        $this->assertTrue($this->fingerprint(range(1, 20))->matches($this->fingerprint([...range(1, 16), 901, 902, 903, 904])));
    }

    public function testDoesNotMatchARouteThatOnlyPartlyOverlaps(): void
    {
        $this->assertFalse($this->fingerprint(range(1, 20))->matches($this->fingerprint([...range(1, 10), ...range(901, 910)])));
    }

    public function testDoesNotMatchARouteThatDriftsTooFar(): void
    {
        $waypoints = $this->defaultWaypoints();
        $waypoints[6] += 3600;

        $this->assertFalse($this->fingerprint(range(1, 20))->matches($this->fingerprint(range(1, 20), waypoints: array_values($waypoints))));
    }

    public function testIsComparableTo(): void
    {
        $subject = $this->fingerprint(range(1, 20), distanceInMeter: 10000);

        $this->assertTrue($subject->isComparableTo($this->fingerprint(range(1, 20), distanceInMeter: 10900)));
        $this->assertTrue($subject->isComparableTo($this->fingerprint(range(1, 16), distanceInMeter: 9100)));
        $this->assertFalse($subject->isComparableTo($this->fingerprint(range(1, 20), distanceInMeter: 12000)), 'Too long');
        $this->assertFalse($subject->isComparableTo($this->fingerprint(range(1, 20), distanceInMeter: 8000)), 'Too short');
        $this->assertFalse($subject->isComparableTo($this->fingerprint(range(1, 30))), 'Too many cells');
        $this->assertFalse($subject->isComparableTo($this->fingerprint(range(1, 5))), 'Too few cells to compare at all');
    }

    public function testHasEnoughCells(): void
    {
        $this->assertTrue($this->fingerprint(range(1, 10))->hasEnoughCells());
        $this->assertFalse($this->fingerprint(range(1, 9))->hasEnoughCells());
    }

    /**
     * @return list<int>
     */
    private function defaultWaypoints(): array
    {
        return ActivityRouteSignatureBuilder::fromDefaults()->build()->getWaypoints()->toArray();
    }

    /**
     * @param list<int>      $cells
     * @param list<int>|null $waypoints
     */
    private function fingerprint(array $cells, int $distanceInMeter = 10000, ?array $waypoints = null): RouteFingerprint
    {
        return RouteFingerprint::fromCompressed(
            cellCount: count($cells),
            compressedCells: (string) Json::encodeAndCompress($cells),
            compressedWaypoints: (string) Json::encodeAndCompress($waypoints ?? $this->defaultWaypoints()),
            distanceInMeter: $distanceInMeter,
        );
    }
}
