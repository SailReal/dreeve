<?php

declare(strict_types=1);

namespace App\Controller\Admin\RoutePicker;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityId;
use App\Domain\Activity\ActivityIds;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityType;
use App\Domain\Activity\ActivityTypeRepository;
use App\Domain\Activity\Route\Picker\FindRouteCandidates\FindRouteCandidates;
use App\Domain\Activity\Route\Picker\ResetRoutePicker\ResetRoutePicker;
use App\Domain\Activity\Route\Picker\RouteCandidate;
use App\Domain\Activity\Route\Picker\RouteCandidateRanker;
use App\Domain\Activity\Route\Picker\RouteCandidates;
use App\Domain\Activity\Route\Picker\RoutePickerCriteria;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Domain\Activity\Route\Picker\RoutePickerSessionRepository;
use App\Domain\Activity\Route\Picker\SaveRoutePickerCriteria\SaveRoutePickerCriteria;
use App\Domain\Activity\Route\Picker\SwipeRouteCandidate\SwipeRouteCandidate;
use App\Domain\Activity\Route\Picker\UndoRouteCandidateSwipe\UndoRouteCandidateSwipe;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\CQRS\Query\Bus\QueryBus;
use App\Infrastructure\Http\Response\HtmlResponse;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Time\Clock\Clock;
use App\Infrastructure\ValueObject\Geography\EncodedPolyline;
use App\Infrastructure\ValueObject\Geography\Polyline;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
final readonly class RoutePickerRequestHandler
{
    public const int MAX_NUMBER_OF_CARDS = 50;

    public function __construct(
        private Environment $twig,
        private QueryBus $queryBus,
        private RoutePickerSessionRepository $routePickerSessionRepository,
        private RouteCandidateRanker $routeCandidateRanker,
        private ActivityRepository $activityRepository,
        private ActivityTypeRepository $activityTypeRepository,
        private SettingsRepository $settingsRepository,
        private Clock $clock,
    ) {
    }

    #[Route(path: '/admin/route-picker', name: 'admin_route_picker', methods: ['GET'], priority: 10)]
    public function handle(Request $request): HtmlResponse
    {
        $today = $this->clock->now()->startOfDay();
        $day = $today->addDays(1);
        try {
            $requestedDay = RoutePickerSession::parseDay((string) $request->query->get('day', ''));
            if ($requestedDay->isAfterOrOn($today)) {
                $day = $requestedDay;
            }
        } catch (\InvalidArgumentException) {
        }

        $session = $this->routePickerSessionRepository->find($day);
        $criteria = $session->getCriteria();

        $deck = RouteCandidates::empty();
        $shortlist = RouteCandidates::empty();
        $pick = null;
        $isReconsidering = false;
        $isOnlyOneLeft = false;
        if ($criteria instanceof RoutePickerCriteria) {
            $candidates = $this->queryBus->ask(new FindRouteCandidates($criteria->getActivityType()))->getRouteCandidates();

            $deck = $this->routeCandidateRanker->rank($candidates, $criteria)
                ->filter(static fn (RouteCandidate $candidate): bool => !$session->hasDecidedOn($candidate->getKey()))
                ->slice(0, self::MAX_NUMBER_OF_CARDS);
            $shortlist = RouteCandidates::fromArray(array_values(array_filter(array_map(
                $candidates->findByKey(...),
                $session->getLikes(),
            ))));
            $superLike = $session->getSuperLike();
            $pick = $superLike instanceof ActivityId ? $candidates->findByKey($superLike) : null;

            // Every matching route has been swiped: swipe the shortlist again until there's
            // a super like or a single route left.
            if ($deck->isEmpty() && null === $pick) {
                if (1 === $shortlist->count()) {
                    $pick = $shortlist->getFirst();
                    $isOnlyOneLeft = true;
                } elseif ($shortlist->count() > 1) {
                    $deck = RouteCandidates::fromArray(array_values(array_filter(array_map(
                        $candidates->findByKey(...),
                        $session->getLikesToReconsider(),
                    ))));
                    $isReconsidering = !$deck->isEmpty();
                }
            }
        }

        $activities = $this->activityRepository->findByIds(ActivityIds::fromArray(array_map(
            static fn (RouteCandidate $candidate): ActivityId => $candidate->getMostRecentActivityId(),
            [...$deck->toArray(), ...$shortlist->toArray(), ...array_filter([$pick])],
        )));
        $routes = [];
        foreach ($activities as $activity) {
            $routes[(string) $activity->getId()] = $this->simplifiedRouteFor($activity);
        }

        $unitSystem = $this->settingsRepository->appearance()->getUnitSystem();
        $formCriteria = $criteria ?? $this->routePickerSessionRepository->findMostRecentCriteria();
        $distance = $formCriteria?->getDistance();
        $elevation = $formCriteria?->getElevation();
        $movingTimeInMinutes = intdiv($formCriteria?->getMovingTimeInSeconds() ?? 0, 60);

        return new HtmlResponse($this->twig->render('html/admin/page/route-picker/route-picker.html.twig', [
            'session' => $session,
            'today' => $today,
            'hasCriteria' => $criteria instanceof RoutePickerCriteria,
            'deck' => $deck,
            'shortlist' => $shortlist,
            'pick' => $pick,
            'isOnlyOneLeft' => $isOnlyOneLeft,
            'isReconsidering' => $isReconsidering,
            'routes' => $routes,
            'activityTypes' => $this->activityTypeRepository->findAll()->toArray() ?: [ActivityType::RIDE],
            'unitSystem' => $unitSystem,
            'form' => [
                'activityType' => $formCriteria?->getActivityType() ?? ActivityType::RIDE,
                'distance' => $distance instanceof Kilometer ? round($distance->toUnitSystem($unitSystem)->toFloat(), 1) : null,
                'elevation' => $elevation instanceof Meter ? $elevation->toUnitSystem($unitSystem)->toInt() : null,
                'movingTimeHours' => $movingTimeInMinutes > 0 ? intdiv($movingTimeInMinutes, 60) : null,
                'movingTimeMinutes' => $movingTimeInMinutes > 0 ? $movingTimeInMinutes % 60 : null,
                'tolerance' => $formCriteria?->getToleranceInPercent() ?? RoutePickerCriteria::DEFAULT_TOLERANCE_IN_PERCENT,
            ],
            'commands' => [
                'saveCriteria' => SaveRoutePickerCriteria::getCommandName(),
                'swipe' => SwipeRouteCandidate::getCommandName(),
                'reset' => ResetRoutePicker::getCommandName(),
                'undo' => UndoRouteCandidateSwipe::getCommandName(),
            ],
            'decisions' => [
                'like' => RoutePickerDecision::LIKE->value,
                'superLike' => RoutePickerDecision::SUPER_LIKE->value,
                'nope' => RoutePickerDecision::NOPE->value,
            ],
        ]));
    }

    /**
     * @return list<array{float, float}>
     */
    private function simplifiedRouteFor(Activity $activity): array
    {
        $encodedPolyline = $activity->getEncodedPolyline();
        if (!$encodedPolyline instanceof EncodedPolyline) {
            return [];
        }

        return Polyline::fromEncodedPolyline($encodedPolyline)
            ->simplify(0.0002)
            ->getLatLngCoordinates();
    }
}
