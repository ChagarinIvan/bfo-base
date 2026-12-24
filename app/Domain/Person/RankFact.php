<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Domain\Rank\Rank;
use Carbon\Carbon;

/** Зачётный результат из протокола или ручное выполнение разряда. */
final readonly class RankFact
{
    public static function fromManualRank(string $manualRankId, Rank $rank, Carbon $achievedOn, Carbon $activatedOn): self
    {
        return new self(
            protocolLineId: null,
            distanceId: null,
            eventId: null,
            competitionId: null,
            rank: $rank,
            achievedOn: $achievedOn,
            activatedOn: $activatedOn,
            manualRankId: $manualRankId,
        );
    }

    public function __construct(
        public ?int $protocolLineId,
        public ?int $distanceId,
        public ?int $eventId,
        public ?int $competitionId,
        public Rank $rank,
        public Carbon $achievedOn,
        public ?Carbon $activatedOn,
        public bool $delayedActivation = false,
        public ?string $manualRankId = null,
    ) {
    }
}
