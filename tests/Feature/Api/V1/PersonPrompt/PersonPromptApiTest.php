<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\PersonPrompt;

use App\Bridge\Laravel\Http\Controllers\Api\V1\PersonPrompt\CreatePersonPromptAction;
use App\Bridge\Laravel\Http\Controllers\Api\V1\PersonPrompt\DeletePersonPromptAction;
use App\Bridge\Laravel\Http\Controllers\Api\V1\PersonPrompt\ListPersonPromptsAction;
use App\Bridge\Laravel\Http\Controllers\Api\V1\PersonPrompt\UpdatePersonPromptAction;
use App\Domain\Person\Person;
use App\Domain\PersonPrompt\PersonPrompt;
use App\Infrastructure\Sanctum\SanctumUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use function array_filter;
use function str_contains;

/**
 * @see CreatePersonPromptAction
 * @see DeletePersonPromptAction
 * @see ListPersonPromptsAction
 * @see UpdatePersonPromptAction
 */

final class PersonPromptApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_prompts_with_pagination_for_authenticated_users(): void
    {
        $this->authenticate();
        $person = $this->createPerson(1);
        $otherPerson = $this->createPerson(2);
        PersonPrompt::factory()->createOne(['person_id' => $person->id, 'prompt' => 'first']);
        PersonPrompt::factory()->createOne(['person_id' => $person->id, 'prompt' => 'second']);
        PersonPrompt::factory()->createOne(['person_id' => $otherPerson->id, 'prompt' => 'other']);

        $this->getJson("/api/v1/person-prompts?personId={$person->id}&perPage=1")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonStructure(['0' => ['id', 'personId', 'prompt', 'metaphone']])
            ->assertHeader('X-Pagination-Has-Next', 'true')
            ->assertHeaderMissing('X-Pagination-Total')
            ->assertHeaderMissing('X-Pagination-Last-Page')
            ->assertJsonPath('0.personId', (string) $person->id);
    }

    #[Test]
    public function it_returns_person_information_for_prompt_pages(): void
    {
        $this->authenticate();
        $person = $this->createPerson();

        $this->getJson("/api/v1/persons/{$person->id}")
            ->assertOk()
            ->assertJsonPath('id', (string) $person->id)
            ->assertJsonStructure([
                'id',
                'lastname',
                'firstname',
                'birthday',
                'rankId',
                'clubId',
                'created',
                'updated',
        ]);
    }

    #[Test]
    public function it_does_not_include_rank_histories_in_person_view(): void
    {
        $this->authenticate();
        $person = $this->createPerson();

        $this->getJson("/api/v1/persons/{$person->id}")
            ->assertOk()
            ->assertJsonMissingPath('rankHistories');
    }

    #[Test]
    public function it_requires_authentication_for_prompt_listing(): void
    {
        $this->getJson('/api/v1/person-prompts?personId=62465')
            ->assertUnauthorized();
    }

    #[Test]
    public function it_rejects_an_invalid_person_filter(): void
    {
        $this->authenticate();

        $this->getJson('/api/v1/person-prompts?personId=not-a-number')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'personId');
    }

    #[Test]
    public function it_validates_prompt_mutation_input(): void
    {
        $this->authenticate();
        $person = $this->createPerson();

        $this->postJson("/api/v1/persons/{$person->id}/prompts", ['prompt' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'prompt');
    }

    #[Test]
    public function it_returns_not_found_for_an_unknown_person(): void
    {
        $this->authenticate();

        $this->getJson('/api/v1/person-prompts?personId=62465')
            ->assertNotFound();
    }

    #[Test]
    public function it_uses_only_a_page_query_for_a_prompt_page(): void
    {
        $this->authenticate();
        $person = $this->createPerson();
        PersonPrompt::factory()->createOne(['person_id' => $person->id]);
        DB::enableQueryLog();

        $this->getJson("/api/v1/person-prompts?personId={$person->id}&perPage=1")
            ->assertOk();

        $promptQueries = array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains($query['query'], 'persons_prompt'),
        );

        $this->assertCount(1, $promptQueries);
    }

    #[Test]
    public function it_supports_authenticated_create_update_and_delete(): void
    {
        $this->authenticate();
        $person = $this->createPerson();

        $created = $this->postJson("/api/v1/persons/{$person->id}/prompts", ['prompt' => '  new value  '])
            ->assertCreated()
            ->assertJsonPath('personId', (string) $person->id)
            ->json();

        $this->putJson("/api/v1/person-prompts/{$created['id']}", ['prompt' => 'updated'])
            ->assertOk()
            ->assertJsonPath('prompt', 'updated');

        $this->deleteJson("/api/v1/person-prompts/{$created['id']}")
            ->assertNoContent();

        $this->assertDatabaseHas('persons_prompt', [
            'id' => $created['id'],
            'active' => false,
        ]);

        $this->getJson("/api/v1/person-prompts/{$created['id']}")
            ->assertNotFound();
    }

    private function createPerson(int $id = 1): Person
    {
        /** @var Person $person */
        $person = Person::factory()->createOne(['id' => $id, 'active' => true]);

        return $person;
    }

    private function authenticate(): void
    {
        $user = SanctumUser::query()->create([
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('secret'),
        ]);
        Sanctum::actingAs($user);
    }
}
