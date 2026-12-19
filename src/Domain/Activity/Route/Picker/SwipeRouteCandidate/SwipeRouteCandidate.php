<?php

declare(strict_types=1);

namespace App\Domain\Activity\Route\Picker\SwipeRouteCandidate;

use App\Domain\Activity\ActivityId;
use App\Domain\Activity\Route\Picker\RoutePickerDecision;
use App\Domain\Activity\Route\Picker\RoutePickerSession;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\CQRS\Command\Deserialize\DeserializableCommand;
use App\Infrastructure\CQRS\Command\Deserialize\ProvidesCommandName;
use App\Infrastructure\CQRS\Command\DomainCommand;
use App\Infrastructure\CQRS\Command\SuppressesFlashMessage;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

#[SuppressesFlashMessage]
final readonly class SwipeRouteCandidate extends DomainCommand implements DeserializableCommand
{
    use ProvidesCommandName;

    /**
     * A null decision takes back an earlier one.
     */
    private function __construct(
        private SerializableDateTime $day,
        private ActivityId $candidateKey,
        private ?RoutePickerDecision $decision,
    ) {
    }

    public static function fromPayload(Input $input): self
    {
        try {
            $day = RoutePickerSession::parseDay($input->string('day') ?? '');
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "day" must be a date formatted as YYYY-MM-DD.');
        }

        try {
            $candidateKey = ActivityId::fromString($input->string('candidateKey') ?? '');
        } catch (\InvalidArgumentException) {
            throw CouldNotDeserializeCommand::invalidPayload('The "candidateKey" must be a valid activity id.');
        }

        $decision = null;
        if ($input->has('decision')) {
            $decision = RoutePickerDecision::tryFrom($input->string('decision') ?? '')
                ?? throw CouldNotDeserializeCommand::invalidPayload('The "decision" must be one of like, superLike or nope.');
        }

        return new self(
            day: $day,
            candidateKey: $candidateKey,
            decision: $decision,
        );
    }

    public function getDay(): SerializableDateTime
    {
        return $this->day;
    }

    public function getCandidateKey(): ActivityId
    {
        return $this->candidateKey;
    }

    public function getDecision(): ?RoutePickerDecision
    {
        return $this->decision;
    }
}
