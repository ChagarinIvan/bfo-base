<?php

declare(strict_types=1);

namespace App\Application\Service\Person\PersonRankHistory;

use App\Application\Dto\Person\PersonAssembler;
use App\Application\Dto\Person\ViewPersonRankHistoryDto;
use App\Domain\Person\Person;
use App\Domain\Person\PersonRankHistory;
use App\Domain\Person\PersonRepository;

final readonly class ListPersonRankHistoryService
{
    public function __construct(
        private PersonRepository $persons,
        private PersonAssembler $assembler,
    ) {
    }

    /** @return list<ViewPersonRankHistoryDto> */
    public function execute(ListPersonRankHistory $command): array
    {
        $person = $this->persons->byId($command->personId());

        if (!$person instanceof Person) {
            return [];
        }

        $history = $person->rankHistories;
        $dates = PersonRankHistory::firstActivations($history);

        return $history
            ->map(fn (PersonRankHistory $row): ViewPersonRankHistoryDto => $this->assembler->toViewPersonRankHistoryDto(
                $row,
                $row->activated_on === null ? null : $dates[$row->rank->value],
            ))
            ->all()
        ;
    }
}
