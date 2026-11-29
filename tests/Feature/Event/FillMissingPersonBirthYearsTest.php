<?php

declare(strict_types=1);

namespace Tests\Feature\Event;

use App\Application\Handler\Event\FillMissingPersonBirthYearsHandler;
use App\Application\Handler\Event\UpdateEventRanksHandler;
use App\Application\Service\Event\IdentifyProtocolLines;
use App\Application\Service\Event\IdentifyProtocolLinesService;
use App\Domain\Auth\Impression;
use App\Domain\Competition\Competition;
use App\Domain\Distance\Distance;
use App\Domain\Event\Event;
use App\Domain\Event\Event\EventBirthYearsFilled;
use App\Domain\Event\Event\EventIdentified;
use App\Domain\Event\Event\EventProcessingFailed;
use App\Domain\Event\EventProcessingStatus;
use App\Domain\Group\Group;
use App\Domain\Person\Event\PersonInfoUpdated;
use App\Domain\Person\EventPersonBirthYearUpdater;
use App\Domain\Person\Person;
use App\Domain\Person\PersonRepository;
use App\Domain\ProtocolLine\ProtocolLine;
use App\Domain\Rank\Rank;
use App\Domain\Shared\Clock;
use App\Domain\Shared\FrozenClock;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event as EventFacade;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class FillMissingPersonBirthYearsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_advances_to_rank_rebuilding_once_when_the_event_has_no_linked_persons(): void
    {
        $event = Event::factory()->createOne([
            'competition_id' => Competition::factory()->createOne()->id,
            'processing_status' => EventProcessingStatus::FILLING_BIRTH_YEARS,
        ]);
        $updater = $this->app->make(EventPersonBirthYearUpdater::class);
        $impression = new Impression(Carbon::parse('2026-11-25 12:00:00'), 42);
        $token = $event->processing_token;
        $event->fillBirthYears($token, $updater, $impression);
        $event->fillBirthYears($token, $updater, new Impression($impression->at, 43));

        $this->assertSame(EventProcessingStatus::REBUILDING_RANKS, $event->processing_status);
        $this->assertEquals($impression, $event->updated);
        $this->assertEquals([new EventBirthYearsFilled($event->id, $token, $impression)], $event->releasedEvents());
    }

    #[Test]
    public function it_fills_from_linked_event_lines_after_identification_and_before_rank_rebuild(): void
    {
        EventFacade::fake([EventIdentified::class, EventBirthYearsFilled::class, PersonInfoUpdated::class]);
        $now = Carbon::parse('2026-11-25 12:00:00');
        $this->app->instance(Clock::class, new FrozenClock($now));
        $impression = new Impression($now, 42);
        $competition = Competition::factory()->createOne();
        $event = Event::factory()->createOne([
            'competition_id' => $competition->id,
            'date' => '2026-11-20',
            'processing_status' => EventProcessingStatus::IDENTIFYING,
        ]);
        $otherEvent = Event::factory()->createOne([
            'competition_id' => $competition->id,
            'date' => '2026-11-21',
        ]);
        $group = Group::factory()->createOne();
        $distance = Distance::factory()->createOne(['event_id' => $event->id, 'group_id' => $group->id]);
        $otherDistance = Distance::factory()->createOne(['event_id' => $otherEvent->id, 'group_id' => $group->id]);
        $missing = Person::factory()->createOne(['id' => 101, 'birthday' => null]);
        $known = Person::factory()->createOne(['id' => 102, 'birthday' => '2008-04-30']);
        $conflict = Person::factory()->createOne(['id' => 103, 'birthday' => null]);
        $invalid = Person::factory()->createOne(['id' => 104, 'birthday' => null]);
        foreach ([
            [$missing, 2010], [$missing, 2010], [$missing, null],
            [$known, 2011], [$conflict, 2012], [$conflict, 2013],
            [$invalid, 0], [$invalid, 2027],
        ] as [$person, $year]) {
            ProtocolLine::factory()->createOne([
                'distance_id' => $distance->id,
                'person_id' => $person->id,
                'year' => $year,
                'complete_rank' => $person === $missing && $year !== null ? Rank::JuniorFirstRank->label() : '',
                'activate_rank' => null,
            ]);
        }
        ProtocolLine::factory()->createOne([
            'distance_id' => $otherDistance->id,
            'person_id' => $missing->id,
            'year' => 2011,
            'complete_rank' => '',
        ]);

        $this->app->make(IdentifyProtocolLinesService::class)
            ->execute(new IdentifyProtocolLines($event->id, $event->processing_token, $impression));
        $this->assertNull($missing->refresh()->birthday);
        $this->assertSame(EventProcessingStatus::FILLING_BIRTH_YEARS, $event->refresh()->processing_status);

        $handler = $this->app->make(FillMissingPersonBirthYearsHandler::class);
        $handler->handle(new EventIdentified($event->id, 'stale-token', $impression));
        $this->assertNull($missing->refresh()->birthday);
        $this->assertSame(EventProcessingStatus::FILLING_BIRTH_YEARS, $event->refresh()->processing_status);

        $identified = new EventIdentified($event->id, $event->processing_token, $impression);
        $handler->handle($identified);
        $handler->handle($identified);

        $this->assertSame('2010-01-01', $missing->refresh()->birthday?->toDateString());
        $this->assertSame(Rank::WithoutRank, $missing->current_rank);
        $this->assertSame('2008-04-30', $known->refresh()->birthday?->toDateString());
        $this->assertNull($conflict->refresh()->birthday);
        $this->assertNull($invalid->refresh()->birthday);
        $this->assertSame(EventProcessingStatus::REBUILDING_RANKS, $event->refresh()->processing_status);
        EventFacade::assertDispatchedTimes(EventBirthYearsFilled::class, 1);
        EventFacade::assertDispatchedTimes(PersonInfoUpdated::class, 1);
        EventFacade::assertDispatched(
            PersonInfoUpdated::class,
            static fn (PersonInfoUpdated $update): bool => $update->person->id === $missing->id
                && $update->person->updated->by === $impression->by,
        );

        $this->app->make(UpdateEventRanksHandler::class)->handle(
            new EventBirthYearsFilled($event->id, $event->processing_token, $impression),
        );
        $this->assertSame(Rank::JuniorFirstRank, $missing->refresh()->current_rank);
        $this->assertSame(EventProcessingStatus::READY, $event->refresh()->processing_status);
    }

    #[Test]
    public function it_rolls_back_card_writes_and_stops_the_pipeline_when_filling_fails(): void
    {
        EventFacade::fake([EventBirthYearsFilled::class, PersonInfoUpdated::class, EventProcessingFailed::class]);
        $competition = Competition::factory()->createOne();
        $event = Event::factory()->createOne([
            'competition_id' => $competition->id,
            'date' => '2026-11-20',
            'processing_status' => EventProcessingStatus::FILLING_BIRTH_YEARS,
        ]);
        $group = Group::factory()->createOne();
        $distance = Distance::factory()->createOne(['event_id' => $event->id, 'group_id' => $group->id]);
        $first = Person::factory()->createOne(['id' => 101, 'birthday' => null]);
        $second = Person::factory()->createOne(['id' => 102, 'birthday' => null]);
        foreach ([$first, $second] as $person) {
            ProtocolLine::factory()->createOne([
                'distance_id' => $distance->id,
                'person_id' => $person->id,
                'year' => 2010,
            ]);
        }
        $repository = $this->app->make(PersonRepository::class);
        $failingRepository = $this->createMock(PersonRepository::class);
        $failingRepository->expects($this->once())->method('lockByCriteria')
            ->willReturnCallback($repository->lockByCriteria(...));
        $failingRepository->expects($this->exactly(2))->method('update')
            ->willReturnCallback(static function (Person $person) use ($first, $repository): void {
                if ($person->id !== $first->id) {
                    throw new RuntimeException('private error');
                }
                $repository->update($person);
            });
        $this->app->instance(PersonRepository::class, $failingRepository);

        $this->app->make(FillMissingPersonBirthYearsHandler::class)->handle(
            new EventIdentified($event->id, $event->processing_token, new Impression(Carbon::parse('2026-11-25'), 42)),
        );

        $this->assertNull($first->refresh()->birthday);
        $this->assertNull($second->refresh()->birthday);
        $this->assertSame(EventProcessingStatus::FILLING_BIRTH_YEARS_ERROR, $event->refresh()->processing_status);
        $this->assertTrue($event->processing_status->isTerminal());
        $this->assertSame('Памылка запаўнення гадоў нараджэння. Звяжыцеся з адміністратарам.', $event->error_message);
        EventFacade::assertDispatchedTimes(EventProcessingFailed::class, 1);
        EventFacade::assertNotDispatched(EventBirthYearsFilled::class);
    }
}
