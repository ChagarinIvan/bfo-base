<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Domain\Rank\Rank;
use Carbon\Carbon;
use function array_filter;
use function array_map;
use function array_values;
use function count;
use function max;
use function min;
use function usort;

final class RankCalculator
{
    private const int MAX_JUNIOR_AGE = 18;

    /** @param list<RankFact> $rankFacts */
    public function calculate(array $rankFacts, Person $person, Carbon $on): PersonRankState
    {
        $facts = $this->calculationFacts($rankFacts, $person->birthday);
        [$history, $next] = $this->buildHistory($facts, $person->id, $on);

        return new PersonRankState(
            current: $this->currentRank($history, $on),
            history: $history,
            nextActivationOn: $next,
        );
    }

    /** @param list<RankFact> $rankFacts
     * @return list<RankFact>
     */
    private function calculationFacts(array $rankFacts, ?Carbon $birthday): array
    {
        $facts = array_values(array_filter(
            array: $this->addJuniorThirdRankFacts($rankFacts, $birthday),
            callback: fn (RankFact $fact): bool => $this->isEligibleForCalculation($fact, $birthday),
        ));

        return $this->sortFactsByAchievement($facts);
    }

    private function isEligibleForCalculation(RankFact $fact, ?Carbon $birthday): bool
    {
        return $fact->rank !== Rank::WithoutRank
            && ($fact->manualRankId !== null || !$fact->rank->isJunior() || $this->isJuniorOnAchievementDate($birthday, $fact->achievedOn));
    }

    private function isJuniorOnAchievementDate(?Carbon $birthday, Carbon $achievedOn): bool
    {
        return $birthday instanceof Carbon
            && $achievedOn->year - $birthday->year <= self::MAX_JUNIOR_AGE;
    }

    /**
     * @param list<RankFact> $facts
     * @return list<RankFact>
     */
    private function sortFactsByAchievement(array $facts): array
    {
        usort($facts, static fn (RankFact $left, RankFact $right): int => $left->achievedOn <=> $right->achievedOn ?: (($left->manualRankId !== null) <=> ($right->manualRankId !== null)) ?: $left->protocolLineId <=> $right->protocolLineId ?: $left->manualRankId <=> $right->manualRankId);

        return $facts;
    }

    /**
     * @param list<RankFact> $facts
     * @return array{list<PersonRankHistory>, Carbon|null}
     */
    private function buildHistory(array $facts, ?int $personId, Carbon $on): array
    {
        $history = [];
        $next = null;
        $first = [];
        $repeatFrom = [];

        foreach ($facts as $fact) {
            $key = $fact->rank->value;
            $repeat = isset($repeatFrom[$key]) && $fact->achievedOn >= $repeatFrom[$key];
            $previouslyActivated = isset($first[$key]) && $first[$key] <= $fact->achievedOn;
            $changeType = $this->changeType($fact, $history, $previouslyActivated);
            $activation = $fact->activatedOn;

            if ($activation === null && $fact->rank->usesDelayedActivation()) {
                $due = $fact->delayedActivation ? $fact->achievedOn->copy()->addMonthNoOverflow() : $fact->achievedOn;
                $activation = min($first[$key] ?? $due, $due);
            } elseif ($activation === null && $repeat) {
                $activation = $fact->achievedOn;
            }

            $start = $fact->achievedOn;
            if ($activation !== null) {
                $first[$key] = min($first[$key] ?? $activation, $activation);
                // A confirmation cannot unlock another result of the same rank on the same event day.
                $eligible = max($fact->achievedOn->copy()->addDay(), $activation);
                $repeatFrom[$key] = min($repeatFrom[$key] ?? $eligible, $eligible);
                $start = $repeat ? $fact->achievedOn : max($fact->achievedOn, $activation);
                if ($start > $on) {
                    $next = min($next ?? $start, $start);
                    if ($fact->activatedOn === null) {
                        $activation = null;
                        $start = $fact->achievedOn;
                    }
                }
            }

            $history = $this->appendHistoryFact($history, $fact, $personId, $activation, $start, $changeType);
        }

        return [$history, $next];
    }

