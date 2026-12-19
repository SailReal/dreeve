<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Match;

use App\Domain\Geography\Grid\RouteGrid;
use App\Domain\Geography\Grid\RouteWaypoints;
use App\Infrastructure\Serialization\Json;

/**
 * The stored route signature of an activity in the shape needed to compare two routes.
 */
final readonly class RouteFingerprint
{
    /**
     * @param array<int, int> $cells flipped cell keys, so intersecting two fingerprints stays linear
     */
    private function __construct(
        private int $cellCount,
        private array $cells,
        private RouteWaypoints $waypoints,
        private int $distanceInMeter,
    ) {
    }

    public static function fromCompressed(
        int $cellCount,
        string $compressedCells,
        string $compressedWaypoints,
        int $distanceInMeter,
    ): self {
        $cells = Json::uncompressAndDecode($compressedCells);
        assert(is_array($cells));
        $waypoints = Json::uncompressAndDecode($compressedWaypoints);
        assert(is_array($waypoints));

        return new self(
            cellCount: $cellCount,
            cells: array_flip($cells),
            waypoints: RouteWaypoints::fromArray(array_values(array_map(intval(...), $waypoints))),
            distanceInMeter: $distanceInMeter,
        );
    }

    public function getCellCount(): int
    {
        return $this->cellCount;
    }

    public function getDistanceInMeter(): int
    {
        return $this->distanceInMeter;
    }

    public function hasEnoughCells(): bool
    {
        return $this->cellCount >= RouteGrid::MIN_CELL_COUNT;
    }

    /**
     * Cheap pre-check on distance and cell count only, so the expensive comparison
     * can be skipped for routes that can never match.
     */
    public function isComparableTo(self $other): bool
    {
        if (!$this->hasEnoughCells() || !$other->hasEnoughCells()) {
            return false;
        }

        $shortest = min($this->distanceInMeter, $other->distanceInMeter);
        $longest = max($this->distanceInMeter, $other->distanceInMeter);
        if ($shortest < floor($longest * RouteGrid::MAX_DISTANCE_RATIO)) {
            return false;
        }

        $fewestCells = min($this->cellCount, $other->cellCount);
        $mostCells = max($this->cellCount, $other->cellCount);

        return $fewestCells >= floor($mostCells * RouteGrid::THRESHOLD);
    }

    public function matches(self $other): bool
    {
        // Passing the smaller set first keeps the intersection linear in the smaller set.
        $intersection = $other->cellCount <= $this->cellCount
            ? count(array_intersect_key($other->cells, $this->cells))
            : count(array_intersect_key($this->cells, $other->cells));

        if ($intersection < RouteGrid::THRESHOLD * max($this->cellCount, $other->cellCount)) {
            return false;
        }

        // Without the absolute ceiling the allowance grows with the route, leaving long routes
        // without any geometric constraint at all.
        $maxWaypointDrift = min(
            RouteGrid::MAX_WAYPOINT_DRIFT_RATIO * min($this->distanceInMeter, $other->distanceInMeter),
            RouteGrid::MAX_WAYPOINT_DRIFT_IN_METER,
        );

        return $this->waypoints->maxDistanceInMeterTo($other->waypoints) <= $maxWaypointDrift;
    }
}
