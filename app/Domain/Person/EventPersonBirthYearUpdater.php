<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Domain\Auth\Impression;
use App\Domain\Event\Event;

interface EventPersonBirthYearUpdater
{
    public function update(Event $event, Impression $impression): void;
}
