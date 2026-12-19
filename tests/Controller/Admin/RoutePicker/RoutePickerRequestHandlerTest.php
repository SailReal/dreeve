<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\RoutePicker;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityWithRawData;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Activity\Route\Signature\ActivityRouteSignatureRepository;
use App\Domain\Geography\Grid\RouteCells;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Tests\Controller\Admin\AdminWebTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\Domain\Activity\Route\Signature\ActivityRouteSignatureBuilder;
use Symfony\Component\DomCrawler\Crawler;

class RoutePickerRequestHandlerTest extends AdminWebTestCase
{
    private const string POLYLINE = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';

    public function testRendersTheEmptyStateForTomorrow(): void
    {
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#drawer-navigation a[title="Route picker"][aria-selected="true"]'));
        // The test clock is set to 2023-10-17.
        $this->assertSame('2023-10-18', $crawler->filter('input[name="day"][type="date"]')->attr('value'));
        $this->assertSame('2023-10-18', $crawler->filter('form[data-dispatch-command="save-route-picker-criteria"] input[name="day"]')->attr('value'));
        $this->assertSame('/admin/route-picker?day=2023-10-18', $crawler->filter('form[data-dispatch-command="save-route-picker-criteria"]')->attr('data-redirect'));
        $this->assertSame('20', $crawler->filter('input[name="tolerance"]')->attr('value'));
        $this->assertStringContainsString('Tell us what you are up for to get route suggestions.', $crawler->filter('main')->text());
        $this->assertCount(0, $crawler->filter('[data-route-picker]'));
    }

    public function testFallsBackToTomorrowForADayThatHasPassed(): void
    {
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker?day=2023-10-16');

        $this->assertResponseIsSuccessful();
        $this->assertSame('2023-10-18', $crawler->filter('input[name="day"][type="date"]')->attr('value'));
    }