    /**
     * @param list<PersonRankHistory> $history
     * @return list<PersonRankHistory>
     */
    private function appendHistoryFact(array $history, RankFact $fact, ?int $personId, ?Carbon $activatedOn, Carbon $startedOn, RankChangeType $changeType): array
    {
        $finishedOn = $activatedOn instanceof Carbon ? $startedOn->copy()->addYears(2) : null;
        $strongerRank = $this->strongerRankActiveOn($history, $fact, $startedOn);

        if ($strongerRank instanceof PersonRankHistory) {
            $startedOn = $strongerRank->finished_on;
        }

        if ($activatedOn instanceof Carbon) {
            $history = $this->endLowerRankPeriods($history, $fact, $startedOn, $personId);
        }

        [$history, $finishedOn] = $this->extendActivePeriods($history, $fact, $startedOn, $finishedOn, $personId);

        $history[] = PersonRankHistory::fromValues(
            personId: $personId,
            protocolLineId: $fact->protocolLineId,
            distanceId: $fact->distanceId,
            eventId: $fact->eventId,
            competitionId: $fact->competitionId,
            rank: $fact->rank,
            changeType: $changeType,
            achievedOn: $fact->achievedOn,
            activatedOn: $activatedOn,
            startedOn: $startedOn,
            finishedOn: $finishedOn,
            manualRankId: $fact->manualRankId,
        );

        return $history;
    }

    /** @param list<PersonRankHistory> $history */
    private function changeType(RankFact $fact, array $history, bool $previouslyActivated): RankChangeType
    {
        $activeRank = Rank::WithoutRank;
        foreach ($history as $entry) {
            if ($entry->rank->value > $activeRank->value && $this->isActiveOn($entry, $fact->achievedOn)) {
                $activeRank = $entry->rank;
            }
        }

        return match (true) {
            $activeRank->value > $fact->rank->value => RankChangeType::LowerQualification,
            $activeRank === $fact->rank => RankChangeType::Extension,
            !$previouslyActivated => RankChangeType::NewPromotion,
            $activeRank === Rank::WithoutRank => RankChangeType::Completion,
            default => RankChangeType::ReactivatedPromotion,
        };
    }

    /** @param list<PersonRankHistory> $history */
    private function strongerRankActiveOn(array $history, RankFact $fact, Carbon $on): ?PersonRankHistory
    {
        $strongerRank = null;
        foreach ($history as $entry) {
            if ($entry->rank->value <= $fact->rank->value || !$this->isActiveOn($entry, $on)) {
                continue;
            }

            if ($strongerRank === null || $entry->finished_on > $strongerRank->finished_on) {
                $strongerRank = $entry;
            }
        }

        return $strongerRank;
    }

    /** @param list<PersonRankHistory> $history */
    private function currentRank(array $history, Carbon $on): PersonRank
    {
        $active = array_values(array_filter($history, fn (PersonRankHistory $entry): bool => $this->isActiveOn($entry, $on)));
        $sorted = $this->sortActiveHistory($active);
        $current = $sorted[0] ?? null;

        return new PersonRank(
            rank: $current->rank ?? Rank::WithoutRank,
            startedOn: $current?->started_on,
            activatedOn: $current === null ? null : PersonRankHistory::firstActivations($history)[$current->rank->value],
            finishedOn: $current?->finished_on,
        );
    }

    private function isActiveOn(PersonRankHistory $history, Carbon $on): bool
    {
        return $history->activated_on !== null
            && $history->started_on <= $on
            && ($history->finished_on === null || $history->finished_on >= $on);
    }

    /**
     * @param list<PersonRankHistory> $history
     * @return list<PersonRankHistory>
     */
    private function sortActiveHistory(array $history): array
    {
        usort($history, static fn (PersonRankHistory $left, PersonRankHistory $right): int => $right->rank->value <=> $left->rank->value
            ?: $right->started_on <=> $left->started_on
            ?: $right->protocol_line_id <=> $left->protocol_line_id
            ?: $right->manual_rank_id <=> $left->manual_rank_id);

        return $history;
    }

