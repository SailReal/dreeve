<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\RouteCandidate;
use App\Domain\Activity\Route\Picker\RouteCandidateRanker;
use App\Domain\Activity\Route\Picker\RouteCandidates;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use PHPUnit\Framework\TestCase;

class RouteCandidateRankerTest extends TestCase
{
    public function testRankOnDistance(): void
    {
        $candidates = RouteCandidates::fromArray([
            RouteCandidateBuilder::fromDefaults()->withKey('too-long')->withDistance(61)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('a-bit-short')->withDistance(45)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('spot-on')->withDistance(50)->withLastActivityOn('2023-10-01')->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('spot-on-longer-ago')->withDistance(50)->withLastActivityOn('2023-05-01')->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('too-short')->withDistance(39)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('on-the-edge')->withDistance(60)->build(),
        ]);

        $this->assertSame(
            ['activity-spot-on-longer-ago', 'activity-spot-on', 'activity-a-bit-short', 'activity-on-the-edge'],
            $this->rank($candidates, RoutePickerCriteria::create(
                activityType: ActivityType::RIDE,
                distance: Kilometer::from(50),
                elevation: null,
                movingTimeInSeconds: null,
            )),
        );
    }

    public function testRankOnAllTargets(): void
    {
        $candidates = RouteCandidates::fromArray([
            RouteCandidateBuilder::fromDefaults()->withKey('too-hilly')->withElevation(800)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('slower')->withMovingTimeInSeconds(4000)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('exact')->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('too-slow')->withMovingTimeInSeconds(5000)->build(),
            RouteCandidateBuilder::fromDefaults()->withKey('flatter-and-shorter')->withElevation(450)->withDistance(48)->build(),
        ]);

        $this->assertSame(
            ['activity-exact', 'activity-slower', 'activity-flatter-and-shorter'],
            $this->rank($candidates, RoutePickerCriteria::create(
                activityType: ActivityType::RIDE,
                distance: Kilometer::from(50),
                elevation: Meter::from(500),
                movingTimeInSeconds: 3600,
                toleranceInPercent: 15,
            )),
        );
    }

    /**
     * @return list<string>
     */
    private function rank(RouteCandidates $candidates, RoutePickerCriteria $criteria): array
    {
        return array_values(new RouteCandidateRanker()->rank($candidates, $criteria)->map(
            static fn (RouteCandidate $candidate): string => (string) $candidate->getKey(),
        ));
    }
}
