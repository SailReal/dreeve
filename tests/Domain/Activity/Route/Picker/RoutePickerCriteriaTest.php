<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityType;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Serialization\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RoutePickerCriteriaTest extends TestCase
{
    public function testJsonRoundTrip(): void
    {
        $criteria = RoutePickerCriteria::create(
            activityType: ActivityType::RUN,
            distance: Kilometer::from(12.5),
            elevation: Meter::from(150),
            movingTimeInSeconds: 4500,
            toleranceInPercent: 10,
        );

        $this->assertSame(
            '{"activityType":"Run","distanceInMeter":12500,"elevationInMeter":150,"movingTimeInSeconds":4500,"toleranceInPercent":10}',
            Json::encode($criteria),
        );
        $this->assertEquals($criteria, RoutePickerCriteria::fromArray((array) Json::decode(Json::encode($criteria))));
    }

    public function testFromArrayWithOnlyOneTarget(): void
    {
        $criteria = RoutePickerCriteria::fromArray(['activityType' => 'Ride', 'movingTimeInSeconds' => 7200]);

        $this->assertNull($criteria->getDistance());
        $this->assertNull($criteria->getElevation());
        $this->assertSame(7200, $criteria->getMovingTimeInSeconds());
        $this->assertSame(RoutePickerCriteria::DEFAULT_TOLERANCE_IN_PERCENT, $criteria->getToleranceInPercent());
    }

    /**
     * @param array<string, mixed> $state
     */
    #[DataProvider('provideInvalidStates')]
    public function testFromArrayThrowsOnInvalidState(array $state, string $expectedMessage): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException($expectedMessage));

        RoutePickerCriteria::fromArray($state);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidStates(): iterable
    {
        yield 'invalid activity type' => [['activityType' => 'Swim', 'distanceInMeter' => 1000], 'Invalid activity type'];
        yield 'no targets' => [['activityType' => 'Ride'], 'At least one target is required'];
        yield 'zero target' => [['activityType' => 'Ride', 'elevationInMeter' => 0], 'Targets must be greater than zero'];
        yield 'tolerance too low' => [['activityType' => 'Ride', 'distanceInMeter' => 1000, 'toleranceInPercent' => 0], 'Tolerance must be between 1 and 100'];
        yield 'tolerance too high' => [['activityType' => 'Ride', 'distanceInMeter' => 1000, 'toleranceInPercent' => 101], 'Tolerance must be between 1 and 100'];
    }
}
