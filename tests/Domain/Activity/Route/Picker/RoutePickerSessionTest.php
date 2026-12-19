<?php

declare(strict_types=1);

namespace App\Tests\Domain\Activity\Route\Picker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use PHPUnit\Framework\TestCase;

class RoutePickerSessionTest extends TestCase
{
    public function testDecide(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18 15:00:00'))
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::NOPE)
            ->decide(ActivityId::fromUnprefixed('3'), RoutePickerDecision::SUPER_LIKE)
            ->decide(ActivityId::fromUnprefixed('4'), RoutePickerDecision::LIKE);

        $this->assertSame('2023-10-18', $session->getDayAsString());
        $this->assertEquals(ActivityId::fromUnprefixed('3'), $session->getSuperLike());
        $this->assertEquals([ActivityId::fromUnprefixed('1'), ActivityId::fromUnprefixed('4')], $session->getLikes());
        $this->assertTrue($session->hasDecidedOn(ActivityId::fromUnprefixed('2')));
        $this->assertFalse($session->hasDecidedOn(ActivityId::fromUnprefixed('5')));
    }

    public function testANewSuperLikeTurnsThePreviousOneIntoALike(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::SUPER_LIKE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::SUPER_LIKE);

        $this->assertEquals(ActivityId::fromUnprefixed('2'), $session->getSuperLike());
        $this->assertEquals([ActivityId::fromUnprefixed('1')], $session->getLikes());
    }

    public function testTakeBackADecision(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('1'), RoutePickerDecision::SUPER_LIKE)
            ->decide(ActivityId::fromUnprefixed('2'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('1'), null);

        $this->assertNull($session->getSuperLike());
        $this->assertNull($session->getDecisionFor(ActivityId::fromUnprefixed('1')));
        $this->assertSame(RoutePickerDecision::LIKE, $session->getDecisionFor(ActivityId::fromUnprefixed('2')));
        $this->assertSame([], $session->withoutDecisions()->getDecisions());
    }

    public function testReconsiderTheShortlistRoundAfterRound(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('b'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('c'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('d'), RoutePickerDecision::NOPE);

        $this->assertSame(2, $session->getReconsiderRound());
        $this->assertEquals($this->keys('a', 'b', 'c'), $session->getLikesToReconsider());

        $session = $session
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('b'), RoutePickerDecision::NOPE);

        $this->assertSame(2, $session->getReconsiderRound());
        $this->assertEquals($this->keys('c'), $session->getLikesToReconsider(), 'Only the ones not swiped again in this round');
        $this->assertSame(2, $session->getCurrentRound());

        $session = $session->decide(ActivityId::fromUnprefixed('c'), RoutePickerDecision::LIKE);

        $this->assertSame(3, $session->getReconsiderRound());
        $this->assertEquals($this->keys('a', 'c'), $session->getLikesToReconsider());
        $this->assertSame(['activity-a' => 2, 'activity-c' => 2], $session->getLikeRounds());
    }

    public function testANewLikeJoinsTheCurrentRound(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('b'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('new'), RoutePickerDecision::LIKE);

        $this->assertSame(['activity-b' => 1, 'activity-a' => 2, 'activity-new' => 2], $session->getLikeRounds());
        $this->assertEquals($this->keys('b'), $session->getLikesToReconsider());
    }

    public function testUndo(): void
    {
        $initial = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('b'), RoutePickerDecision::SUPER_LIKE);

        $session = $initial
            ->decide(ActivityId::fromUnprefixed('a'), RoutePickerDecision::LIKE)
            ->decide(ActivityId::fromUnprefixed('c'), RoutePickerDecision::SUPER_LIKE);

        $this->assertSame(
            ['activity-b' => RoutePickerDecision::LIKE, 'activity-a' => RoutePickerDecision::LIKE, 'activity-c' => RoutePickerDecision::SUPER_LIKE],
            $session->getDecisions(),
        );

        $session = $session->undo()->undo();

        $this->assertEquals($initial->getDecisions(), $session->getDecisions());
        $this->assertEquals($initial->getLikeRounds(), $session->getLikeRounds());
        $this->assertTrue($session->canUndo());

        $session = $session->undo()->undo();

        $this->assertSame([], $session->getDecisions());
        $this->assertSame([], $session->getLikeRounds());
        $this->assertFalse($session->canUndo());
        $this->assertEquals($session, $session->undo());
    }

    public function testUndoHistoryIsCapped(): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'));
        for ($i = 0; $i < RoutePickerSession::MAX_UNDO_STEPS + 5; ++$i) {
            $session = $session->decide(ActivityId::fromUnprefixed((string) $i), RoutePickerDecision::NOPE);
        }

        $this->assertCount(RoutePickerSession::MAX_UNDO_STEPS, $session->getHistory());
        $this->assertFalse($session->withoutDecisions()->canUndo());
    }

    public function testParseDay(): void
    {
        $this->assertSame('2023-10-18 00:00:00', RoutePickerSession::parseDay('2023-10-18')->format('Y-m-d H:i:s'));

        $this->expectException(\InvalidArgumentException::class);
        RoutePickerSession::parseDay('18/10/2023');
    }

    /**
     * @return list<ActivityId>
     */
    private function keys(string ...$unprefixed): array
    {
        return array_values(array_map(ActivityId::fromUnprefixed(...), $unprefixed));
    }
}
