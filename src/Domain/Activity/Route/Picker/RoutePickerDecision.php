<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker;

enum RoutePickerDecision: string
{
    case LIKE = 'like';
    case SUPER_LIKE = 'superLike';
    case NOPE = 'nope';
}
