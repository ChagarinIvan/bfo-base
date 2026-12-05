<?php

declare(strict_types=1);

namespace App\Application\Handler\Event;

use App\Application\Service\Event\FillMissingPersonBirthYears;
use App\Application\Service\Event\FillMissingPersonBirthYearsService;
use App\Domain\Event\Event\EventIdentified;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

final readonly class FillMissingPersonBirthYearsHandler implements ShouldQueueAfterCommit
{
    public function __construct(private FillMissingPersonBirthYearsService $service)
    {
    }

    public function handle(EventIdentified $event): void
    {
        $this->service->execute(new FillMissingPersonBirthYears($event->eventId, $event->processingToken, $event->impression));
    }
}
