<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Domain\Auth\Impression;
use App\Domain\Event\Event;
use App\Domain\ProtocolLine\ProtocolLineOperations;
use App\Domain\Shared\Criteria;
use App\Domain\Shared\TransactionManager;
use function array_keys;

final readonly class StandardEventPersonBirthYearUpdater implements EventPersonBirthYearUpdater
{
    public function __construct(
        private ProtocolLineOperations $protocolLines,
        private PersonRepository $persons,
        private TransactionManager $transactional,
    ) {
    }

    public function update(Event $event, Impression $impression): void
    {
        // Roll back card writes before Event records a failure for this stage.
        $this->transactional->run(function () use ($event, $impression): void {
            $birthYears = $this->protocolLines->birthYearsByEvent($event);
            if ($birthYears === []) {
                return;
            }

            $persons = $this->persons->lockByCriteria(new Criteria([
                'ids' => array_keys($birthYears),
                'birthdayMissing' => true,
            ]));

            foreach ($persons as $person) {
                if ($person->fillMissingBirthYear($birthYears[$person->id], $impression)) {
                    $this->persons->update($person);
                }
            }
        });
    }
}
