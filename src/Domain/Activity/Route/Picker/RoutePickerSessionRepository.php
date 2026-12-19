<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

use App\Infrastructure\ValueObject\Time\SerializableDateTime;

interface RoutePickerSessionRepository
{
    public function find(SerializableDateTime $day): RoutePickerSession;

    /**
     * Also forgets sessions for days that have passed.
     */
    public function save(RoutePickerSession $session): void;

    /**
     * The criteria used most recently, to prefill the form for a new day.
     */
    public function findMostRecentCriteria(): ?RoutePickerCriteria;
}
