<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Person;

use App\Bridge\Laravel\Http\Controllers\Api\V1\Person\ListPersonsAction;
use App\Domain\Club\Club;
use App\Domain\Person\Citizenship;
use App\Domain\Person\Person;
use App\Domain\Rank\Rank;
use App\Infrastructure\Sanctum\SanctumUser;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use function array_filter;
use function str_contains;
use function strtolower;

/** @see ListPersonsAction */

final class ListPersonsActionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_and_filters_current_rank_dates_independently_and_together(): void
    {
        $this->createPerson(['id' => 1, 'lastname' => 'Alpha']);
        $this->createPerson(['id' => 2, 'lastname' => 'Beta']);
        $this->createPerson(['id' => 3, 'lastname' => 'Gamma']);
        Person::query()->whereKey([1, 2])->update([
            'current_rank' => Rank::FirstRank->value,
            'current_rank_started_on' => '2026-01-01',
            'current_rank_activated_on' => '2026-01-15',
            'current_rank_finished_on' => '2027-12-31',
        ]);
        Person::query()->whereKey(2)->update([
            'current_rank_activated_on' => '2026-02-01',
            'current_rank_finished_on' => null,
        ]);

        $this->getJson('/api/v1/persons?rankStartedOnFrom=2026-01-01&rankStartedOnTo=2026-01-01')
            ->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.rankStartedOn', '2026-01-01')
            ->assertJsonPath('0.rankActivatedOn', '2026-01-15')
            ->assertJsonPath('0.rankFinishedOn', '2027-12-31')
            ->assertJsonPath('1.rankFinishedOn', null)
            ->assertJsonMissingPath('0.rankCalculatedAt');
        $this->getJson('/api/v1/persons?rankActivatedOnFrom=2026-01-15&rankActivatedOnTo=2026-02-01')
            ->assertOk()->assertJsonCount(2);
        $this->getJson('/api/v1/persons?rankActivatedOnFrom=2026-01-14&rankActivatedOnTo=2026-01-16')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', '1');
        $this->getJson('/api/v1/persons?rankActivatedOnFrom=2026-02-01&rankActivatedOnTo=2026-02-28')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', '2');
        $this->getJson('/api/v1/persons?rankFinishedOnFrom=2027-12-01&rankFinishedOnTo=2027-12-31')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', '1');
        $this->getJson('/api/v1/persons?rankId=6'
            . '&rankStartedOnFrom=2026-01-01&rankStartedOnTo=2026-01-01'
            . '&rankActivatedOnFrom=2026-02-01&rankActivatedOnTo=2026-02-28'
            . '&rankFinishedOnFrom=2027-12-01&rankFinishedOnTo=2027-12-31')
            ->assertOk()->assertJsonCount(0);
    }

    #[Test]
    public function it_rejects_invalid_current_rank_dates(): void
    {
        foreach (['rankStartedOn', 'rankFinishedOn', 'rankActivatedOn'] as $field) {
            $this->getJson("/api/v1/persons?{$field}From=2026-02-29&{$field}To=2026-03-01")
                ->assertUnprocessable()->assertJsonPath('errors.0.field', $field . 'From');
            $this->getJson("/api/v1/persons?{$field}From=2026-02-01")
                ->assertUnprocessable()->assertJsonPath('errors.0.field', $field . 'To');
            $this->getJson("/api/v1/persons?{$field}To=2026-02-01")
                ->assertUnprocessable()->assertJsonPath('errors.0.field', $field . 'From');
            $this->getJson("/api/v1/persons?{$field}From=2026-03-01&{$field}To=2026-02-01")
                ->assertUnprocessable()->assertJsonPath('errors.0.field', $field . 'To');
        }
    }

    #[Test]
    public function it_ignores_the_legacy_snake_case_club_filter(): void
    {
        $this->createPerson(['id' => 1, 'lastname' => 'Alpha']);

        $this->getJson('/api/v1/persons?club_id=1')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', '1')
        ;
    }

    #[Test]
    public function it_returns_the_general_active_person_list_when_club_id_is_absent(): void
    {
        $activeClub = $this->createClub(['id' => 1]);
        $inactiveClub = $this->createClub(['id' => 2, 'active' => false]);
        $this->createPerson([
            'id' => 1,
            'club_id' => $activeClub->id,
            'lastname' => 'Alpha',
            'birthday' => '2001-01-01',
            'citizenship' => Citizenship::BELARUS,
        ]);
        $this->createPerson(['id' => 2, 'club_id' => $inactiveClub->id, 'lastname' => 'Beta']);
        $this->createPerson(['id' => 3, 'active' => false, 'lastname' => 'Gamma']);

        $this->getJson('/api/v1/persons')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', '1')
            ->assertJsonPath('1.id', '2')
            ->assertJsonPath('0.birthday', '2001-01-01')
            ->assertJsonPath('0.citizenship', 'belarus')
            ->assertJsonPath('0.clubId', '1')
            ->assertJsonMissingPath('0.created')
        ;
    }

    #[Test]
    public function it_filters_persons_by_materialized_rank(): void
    {
        $this->createPerson(['id' => 1, 'current_rank' => Rank::FirstRank]);
        $this->createPerson(['id' => 2, 'current_rank' => Rank::SecondRank]);
        $this->createPerson(['id' => 3, 'current_rank' => Rank::WithoutRank]);
        DB::table('person')->where('id', 1)->update(['current_rank' => Rank::FirstRank->value]);
        DB::table('person')->where('id', 2)->update(['current_rank' => Rank::SecondRank->value]);
        DB::table('person')->where('id', 3)->update(['current_rank' => Rank::WithoutRank->value]);

        $this->getJson('/api/v1/persons?rankId=6')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', '1')
            ->assertJsonPath('0.rankId', 6)
        ;
    }

    #[Test]
    public function it_filters_persons_by_name_and_birth_year_cumulatively(): void
    {
        $this->createPerson([
            'id' => 1,
            'lastname' => 'Ivanov',
            'firstname' => 'Alex',
            'birthday' => '2001-06-04',
        ]);
        $this->createPerson([
            'id' => 2,
            'lastname' => 'Petrov',
            'firstname' => 'Ivan',
            'birthday' => '2001-06-04',
        ]);
        $this->createPerson([
            'id' => 3,
            'lastname' => 'Ivanov',
            'firstname' => 'Alex',
            'birthday' => '2002-06-04',
        ]);

        $this->getJson('/api/v1/persons?name=%20%20iVaN%20&birthYear=2001')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', '1')
            ->assertJsonPath('1.id', '2')
        ;
    }

    #[Test]
    public function it_treats_sql_like_wildcards_in_a_name_as_literal_text(): void
    {
        $this->createPerson(['id' => 1, 'lastname' => 'A%_']);
        $this->createPerson(['id' => 2, 'lastname' => 'Axx']);

        $this->getJson('/api/v1/persons?name=A%25_')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', '1')
        ;
    }

    #[Test]
    public function it_rejects_a_person_name_shorter_than_three_characters(): void
    {
        $this->getJson('/api/v1/persons?name=ab')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'name')
        ;
    }

    #[Test]
    public function it_filters_persons_without_a_rank(): void
    {
        $this->createPerson(['id' => 1, 'current_rank' => Rank::FirstRank]);
        $this->createPerson(['id' => 2, 'current_rank' => Rank::WithoutRank]);
        DB::table('person')->where('id', 1)->update(['current_rank' => Rank::FirstRank->value]);
        DB::table('person')->where('id', 2)->update(['current_rank' => Rank::WithoutRank->value]);

        $this->getJson('/api/v1/persons?rankId=0')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', '2')
            ->assertJsonPath('0.rankId', 0)
        ;
    }

    #[Test]
    public function it_rejects_an_unknown_rank_id(): void
    {
        $this->getJson('/api/v1/persons?rankId=99')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'rankId')
        ;
    }

    #[Test]
    public function it_returns_only_active_persons_of_an_active_filtered_club_in_stable_order(): void
    {
        $club = $this->createClub(['id' => 1]);
        $this->createPerson(['id' => 2, 'club_id' => $club->id, 'lastname' => 'Same', 'firstname' => 'Name']);
        $this->createPerson(['id' => 1, 'club_id' => $club->id, 'lastname' => 'Same', 'firstname' => 'Name']);
        $this->createPerson(['id' => 3, 'club_id' => $club->id, 'lastname' => 'Before', 'firstname' => 'Zed']);
        $this->createPerson(['id' => 4, 'club_id' => $club->id, 'active' => false]);
        $this->createPerson(['id' => 5, 'lastname' => 'Other']);

        $this->getJson("/api/v1/persons?clubId={$club->id}&perPage=2&page=1")
            ->assertOk()
            ->assertJsonPath('0.id', '3')
            ->assertJsonPath('1.id', '1')
            ->assertHeader('X-Pagination-Has-Next', 'true')
            ->assertHeader('X-Pagination-Per-Page', '2')
            ->assertHeader('X-Pagination-Current-Page', '1')
            ->assertHeaderMissing('X-Pagination-Total')
            ->assertHeaderMissing('X-Pagination-Last-Page')
        ;
    }

    #[Test]
    public function it_returns_an_empty_list_for_a_missing_or_inactive_filtered_club(): void
    {
        $inactiveClub = $this->createClub(['id' => 1, 'active' => false]);
        $this->createPerson(['id' => 1, 'club_id' => $inactiveClub->id]);

        $this->getJson('/api/v1/persons?clubId=999999')
            ->assertOk()
            ->assertExactJson([])
        ;
        $this->getJson("/api/v1/persons?clubId={$inactiveClub->id}")
            ->assertOk()
            ->assertExactJson([])
        ;
    }

    #[Test]
    public function it_includes_compact_impressions_for_an_authenticated_client(): void
    {
        $this->createPerson(['id' => 1, 'birthday' => '2001-06-04']);
        Sanctum::actingAs($this->createUser());

        $this->getJson('/api/v1/persons')
            ->assertOk()
            ->assertJsonPath('0.birthday', '2001-06-04')
            ->assertJsonStructure([['created', 'updated']])
        ;
    }

    #[Test]
    public function it_loads_persons_without_an_n_plus_one_query(): void
    {
        $this->createPerson(['id' => 1, 'lastname' => 'Alpha']);
        $this->createPerson(['id' => 2, 'lastname' => 'Beta']);
        $this->createPerson(['id' => 3, 'lastname' => 'Gamma']);
        $queries = [];

        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            if (str_contains(strtolower($query->sql), 'from `person`')) {
                $queries[] = strtolower($query->sql);
            }
        });

        $this->getJson('/api/v1/persons')->assertOk();

        $this->assertCount(1, $queries);
        $this->assertCount(1, array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'limit'),
        ));
    }

    /** @param array<string, mixed> $attributes */
    private function createClub(array $attributes = []): Club
    {
        /** @var Club $club */
        $club = Club::factory()->createOne($attributes);

        return $club;
    }

    /** @param array<string, mixed> $attributes */
    private function createPerson(array $attributes = []): Person
    {
        /** @var Person $person */
        $person = Person::factory()->createOne([
            'active' => true,
            ...$attributes,
        ]);

        return $person;
    }

    private function createUser(): SanctumUser
    {
        return SanctumUser::query()->create([
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('secret'),
        ]);
    }
}
