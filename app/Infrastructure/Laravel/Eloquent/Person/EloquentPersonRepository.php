<?php

declare(strict_types=1);

namespace App\Infrastructure\Laravel\Eloquent\Person;

use App\Domain\Person\Person;
use App\Domain\Person\PersonInfo;
use App\Domain\Person\PersonRankExportRow;
use App\Domain\Person\PersonRankHistory;
use App\Domain\Person\PersonRepository;
use App\Domain\Shared\Criteria;
use App\Domain\Shared\Pagination\Slice;
use App\Infrastructure\Laravel\Eloquent\Pagination\EloquentQueryAdapter;
use App\Infrastructure\Laravel\Eloquent\Shared\EscapesLikePatterns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function mb_strtolower;

final readonly class EloquentPersonRepository implements PersonRepository
{
    use EscapesLikePatterns;

    public function byId(int $id): ?Person
    {
        $query = Person::where('active', true);

        return $query->find($id);
    }

    public function lockById(int $id): ?Person
    {
        return Person::where('active', true)->lockForUpdate()->find($id);
    }

    public function lockByCriteria(Criteria $criteria): Collection
    {
        return $this->createCriteriaQuery($criteria)->reorder('person.id')->lockForUpdate()->get();
    }

    public function add(Person $person): void
    {
        $person->create();
    }

    public function update(Person $person): void
    {
        $person->save();
        $history = $person->rankHistoryToPersist();

        if ($history === null) {
            return;
        }

        PersonRankHistory::query()->where('person_id', $person->id)->delete();

        foreach ($history as $row) {
            /** @var PersonRankHistory $row */
            $row->save();
        }
    }

    public function byCriteria(Criteria $criteria): Collection
    {
        return $this->createCriteriaQuery($criteria)->get();
    }

    /** @return LazyCollection<int, int> */
    public function idsByCriteria(Criteria $criteria): LazyCollection
    {
        $query = Person::query()
            ->where('person.active', true)
            ->select('person.id')
            ->orderBy('person.id')
        ;

        if ($criteria->hasParam('rankFinishedBefore') && $criteria->hasParam('rankActivationDueBy')) {
            $query->where(static function (Builder $query) use ($criteria): void {
                $query->where('person.current_rank_finished_on', '<', $criteria->param('rankFinishedBefore'))
                    ->orWhere('person.next_rank_activation_on', '<=', $criteria->param('rankActivationDueBy'));
            });
        } elseif ($criteria->hasParam('rankFinishedBefore')) {
            $query->where('person.current_rank_finished_on', '<', $criteria->param('rankFinishedBefore'));
        } elseif ($criteria->hasParam('rankActivationDueBy')) {
            $query->where('person.next_rank_activation_on', '<=', $criteria->param('rankActivationDueBy'));
        }

        return $query->lazyById()->map(static fn (Person $person): int => $person->id);
    }

    public function oneByCriteria(Criteria $criteria): ?Person
    {
        /** @var Person|null $first */
        $first = $this->createCriteriaQuery($criteria)->first();

        return $first;
    }

    /** @return Slice<Person> */
    public function paginate(Criteria $criteria): Slice
    {
        return new Slice(new EloquentQueryAdapter($this->searchQuery($criteria)));
    }

    /** @return LazyCollection<int, PersonRankExportRow> */
    public function exportByCriteria(Criteria $criteria): LazyCollection
    {
        return $this->searchQuery($criteria)
            ->select(['person.id', 'person.lastname', 'person.firstname', 'person.birthday', 'person.current_rank'])
            ->lazy(500)
            ->map(static fn (Person $person): PersonRankExportRow => new PersonRankExportRow(
                $person->lastname,
                $person->firstname,
                $person->birthday?->format('Y') ?? '',
                $person->currentRank()->rank->label(),
            ));
    }

    /** @return Builder<Person> */
    private function searchQuery(Criteria $criteria): Builder
    {
        $query = Person::query()
            ->where('person.active', true)
            ->select('person.*')
            ->orderBy('person.lastname')
            ->orderBy('person.firstname')
            ->orderBy('person.id');

        if ($criteria->hasParam('ids')) {
            $query->whereIn('person.id', $criteria->param('ids'));
        }

        if ($criteria->hasParam('clubId')) {
            $query
                ->join('club', 'club.id', '=', 'person.club_id')
                ->where('club.active', true)
                ->where('person.club_id', $criteria->param('clubId'));
        }

        if ($criteria->hasParam('rankId')) {
            $query->where('person.current_rank', $criteria->param('rankId'));
        }

        foreach ([
            'rankStartedOn' => 'person.current_rank_started_on',
            'rankFinishedOn' => 'person.current_rank_finished_on',
            'rankActivatedOn' => 'person.current_rank_activated_on',
        ] as $field => $column) {
            $from = $field . 'From';
            $to = $field . 'To';
            if ($criteria->hasParam($from) && $criteria->hasParam($to)) {
                $query->whereBetween($column, [$criteria->param($from), $criteria->param($to)]);
            }
        }

        if ($criteria->hasParam('name')) {
            $name = $this->escapeLikePattern(mb_strtolower((string) $criteria->param('name')));
            $pattern = '%' . $name . '%';
            $query->where(static function (Builder $query) use ($pattern): void {
                $query
                    ->whereRaw("LOWER(person.lastname) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(person.firstname) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
        if ($criteria->hasParam('birthYear')) {
            $query->whereYear('person.birthday', (int) $criteria->param('birthYear'));
        }
        if ($criteria->hasParam('withoutLinesAndPayments')) {
            $query
                ->leftJoin('protocol_lines', 'protocol_lines.person_id', '=', 'person.id')
                ->whereNull('protocol_lines.id')
                ->leftJoin('persons_payments', 'persons_payments.person_id', '=', 'person.id')
                ->whereNull('persons_payments.id')
                ->whereNotExists(static function (QueryBuilder $query): void {
                    $query->selectRaw('1')->from('manual_person_ranks')
                        ->whereColumn('manual_person_ranks.person_id', 'person.id')
                        ->where('manual_person_ranks.active', true);
                });
        }

        return $query;
    }

    /** @return Builder<Person> */
    private function createCriteriaQuery(Criteria $criteria): Builder
    {
        $query = Person::query()
            ->where('person.active', true)
            ->select('person.*')
            ->orderBy('person.lastname')
            ->orderBy('person.firstname')
            ->orderBy('person.id')
        ;

        if ($criteria->hasParam('info')) {
            /** @var PersonInfo $info */
            $info = $criteria->param('info');

            $query
                ->where('person.lastname', $info->lastname)
                ->where('person.firstname', $info->firstname)
                ->where('person.birthday', $info->birthday)
                ->where('person.citizenship', $info->citizenship)
            ;
        }

        if ($criteria->hasParam('firstname')) {
            $query->where('person.firstname', $criteria->param('firstname'));
        }

        if ($criteria->hasParam('ids')) {
            $query->whereIntegerInRaw('person.id', $criteria->param('ids'));
        }

        if ($criteria->param('birthdayMissing') === true) {
            $query->whereNull('person.birthday');
        }

        if ($criteria->hasParam('lastname')) {
            $query->where('person.lastname', $criteria->param('lastname'));
        }

        return $query;
    }
}