    public function testPrefillsTheFormWithTheMostRecentCriteria(): void
    {
        $this->getContainer()->get(RoutePickerSessionRepository::class)->save(
            RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))->withCriteria(RoutePickerCriteria::create(
                activityType: ActivityType::RIDE,
                distance: Kilometer::from(62.5),
                elevation: Meter::from(800),
                movingTimeInSeconds: 9000,
                toleranceInPercent: 10,
            ))
        );
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker?day=2023-10-21');

        $this->assertResponseIsSuccessful();
        $this->assertSame('2023-10-21', $crawler->filter('input[name="day"][type="date"]')->attr('value'));
        $this->assertSame(
            ['62.5', '800', '2', '30', '10'],
            array_map(
                static fn (string $name): ?string => $crawler->filter(sprintf('input[name="%s"]', $name))->attr('value'),
                ['distance', 'elevation', 'movingTime[hours]', 'movingTime[minutes]', 'tolerance'],
            ),
        );
        $this->assertCount(0, $crawler->filter('[data-route-picker]'), 'The criteria belong to another day');
    }

    public function testRendersTheDeckShortlistAndPick(): void
    {
        $this->addActivity('loop-1', range(1, 20), '2023-01-01', distance: 50);
        $this->addActivity('loop-2', range(1, 20), '2023-06-01', distance: 52);
        $this->addActivity('river', range(101, 120), '2023-02-01', distance: 48);
        $this->addActivity('hills', range(201, 220), '2023-03-01', distance: 55);
        $this->addActivity('lake', range(301, 320), '2023-04-01', distance: 50);
        $this->addActivity('forest', range(401, 420), '2023-05-01', distance: 49);
        $this->addActivity('way-too-long', range(501, 520), '2023-05-02', distance: 120);

        $this->getContainer()->get(RoutePickerSessionRepository::class)->save(
            RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))
                ->withCriteria(RoutePickerCriteria::create(
                    activityType: ActivityType::RIDE,
                    distance: Kilometer::from(50),
                    elevation: null,
                    movingTimeInSeconds: null,
                ))
                ->decide(ActivityId::fromUnprefixed('lake'), RoutePickerDecision::NOPE)
                ->decide(ActivityId::fromUnprefixed('forest'), RoutePickerDecision::LIKE)
                ->decide(ActivityId::fromUnprefixed('hills'), RoutePickerDecision::SUPER_LIKE)
        );
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker?day=2023-10-18');

        $this->assertResponseIsSuccessful();

        $deck = $crawler->filter('[data-route-picker]');
        $this->assertSame('2023-10-18', $deck->attr('data-day'));
        $this->assertSame('swipe-route-candidate', $deck->attr('data-swipe-command'));
        $this->assertSame(
            ['activity-loop-1', 'activity-river'],
            $deck->filter('[data-route-picker-card]')->extract(['data-candidate-key']),
        );
        $this->assertSame(
            ['loop-2', 'river'],
            $deck->filter('[data-route-picker-card] h4')->each(static fn (Crawler $title): string => $title->text()),
        );
        $this->assertStringContainsString('2× · Last done on 01-06-2023', $deck->filter('[data-route-picker-card]')->first()->text());
        $this->assertNotSame('[]', $deck->filter('[data-route-picker-card] [data-route-picker-map]')->first()->attr('data-route'));

        $shortlist = $crawler->filter('[data-route-picker-shortlist] > li');
        $this->assertSame(['activity-forest'], $shortlist->extract(['data-route-picker-shortlist-item']));
        $this->assertSame('1', $crawler->filter('[data-route-picker-shortlist-count]')->text());
        $this->assertSame(
            ['activity-forest', 'activity-forest'],
            $shortlist->filter('form[data-dispatch-command="swipe-route-candidate"] input[name="candidateKey"]')->extract(['value']),
        );

        $pick = $crawler->filter('[data-route-picker-pick]');
        $this->assertStringContainsString('Your route for Wednesday, 18-10-2023', $pick->text());
        $this->assertSame('hills', $pick->filter('h3')->text());
        $this->assertSame('/activities/activity-hills/route.gpx', $pick->filter('a[download]')->attr('href'));
    }

    public function testReconsidersTheShortlistOnceEveryRouteIsSwiped(): void
    {
        $this->addActivity('loop', range(1, 20), '2023-01-01', distance: 50);
        $this->addActivity('river', range(101, 120), '2023-02-01', distance: 48);
        $this->addActivity('hills', range(201, 220), '2023-03-01', distance: 55);
        $this->saveSessionWithDecisions(
            ['loop', RoutePickerDecision::LIKE],
            ['river', RoutePickerDecision::LIKE],
            ['hills', RoutePickerDecision::NOPE],
        );
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker?day=2023-10-18');

        $this->assertResponseIsSuccessful();
        $deck = $crawler->filter('[data-route-picker]');
        $this->assertSame('reconsider', $deck->attr('data-mode'));
        $this->assertSame('true', $deck->attr('data-can-undo'));
        $this->assertSame('undo-route-candidate-swipe', $deck->attr('data-undo-command'));
        $this->assertStringContainsString('Round 2', $deck->text());
        $this->assertSame(['activity-loop', 'activity-river'], $deck->filter('[data-route-picker-card]')->extract(['data-candidate-key']));
        $this->assertCount(0, $crawler->filter('[data-route-picker-pick]'));
    }

    public function testPicksTheOnlyRouteLeftOnTheShortlist(): void
    {
        $this->addActivity('loop', range(1, 20), '2023-01-01', distance: 50);
        $this->addActivity('river', range(101, 120), '2023-02-01', distance: 48);
        $this->saveSessionWithDecisions(
            ['loop', RoutePickerDecision::LIKE],
            ['river', RoutePickerDecision::LIKE],
            ['loop', RoutePickerDecision::LIKE],
            ['river', RoutePickerDecision::NOPE],
        );
        $this->client->loginUser($this->adminUser());

        $crawler = $this->client->request('GET', '/admin/route-picker?day=2023-10-18');

        $this->assertResponseIsSuccessful();
        $pick = $crawler->filter('[data-route-picker-pick]');
        $this->assertSame('loop', $pick->filter('h3')->text());
        $this->assertStringContainsString('It is the only route left on your shortlist.', $pick->text());
        $this->assertCount(0, $pick->filter('form'), 'There is nothing left to keep looking at');
        $this->assertSame('discover', $crawler->filter('[data-route-picker]')->attr('data-mode'));
        $this->assertCount(0, $crawler->filter('[data-route-picker-card]'));
    }

    /**
     * @param array{string, RoutePickerDecision} ...$decisions
     */
    private function saveSessionWithDecisions(array ...$decisions): void
    {
        $session = RoutePickerSession::empty(SerializableDateTime::fromString('2023-10-18'))->withCriteria(RoutePickerCriteria::create(
            activityType: ActivityType::RIDE,
            distance: Kilometer::from(50),
            elevation: null,
            movingTimeInSeconds: null,
        ));
        foreach ($decisions as [$activityId, $decision]) {
            $session = $session->decide(ActivityId::fromUnprefixed($activityId), $decision);
        }

        $this->getContainer()->get(RoutePickerSessionRepository::class)->save($session);
    }

    /**
     * @param list<int> $cells
     */
    private function addActivity(string $activityId, array $cells, string $startDate, float $distance): void
    {
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed($activityId))
                ->withName($activityId)
                ->withStartDateTime(SerializableDateTime::fromString($startDate.' 10:00:00'))
                ->withDistance(Kilometer::from($distance))
                ->withPolyline(self::POLYLINE)
                ->build(),
            []
        ));
        $this->getContainer()->get(ActivityRouteSignatureRepository::class)->add(
            ActivityRouteSignatureBuilder::fromDefaults()
                ->withActivityId(ActivityId::fromUnprefixed($activityId))
                ->withCells(RouteCells::fromArray($cells))
                ->build()
        );
    }
}
