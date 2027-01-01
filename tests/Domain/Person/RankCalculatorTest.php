<?php

declare(strict_types=1);

namespace Tests\Domain\Person;

use App\Domain\Person\Person;
use App\Domain\Person\PersonRankHistory;
use App\Domain\Person\PersonRankState;
use App\Domain\Person\RankCalculator;
use App\Domain\Person\RankChangeType;
use App\Domain\Person\RankFact;
use App\Domain\Rank\Rank;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use function array_map;
use function array_reverse;

final class RankCalculatorTest extends TestCase
{
    #[Test]
    public function it_projects_current_rank_and_preserves_protocol_history(): void
    {
        $calculator = new RankCalculator();

        $result = $calculator->calculate([
            new RankFact(10, 20, 30, 40, Rank::FirstRank, Carbon::parse('2026-01-01'), Carbon::parse('2026-01-01')),
            new RankFact(11, 21, 31, 41, Rank::FirstRank, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-01')),
        ], $this->person(null), Carbon::parse('2026-07-01'));

        $this->assertSame(Rank::FirstRank, $result->current->rank);
        $this->assertCount(2, $result->history);
        $this->assertSame(RankChangeType::Extension, $result->history[1]->change_type);
        $this->assertSame('2028-03-01', $result->history[0]->finished_on?->format('Y-m-d'));
        $this->assertSame('2028-03-01', $result->history[1]->finished_on?->format('Y-m-d'));
    }

    #[Test]
    public function it_does_not_activate_a_rank_that_requires_confirmation(): void
    {
        $result = new RankCalculator()->calculate([
            new RankFact(10, 20, 30, 40, Rank::MasterOfSport, Carbon::parse('2026-01-01'), null),
        ], $this->person(null), Carbon::parse('2026-07-01'));

        $this->assertSame(Rank::WithoutRank, $result->current->rank);
        $this->assertNotInstanceOf(Carbon::class, $result->history[0]->activated_on);
    }

    #[Test]
    public function it_awards_junior_third_rank_after_three_qualifying_starts(): void
    {
        $starts = [];
        foreach ([1, 2, 3] as $index => $day) {
            $starts[] = new RankFact(
                20 + $index,
                30 + $index,
                40 + $index,
                50 + $index,
                Rank::WithoutRank,
                Carbon::create(2026, 2, $day),
                null,
            );
        }

        $person = $this->person('2010-05-01');
        $result = new RankCalculator()->calculate($starts, $person, Carbon::parse('2026-07-01'));

        $this->assertSame(Rank::JuniorThirdRank, $result->current->rank);
        $this->assertSame(RankChangeType::NewPromotion, $result->history[0]->change_type);
    }

    #[Test]
    public function it_returns_without_rank_when_there_are_no_qualifying_achievements(): void
    {
        $result = $this->calculate([]);

        $this->assertSame(Rank::WithoutRank, $result->current->rank);
        $this->assertSame([], $result->history);
    }

    #[Test]
    public function it_activates_ordinary_ranks_on_the_event_date(): void
    {
        $result = $this->calculate([$this->achievement(Rank::SecondRank, '2026-01-10')]);

        $this->assertSame(Rank::SecondRank, $result->current->rank);
        $this->assertSame('2026-01-10', $result->current->activatedOn?->format('Y-m-d'));
        $this->assertSame('2028-01-10', $result->current->finishedOn?->format('Y-m-d'));
        $this->assertSame(RankChangeType::NewPromotion, $result->history[0]->change_type);
    }

    #[Test]
    public function it_automatically_extends_a_confirmed_first_rank_on_repeat(): void
    {
        $result = $this->calculate([
            $this->achievement(Rank::FirstRank, '2025-01-10', 1, '2025-02-01'),
            $this->achievement(Rank::FirstRank, '2026-01-10', 2),
        ]);

        $this->assertSame(Rank::FirstRank, $result->current->rank);
        $this->assertSame('2025-02-01', $result->history[0]->activated_on?->format('Y-m-d'));
        $this->assertSame('2028-01-10', $result->history[0]->finished_on?->format('Y-m-d'));
        $this->assertSame('2026-01-10', $result->history[1]->activated_on?->format('Y-m-d'));
        $this->assertSame('2028-01-10', $result->history[1]->finished_on?->format('Y-m-d'));
    }

    #[Test]
    public function it_resumes_first_rank_after_expiry_without_backdating_unconfirmed_results(): void
    {
        $result = $this->calculate([
            $this->achievement(Rank::FirstRank, '2026-01-10', 6),
            $this->achievement(Rank::FirstRank, '2021-12-01', 1),
            $this->achievement(Rank::FirstRank, '2022-01-10', 2, '2022-02-01'),
            $this->achievement(Rank::FirstRank, '2022-01-10', 3),
            $this->achievement(Rank::FirstRank, '2022-01-20', 4),
            $this->achievement(Rank::CandidateMaster, '2025-01-01', 5),
        ]);

        foreach ([0, 2, 3, 4] as $index) {
            $this->assertNull($result->history[$index]->activated_on);
        }
        $this->assertSame('2024-02-01', $result->history[1]->finished_on?->toDateString());
        $this->assertSame('2022-02-01', $result->current->activatedOn?->toDateString());
        $this->assertSame('2028-01-10', $result->current->finishedOn?->toDateString());
    }

    #[Test]
    public function it_honours_a_manual_first_rank_but_never_overwrites_an_explicit_date(): void
    {
        $result = $this->calculate([
            RankFact::fromManualRank('manual', Rank::FirstRank, Carbon::parse('2021-01-01'), Carbon::parse('2021-01-10')),
            $this->achievement(Rank::FirstRank, '2025-01-10', 1),
            $this->achievement(Rank::FirstRank, '2026-01-10', 2, '2026-03-01'),
        ]);

        $this->assertSame('2025-01-10', $result->history[1]->activated_on?->toDateString());
        $this->assertSame('2026-03-01', $result->history[2]->activated_on?->toDateString());
        $this->assertSame('2021-01-10', $result->current->activatedOn?->toDateString());
        $this->assertSame('2028-01-10', $result->current->finishedOn?->toDateString());
    }

    #[Test]
    public function it_keeps_the_first_master_activation_across_a_gap(): void
    {
        $result = new RankCalculator()->calculate([
            $this->achievement(Rank::MasterOfSport, '2022-07-30', 1, '2022-12-30'),
            $this->achievement(Rank::MasterOfSport, '2025-09-06', 2, '2025-09-06'),
            $this->achievement(Rank::MasterOfSport, '2026-08-22', 3, '2026-08-22'),
            $this->achievement(Rank::MasterOfSport, '2026-08-23', 4, '2026-08-23'),
        ], $this->person(null), Carbon::parse('2026-12-25'));

        $this->assertSame('2022-12-30', $result->current->activatedOn?->toDateString());
        $this->assertSame('2024-12-30', $result->history[0]->finished_on?->toDateString());
        $this->assertSame('2026-08-23', $result->history[3]->activated_on?->toDateString());
        $this->assertSame('2028-08-23', $result->current->finishedOn?->toDateString());
    }

    #[Test]
    public function delayed_ranks_wait_only_until_the_first_due_date(): void
    {
        foreach (Rank::cases() as $rank) {
            if (!$rank->usesDelayedActivation()) {
                continue;
            }

            $facts = [
                new RankFact(1, 1, 1, 1, $rank, Carbon::parse('2026-01-31'), null, true),
                new RankFact(2, 2, 2, 2, $rank, Carbon::parse('2026-02-10'), null, true),
                new RankFact(3, 3, 3, 3, $rank, Carbon::parse('2026-03-01'), null, true),
            ];
            $person = $this->person('2011-01-01');
            $calculator = new RankCalculator();
            $waiting = $calculator->calculate($facts, $person, Carbon::parse('2026-02-27'));
            $this->assertSame(Rank::WithoutRank, $waiting->current->rank);
            $this->assertSame('2026-02-28', $waiting->nextActivationOn?->toDateString());
            $result = $calculator->calculate($facts, $person, Carbon::parse('2026-03-01'));
            $this->assertSame('2026-02-28', $result->current->activatedOn?->toDateString());
            $this->assertSame('2026-02-28', $result->history[1]->activated_on?->toDateString());
            $this->assertSame('2028-03-01', $result->current->finishedOn?->toDateString());
            $this->assertNull($result->nextActivationOn);
        }
    }

    #[Test]
    public function it_activates_first_rank_only_from_an_explicit_date(): void
    {
        $pending = $this->calculate([$this->achievement(Rank::FirstRank, '2026-01-10')]);
        $activated = $this->calculate([$this->achievement(Rank::FirstRank, '2026-01-10', activatedOn: '2026-02-01')]);

        $this->assertSame(Rank::WithoutRank, $pending->current->rank);
        $this->assertNull($pending->history[0]->activated_on);
        $this->assertSame(Rank::FirstRank, $activated->current->rank);
        $this->assertSame('2026-02-01', $activated->current->startedOn?->format('Y-m-d'));
    }

    #[Test]
    public function it_keeps_confirmation_required_rank_in_history_until_manual_activation(): void
    {
        $result = $this->calculate([$this->achievement(Rank::MasterOfSport, '2026-01-10')]);

        $this->assertSame(Rank::WithoutRank, $result->current->rank);
        $this->assertNotInstanceOf(Carbon::class, $result->history[0]->activated_on);
        $this->assertSame(RankChangeType::NewPromotion, $result->history[0]->change_type);
    }

    #[Test]
    public function it_uses_the_manual_activation_date_as_the_start_of_rank_period(): void
    {
        $result = $this->calculate([
            $this->achievement(Rank::CandidateMaster, '2026-01-10', activatedOn: '2026-02-01'),
        ]);

        $this->assertSame(Rank::CandidateMaster, $result->current->rank);
        $this->assertSame('2026-02-01', $result->current->startedOn?->format('Y-m-d'));
        $this->assertSame('2028-02-01', $result->current->finishedOn?->format('Y-m-d'));
    }

    #[Test]
    public function it_extends_and_promotes_completed_ranks(): void
    {
        $result = $this->calculate([
            $this->achievement(Rank::ThirdRank, '2025-01-10', 1),
            $this->achievement(Rank::ThirdRank, '2026-01-10', 2),
            $this->achievement(Rank::SecondRank, '2026-02-10', 3),
        ]);

        $this->assertSame(['new_promotion', 'extension', 'new_promotion'], array_map(
            static fn (PersonRankHistory $history): string => $history->change_type->value,
            $result->history,
        ));
        $this->assertSame(Rank::SecondRank, $result->current->rank);
    }

    #[Test]
    public function it_records_a_lower_achievement_during_a_higher_rank_as_lower_qualification(): void
    {
        $result = $this->calculate([
            $this->achievement(Rank::FirstRank, '2025-01-10', 1, '2025-01-10'),
            $this->achievement(Rank::SecondRank, '2026-01-10', 2),
        ]);

        $this->assertSame(RankChangeType::LowerQualification, $result->history[1]->change_type);
    }

    #[Test]
    public function it_ends_a_lower_rank_period_when_a_higher_rank_is_achieved(): void
    {
        $result = new RankCalculator()->calculate([
            $this->achievement(Rank::FirstRank, '2019-03-07', 1, '2019-03-07'),
            $this->achievement(Rank::CandidateMaster, '2019-10-27', 2, '2019-10-27'),
            $this->achievement(Rank::FirstRank, '2019-11-07', 3, '2019-11-07'),
            $this->achievement(Rank::FirstRank, '2020-03-15', 4, '2020-03-15'),
        ], $this->person(null), Carbon::parse('2021-11-01'));

        $this->assertSame('2019-10-27', $result->history[0]->finished_on?->format('Y-m-d'));
        $this->assertSame('2021-10-27', $result->history[2]->started_on->format('Y-m-d'));
        $this->assertSame(RankChangeType::LowerQualification, $result->history[2]->change_type);
        $this->assertSame(Rank::FirstRank, $result->current->rank);
        $this->assertSame('2021-10-27', $result->current->startedOn?->format('Y-m-d'));
        $this->assertSame('2022-03-15', $result->current->finishedOn?->format('Y-m-d'));
    }

    #[Test]
    public function it_keeps_an_active_candidate_master_rank_when_an_unconfirmed_master_rank_is_achieved(): void
    {
        $result = new RankCalculator()->calculate([
            $this->achievement(Rank::CandidateMaster, '2024-06-23', 1, '2024-08-26'),
            $this->achievement(Rank::CandidateMaster, '2026-06-06', 2, '2026-06-06'),
            $this->achievement(Rank::MasterOfSport, '2026-08-02', 3),
        ], $this->person(null), Carbon::parse('2026-09-21'));

        $this->assertSame(Rank::CandidateMaster, $result->current->rank);
        $this->assertSame('2026-06-06', $result->current->startedOn?->format('Y-m-d'));
        $this->assertSame('2028-06-06', $result->current->finishedOn?->format('Y-m-d'));
        $this->assertNull($result->history[2]->activated_on);
    }

    #[Test]
    public function it_enforces_the_junior_age_limit_and_awards_junior_third_rank_after_three_results(): void
    {
        $adult = $this->calculate([$this->achievement(Rank::JuniorFirstRank, '2026-01-10')], '2000-01-01');
        $junior = $this->calculate([
            $this->achievement(Rank::WithoutRank, '2026-01-10', 1),
            $this->achievement(Rank::WithoutRank, '2026-02-10', 2),
            $this->achievement(Rank::WithoutRank, '2026-03-10', 3),
        ], '2010-01-01');

        $this->assertSame(Rank::WithoutRank, $adult->current->rank);
        $this->assertSame(Rank::JuniorThirdRank, $junior->current->rank);
        $this->assertSame(RankChangeType::NewPromotion, $junior->history[0]->change_type);
    }

    #[Test]
    public function it_expires_rank_after_two_years_without_a_new_achievement(): void
    {
        $result = $this->calculate([$this->achievement(Rank::FirstRank, '2024-01-10', activatedOn: '2024-01-10')]);

        $this->assertSame(Rank::WithoutRank, $result->current->rank);
    }

    #[Test]
    public function master_repeats_rebuild_from_one_root_in_any_input_order(): void
    {
        $facts = [
            $this->achievement(Rank::CandidateMaster, '2014-05-10', 1, '2014-05-15'),
            $this->achievement(Rank::CandidateMaster, '2025-04-12', 2),
            $this->achievement(Rank::CandidateMaster, '2026-09-20', 3),
            $this->achievement(Rank::MasterOfSport, '2026-10-10', 4),
        ];
        foreach ([$facts, array_reverse($facts)] as $ordered) {
            $result = new RankCalculator()->calculate($ordered, $this->person(null), Carbon::parse('2026-12-28'));
            $this->assertSame('2014-05-15', $result->current->activatedOn?->toDateString());
            $this->assertNull($result->history[3]->activated_on);
            $this->assertSame('2025-04-12', $result->history[1]->started_on->toDateString());
            $this->assertSame('2028-09-20', $result->history[1]->finished_on?->toDateString());
        }
    }

    #[Test]
    public function each_level_keeps_its_own_first_activation_after_a_gap(): void
    {
        foreach ([Rank::FirstRank, Rank::SecondRank, Rank::CandidateMaster, Rank::MasterOfSport, Rank::WorldClassMaster] as $rank) {
            $result = $this->calculate([
                $this->achievement($rank, '2014-05-10', 1, '2014-05-15'),
                $this->achievement($rank, '2025-04-12', 2),
            ]);
            $this->assertSame('2014-05-15', $result->current->activatedOn?->toDateString());
        }
    }

    #[Test]
    public function it_distinguishes_unconfirmed_starts_from_a_previously_activated_promotion(): void
    {
        $facts = [
            $this->achievement(Rank::FirstRank, '2026-01-01', 1, '2026-01-01'),
            $this->achievement(Rank::CandidateMaster, '2026-04-05', 2),
            $this->achievement(Rank::CandidateMaster, '2026-04-05', 3),
        ];
        $result = $this->calculate($facts);
        $this->assertSame(RankChangeType::NewPromotion, $result->history[1]->change_type);
        $this->assertSame(RankChangeType::NewPromotion, $result->history[2]->change_type);

        $result = $this->calculate([
            ...$facts,
            $this->achievement(Rank::CandidateMaster, '2014-05-10', 4, '2014-05-15'),
        ]);
        $this->assertSame(RankChangeType::ReactivatedPromotion, $result->history[2]->change_type);
    }

    /** @param list<RankFact> $achievements */
    private function calculate(array $achievements, ?string $birthday = null): PersonRankState
    {
        return new RankCalculator()->calculate(
            $achievements,
            $this->person($birthday),
            Carbon::parse('2026-07-01'),
        );
    }

    private function achievement(
        Rank $rank,
        string $achievedOn,
        int $protocolLineId = 1,
        ?string $activatedOn = null,
    ): RankFact {
        return new RankFact(
            protocolLineId: $protocolLineId,
            distanceId: $protocolLineId + 10,
            eventId: $protocolLineId + 20,
            competitionId: $protocolLineId + 30,
            rank: $rank,
            achievedOn: Carbon::parse($achievedOn),
            activatedOn: $activatedOn === null ? null : Carbon::parse($activatedOn),
        );
    }

    private function person(?string $birthday): Person
    {
        $person = $this->createStub(Person::class);
        $person->method('__get')->willReturnMap([
            ['birthday', $birthday === null ? null : Carbon::parse($birthday)],
            ['id', 1],
        ]);

        return $person;
    }
}
