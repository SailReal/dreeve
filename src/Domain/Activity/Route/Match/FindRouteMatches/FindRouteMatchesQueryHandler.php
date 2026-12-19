<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Match\FindRouteMatches;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Match\RouteFingerprint;
use App\Domain\Activity\Route\Match\RouteMatch;
use App\Domain\Activity\Route\Match\RouteMatches;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Geography\Grid\RouteGrid;
use App\Infrastructure\CQRS\Query\Query;
use App\Infrastructure\CQRS\Query\QueryHandler;
use App\Infrastructure\CQRS\Query\Response;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\KmPerHour;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Doctrine\DBAL\Connection;

final readonly class FindRouteMatchesQueryHandler implements QueryHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @param Query<Response> $query
     */
    public function handle(Query $query): Response
    {
        assert($query instanceof FindRouteMatches);

        $subject = $this->connection->executeQuery(
            <<<SQL
                SELECT ActivityRouteSignature.cellCount,
                       ActivityRouteSignature.cells,
                       ActivityRouteSignature.waypoints,
                       Activity.activityType,
                       Activity.worldType,
                       Activity.distance
                FROM ActivityRouteSignature
                INNER JOIN Activity ON Activity.activityId = ActivityRouteSignature.activityId
                WHERE ActivityRouteSignature.activityId = :activityId
            SQL,
            ['activityId' => (string) $query->getActivityId()]
        )->fetchAssociative();

        if (false === $subject) {
            return new FindRouteMatchesResponse(RouteMatches::empty());
        }

        $subjectFingerprint = RouteFingerprint::fromCompressed(
            cellCount: (int) $subject['cellCount'],
            compressedCells: $subject['cells'],
            compressedWaypoints: $subject['waypoints'],
            distanceInMeter: (int) $subject['distance'],
        );
        if (!$subjectFingerprint->hasEnoughCells()) {
            return new FindRouteMatchesResponse(RouteMatches::empty());
        }

        $subjectCellCount = $subjectFingerprint->getCellCount();
        $subjectDistance = $subjectFingerprint->getDistanceInMeter();

        $candidates = $this->connection->executeQuery(
            <<<SQL
                SELECT ActivityRouteSignature.activityId,
                       ActivityRouteSignature.cellCount,
                       ActivityRouteSignature.cells,
                       ActivityRouteSignature.waypoints,
                       Activity.name,
                       Activity.sportType,
                       Activity.distance,
                       Activity.movingTimeInSeconds,
                       Activity.averageSpeed,
                       Activity.startDateTime
                FROM ActivityRouteSignature
                INNER JOIN Activity ON Activity.activityId = ActivityRouteSignature.activityId
                WHERE Activity.activityType IS :activityType
                  AND Activity.worldType IS :worldType
                  AND Activity.distance BETWEEN :minDistance AND :maxDistance
                  AND ActivityRouteSignature.cellCount >= :minCellCount
                  AND ActivityRouteSignature.cellCount BETWEEN :minCandidateCellCount AND :maxCandidateCellCount
                ORDER BY Activity.movingTimeInSeconds ASC,
                         Activity.startDateTime ASC,
                         ActivityRouteSignature.activityId ASC
            SQL,
            [
                'activityType' => $subject['activityType'],
                'worldType' => $subject['worldType'],
                'minDistance' => (int) floor($subjectDistance * RouteGrid::MAX_DISTANCE_RATIO),
                'maxDistance' => (int) ceil($subjectDistance / RouteGrid::MAX_DISTANCE_RATIO),
                'minCellCount' => RouteGrid::MIN_CELL_COUNT,
                'minCandidateCellCount' => (int) floor($subjectCellCount * RouteGrid::THRESHOLD),
                'maxCandidateCellCount' => (int) ceil($subjectCellCount / RouteGrid::THRESHOLD),
            ]
        )->fetchAllAssociative();

        $matches = [];
        $startDateTimes = [];
        $averageSpeeds = [];

        foreach ($candidates as $candidate) {
            $candidateFingerprint = RouteFingerprint::fromCompressed(
                cellCount: (int) $candidate['cellCount'],
                compressedCells: $candidate['cells'],
                compressedWaypoints: $candidate['waypoints'],
                distanceInMeter: (int) $candidate['distance'],
            );
            if (!$subjectFingerprint->matches($candidateFingerprint)) {
                continue;
            }

            $activityId = (string) $candidate['activityId'];
            $matches[] = $candidate;
            $startDateTimes[$activityId] = SerializableDateTime::fromString((string) $candidate['startDateTime']);
            $averageSpeeds[$activityId] = (float) $candidate['averageSpeed'];
        }

        $timestamps = array_map(fn (SerializableDateTime $startDateTime): int => $startDateTime->getTimestamp(), $startDateTimes);
        // Sorting copies keeps $matches in fastest-first order; ties fall back to that same order.
        arsort($timestamps);
        $recencyRanks = array_flip(array_keys($timestamps));
        arsort($averageSpeeds);
        $speedRanks = array_flip(array_keys($averageSpeeds));

        $routeMatches = RouteMatches::empty();
        $rank = 0;

        foreach ($matches as $match) {
            $activityId = (string) $match['activityId'];

            $routeMatches->add(RouteMatch::fromState(
                activityId: ActivityId::fromString($activityId),
                rank: ++$rank,
                recencyRank: $recencyRanks[$activityId] + 1,
                speedRank: $speedRanks[$activityId] + 1,
                name: (string) $match['name'],
                sportType: SportType::from((string) $match['sportType']),
                distance: Meter::from((int) $match['distance'])->toKilometer(),
                movingTimeInSeconds: (int) $match['movingTimeInSeconds'],
                averageSpeed: KmPerHour::from((float) $match['averageSpeed']),
                startDateTime: $startDateTimes[$activityId],
                isCurrentActivity: $activityId === (string) $query->getActivityId(),
            ));
        }

        return new FindRouteMatchesResponse($routeMatches);
    }
}