    /**
     * A repeated qualification prolongs the still-active period created by a
     * previous qualification of the same rank. Both qualifications share
     * the latest finish date. Rows from the same event are excluded.
     *
     * @param list<PersonRankHistory> $history
     * @return array{list<PersonRankHistory>, Carbon|null}
     */
    private function extendActivePeriods(array $history, RankFact $achievement, Carbon $startedOn, ?Carbon $finishedOn, ?int $personId): array
    {
        if (!$finishedOn instanceof Carbon) {
            return [$history, null];
        }

        $matchingEntries = [];
        foreach ($history as $index => $entry) {
            if ($this->shouldExtendPeriod($entry, $achievement, $startedOn)) {
                $matchingEntries[$index] = $entry;
                $finishedOn = max($finishedOn, $entry->finished_on ?? $finishedOn);
            }
        }

        foreach ($matchingEntries as $index => $entry) {
            $history[$index] = PersonRankHistory::fromValues(
                personId: $personId,
                protocolLineId: $entry->protocol_line_id,
                distanceId: $entry->distance_id,
                eventId: $entry->event_id,
                competitionId: $entry->competition_id,
                rank: $entry->rank,
                changeType: $entry->change_type,
                achievedOn: $entry->achieved_on,
                activatedOn: $entry->activated_on,
                startedOn: $entry->started_on,
                finishedOn: $finishedOn,
                manualRankId: $entry->manual_rank_id,
            );
        }

        return [$history, $finishedOn];
    }

    /**
     * A promotion supersedes every still-active lower rank on its effective
     * date. The lower qualification remains in history but cannot overlap the
     * stronger rank period.
     *
     * @param list<PersonRankHistory> $history
     * @return list<PersonRankHistory>
     */
    private function endLowerRankPeriods(array $history, RankFact $achievement, Carbon $startedOn, ?int $personId): array
    {
        return array_map(
            static function (PersonRankHistory $entry) use ($achievement, $startedOn, $personId): PersonRankHistory {
                if (
                    $entry->rank->value >= $achievement->rank->value
                    || $entry->activated_on === null
                    || $entry->started_on > $startedOn
                    || $entry->finished_on === null
                    || $entry->finished_on <= $startedOn
                ) {
                    return $entry;
                }

                return PersonRankHistory::fromValues(
                    personId: $personId,
                    protocolLineId: $entry->protocol_line_id,
                    distanceId: $entry->distance_id,
                    eventId: $entry->event_id,
                    competitionId: $entry->competition_id,
                    rank: $entry->rank,
                    changeType: $entry->change_type,
                    achievedOn: $entry->achieved_on,
                    activatedOn: $entry->activated_on,
                    startedOn: $entry->started_on,
                    finishedOn: $startedOn,
                    manualRankId: $entry->manual_rank_id,
                );
            },
            $history,
        );
    }

    private function shouldExtendPeriod(PersonRankHistory $history, RankFact $fact, Carbon $startedOn): bool
    {
        return $history->rank === $fact->rank
            && ($history->event_id === null || $fact->eventId === null || $history->event_id !== $fact->eventId)
            && $history->started_on <= $startedOn
            && $history->finished_on !== null
            && $history->finished_on > $startedOn;
    }

    /**
     * @param list<RankFact> $facts
     * @return list<RankFact>
     */
    private function addJuniorThirdRankFacts(array $facts, ?Carbon $birthday): array
    {
        if (!$birthday instanceof Carbon) {
            return $facts;
        }

        $eligible = [];
        foreach ($facts as $fact) {
            if ($fact->manualRankId !== null || !$this->isJuniorOnAchievementDate($birthday, $fact->achievedOn)) {
                continue;
            }
            $eligible[$fact->achievedOn->year][] = $fact;
        }

        foreach ($eligible as $yearAchievements) {
            $yearAchievements = $this->sortFactsByAchievement($yearAchievements);

            if (count($yearAchievements) < 3 || array_filter($yearAchievements, static fn (RankFact $item): bool => $item->rank === Rank::JuniorThirdRank) !== []) {
                continue;
            }

            $source = $yearAchievements[2];

            $facts[] = new RankFact(
                protocolLineId: $source->protocolLineId,
                distanceId: $source->distanceId,
                eventId: $source->eventId,
                competitionId: $source->competitionId,
                rank: Rank::JuniorThirdRank,
                achievedOn: $source->achievedOn,
                activatedOn: $source->achievedOn,
            );
        }

        return $facts;
    }
}
