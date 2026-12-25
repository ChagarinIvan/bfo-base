<?php

declare(strict_types=1);

namespace Tests\Feature\Rank;

use App\Application\Dto\Auth\UserId;
use App\Application\Service\Person\RebuildPersonRanks;
use App\Application\Service\Person\RebuildPersonRanksService;
use App\Domain\Competition\Competition;
use App\Domain\Distance\Distance;
use App\Domain\Event\Event;
use App\Domain\Group\Group;
use App\Domain\Person\Person;
use App\Domain\Person\PersonRankHistory;
use App\Domain\ProtocolLine\ProtocolLine;
use App\Domain\Rank\Rank;
use App\Domain\Shared\Clock;
use App\Domain\Shared\FrozenClock;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RefillPersonRanksTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function legacy_confirmation_cannot_expire_a_qualification_before_it_was_achieved(): void
    {
        $this->app->instance(Clock::class, new FrozenClock(Carbon::parse('2026-12-25')));
        $person = Person::factory()->createOne(['birthday' => '1972-01-01']);
        $competition = Competition::factory()->createOne(['mass' => false]);
        $group = Group::factory()->createOne();
        foreach ([
            ['2018-03-11', 'МС', '2011-06-08'],
            ['2022-02-26', 'I', '2022-02-26'],
            ['2026-01-24', 'I', '2026-01-24'],
            ['2026-01-31', 'КМС', '2011-06-08'],
            ['2026-02-07', 'I', '2026-02-07'],
        ] as [$date, $rank, $activation]) {
            $event = Event::factory()->createOne(['competition_id' => $competition->id, 'date' => $date]);
            $distance = Distance::factory()->createOne(['event_id' => $event->id, 'group_id' => $group->id]);
            ProtocolLine::factory()->createOne([
                'distance_id' => $distance->id,
                'person_id' => $person->id,
                'complete_rank' => $rank,
                'activate_rank' => $activation,
            ]);
        }

        foreach ([1, 2] as $pass) {
            $this->rebuild($person->id);
            $person->refresh();
            $this->assertSame(Rank::CandidateMaster, $person->current_rank, "Pass {$pass}");
            $this->assertSame('2026-01-31', $person->current_rank_started_on?->toDateString());
            $this->assertSame('2028-01-31', $person->current_rank_finished_on?->toDateString());
            $this->assertSame('2011-06-08', $person->current_rank_activated_on?->toDateString());
            $this->assertDatabaseCount('person_rank_histories', 5);
            $this->assertDatabaseHas('person_rank_histories', [
                'rank' => Rank::MasterOfSport->value,
                'started_on' => '2018-03-11',
                'finished_on' => '2020-03-11',
                'activated_on' => '2011-06-08',
            ]);
        }
    }

    #[Test]
    public function it_rebuilds_idempotently_from_identified_protocol_lines_only(): void
    {
        /** @var Person $person */
        $person = Person::factory()->createOne(['id' => 1, 'birthday' => '2000-01-01']);
        /** @var Competition $competition */
        $competition = Competition::factory()->createOne(['id' => 1, 'mass' => false]);
        /** @var Event $event */
        $event = Event::factory()->createOne(['id' => 1, 'competition_id' => $competition->id, 'date' => '2026-01-10']);
        Group::factory()->createOne(['id' => 1, 'name' => 'M21']);
        /** @var Distance $distance */
        $distance = Distance::factory()->createOne(['id' => 1, 'event_id' => $event->id, 'group_id' => 1]);
        ProtocolLine::factory()->createOne([
            'id' => 1,
            'distance_id' => $distance->id,
            'person_id' => $person->id,
            'complete_rank' => 'I',
            'activate_rank' => '2026-01-10',
        ]);
        ProtocolLine::factory()->createOne([
            'id' => 2,
            'distance_id' => $distance->id,
            'person_id' => null,
            'complete_rank' => 'МСМК',
            'activate_rank' => null,
        ]);

        $this->rebuild($person->id);

        $person->refresh();
        $this->assertSame(Rank::FirstRank, $person->current_rank);
        self::assertDatabaseCount('person_rank_histories', 1);
        self::assertDatabaseHas('person_rank_histories', [
            'person_id' => $person->id,
            'protocol_line_id' => 1,
            'distance_id' => $distance->id,
            'event_id' => $event->id,
            'competition_id' => $competition->id,
            'rank' => Rank::FirstRank->value,
        ]);
        $firstHistory = PersonRankHistory::query()->sole()->getRawOriginal();
        unset($firstHistory['id']);

        $this->rebuild($person->id);

        self::assertDatabaseCount('person_rank_histories', 1);
        $secondHistory = PersonRankHistory::query()->sole()->getRawOriginal();
        unset($secondHistory['id']);
        $this->assertSame($firstHistory, $secondHistory);
    }

    #[Test]
    public function it_ignores_protocol_lines_from_inactive_events_and_competitions(): void
    {
        /** @var Person $person */
        $person = Person::factory()->createOne(['id' => 1, 'birthday' => '2000-01-01']);
        /** @var Competition $inactiveCompetition */
        $inactiveCompetition = Competition::factory()->createOne([
            'id' => 1,
            'active' => false,
            'mass' => false,
        ]);
        /** @var Event $event */
        $event = Event::factory()->createOne([
            'id' => 1,
            'competition_id' => $inactiveCompetition->id,
            'active' => true,
            'date' => '2026-01-10',
        ]);
        Group::factory()->createOne(['id' => 1, 'name' => 'M21']);
        /** @var Distance $distance */
        $distance = Distance::factory()->createOne(['id' => 1, 'event_id' => $event->id, 'group_id' => 1]);
        ProtocolLine::factory()->createOne([
            'id' => 1,
            'distance_id' => $distance->id,
            'person_id' => $person->id,
            'complete_rank' => 'I',
            'activate_rank' => null,
        ]);

        $this->rebuild($person->id);

        $person->refresh();
        $this->assertSame(Rank::WithoutRank, $person->current_rank);
        self::assertDatabaseCount('person_rank_histories', 0);
    }

    private function rebuild(int $personId): void
    {
        app(RebuildPersonRanksService::class)->execute(new RebuildPersonRanks($personId, new UserId(1)));
    }
}
