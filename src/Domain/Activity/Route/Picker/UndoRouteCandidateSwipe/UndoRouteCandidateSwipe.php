<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\UndoRouteCandidateSwipe;

use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

#[SuppressesFlashMessage]
final readonly class UndoRouteCandidateSwipe extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    private function __construct(
        private SerializableDateTime $day,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        try {
            return new self(RoutePickerSession::parseDay($input->string('day') ?? ''));
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "day" must be a date formatted as YYYY-MM-DD.');
        }
    }

    public function getDay(): SerializableDateTime
    {
        return $this->day;
    }
}
