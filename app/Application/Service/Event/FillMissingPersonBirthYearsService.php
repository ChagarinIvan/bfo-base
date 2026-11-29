<?php

declare(strict_types=1);

namespace App\Application\Service\Event;

use App\Application\Service\Event\Exception\EventNotFound;
use App\Domain\Auth\Impression;
use App\Domain\Event\EventRepository;
use App\Domain\Person\EventPersonBirthYearUpdater;
use App\Domain\Shared\Clock;
use App\Domain\Shared\TransactionManager;

final readonly class FillMissingPersonBirthYearsService
{
    public function __construct(
        private EventRepository $events,
        private EventPersonBirthYearUpdater $updater,
        private TransactionManager $transactional,
        private Clock $clock,
    ) {
    }

    public function execute(FillMissingPersonBirthYears $command): void
    {
        $this->transactional->run(function () use ($command): void {
            $event = $this->events->lockById($command->eventId) ?? throw new EventNotFound();
            $impression = new Impression($this->clock->now(), $command->impression->by);
            $event->fillBirthYears($command->processingToken, $this->updater, $impression);
            $this->events->update($event);
        });
    }
}
