<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker\SwipeRouteCandidate;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Activity\Route\Picker\SwipeRouteCandidate\SwipeRouteCandidate;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\ContainerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SwipeRouteCandidateCommandHandlerTest extends ContainerTestCase
{
    public function testHandle(): void
    {
        $commandBus = $this->getContainer()->get(CommandBus::class);
        foreach ([['1', 'nope'], ['2', 'like'], ['3', 'superLike'], ['4', 'superLike'], ['1', null]] as [$candidateKey, $decision]) {
            $commandBus->dispatch(SwipeRouteCandidate::fromPayload(Input::from(array_filter([
                'day' => '2023-10-18',
                'candidateKey' => 'activity-'.$candidateKey,
                'decision' => $decision,
            ]))));
        }

        $this->assertSame(
            [
                'activity-2' => RoutePickerDecision::LIKE,
                'activity-3' => RoutePickerDecision::LIKE,
                'activity-4' => RoutePickerDecision::SUPER_LIKE,
            ],
            $this->getContainer()->get(RoutePickerSessionRepository::class)->find(SerializableDateTime::fromString('2023-10-18'))->getDecisions(),
        );
        $this->assertTrue(
            $this->getContainer()->get(RoutePickerSessionRepository::class)->find(SerializableDateTime::fromString('2023-10-18'))
                ->hasDecidedOn(ActivityId::fromUnprefixed('3'))
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidPayloads')]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload, string $expectedExceptionMessage): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload($expectedExceptionMessage));

        SwipeRouteCandidate::fromPayload(Input::from($payload));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidPayloads(): iterable
    {
        $valid = ['day' => '2023-10-18', 'candidateKey' => 'activity-1', 'decision' => 'like'];

        yield 'invalid day' => [[...$valid, 'day' => 'tomorrow'], 'The "day" must be a date formatted as YYYY-MM-DD.'];
        yield 'missing candidate key' => [[...$valid, 'candidateKey' => ''], 'The "candidateKey" must be a valid activity id.'];
        yield 'invalid candidate key' => [[...$valid, 'candidateKey' => '1'], 'The "candidateKey" must be a valid activity id.'];
        yield 'invalid decision' => [[...$valid, 'decision' => 'maybe'], 'The "decision" must be one of like, superLike or nope.'];
    }
}
