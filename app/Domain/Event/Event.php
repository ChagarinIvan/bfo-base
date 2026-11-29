<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Auth\Impression;
use App\Domain\Competition\Competition;
use App\Domain\Cup\CupCacheInvalidator;
use App\Domain\Cup\CupEvent\CupEvent;
use App\Domain\Distance\Distance;
use App\Domain\Event\Event\EventBirthYearsFilled;
use App\Domain\Event\Event\EventCreated;
use App\Domain\Event\Event\EventDisabled;
use App\Domain\Event\Event\EventIdentified;
use App\Domain\Event\Event\EventInfoUpdated;
use App\Domain\Event\Event\EventParsed;
use App\Domain\Event\Event\EventParsingStarted;
use App\Domain\Event\Event\EventProcessingFailed;
use App\Domain\Event\Event\EventProtocolCleaned;
use App\Domain\Event\Event\EventProtocolUpdated;
use App\Domain\Event\Event\EventRanksUpdated;
use App\Domain\Event\Exception\EventParsingError;
use App\Domain\Person\EventPersonBirthYearUpdater;
use App\Domain\Person\EventPersonRankUpdater;
use App\Domain\Person\Exception\RanksUpdatingError;
use App\Domain\ProtocolLine\Exception\IdentifyingError;
use App\Domain\ProtocolLine\Exception\UnableToCreateProtocolLine;
use App\Domain\ProtocolLine\Factory\ProtocolLinesFactory;
use App\Domain\ProtocolLine\ProtocolLine;
use App\Domain\ProtocolLine\ProtocolLineIdentifier;
use App\Domain\Shared\AggregatedModel;
use App\Domain\Shared\UuidGenerator;
use App\Infrastructure\Laravel\Eloquent\Auth\ImpressionCast;
use Carbon\Carbon;
use Database\Factories\Domain\Event\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Throwable;
use function array_last;
use function count;

/**
 * @property int $id
 * @property string $name
 * @property string $description
 * @property Carbon $date
 * @property int $competition_id
 * @property string $file
 * @property bool $active
 * @property EventProcessingStatus $processing_status
 * @property string $processing_token
 * @property string|null $error_message
 * @property-read int $protocol_lines_count
 *
 * @property Impression $created
 * @property Impression $updated
 *
 * @property-read Competition|null $competition
 * @property-read Collection|ProtocolLine[] $protocolLines
 * @property-read Collection|Distance[] $distances
 * @property-read Collection|CupEvent[] $cups
 */
#[Fillable([
    'name', 'description', 'date'
])]
#[Table(name: 'events')]
class Event extends AggregatedModel
{
    /** @see EventFactory */
    use HasFactory;

    public function competition(): HasOne
    {
        return $this->hasOne(Competition::class, 'id', 'competition_id');
    }

    public function protocolLines(): HasManyThrough
    {
        return $this->hasManyThrough(ProtocolLine::class, Distance::class, 'event_id', 'distance_id', 'id', 'id');
    }

    public function distances(): HasMany
    {
        return $this->hasMany(Distance::class, 'event_id', 'id');
    }

    public function cups(): HasMany
    {
        return $this->hasMany(CupEvent::class);
    }

    public function disable(Impression $impression): void
    {
        $this->updated = $impression;
        $this->active = false;

        $this->recordThat(new EventDisabled($this));
    }

    public function updateInfo(UpdateInput $input, Impression $impression): void
    {
        $this->name = $input->info->name;
        $this->description = $input->info->description;
        $this->date = $input->info->date;
        $this->updated = $impression;

        $this->recordThat(new EventInfoUpdated($this));
    }

    public function updateProtocol(ProtocolUpdater $updater, Protocol $protocol, UuidGenerator $tokens, Impression $impression): void
    {
        $this->file = $updater->update($this, $protocol, $impression);
        $this->processing_status = EventProcessingStatus::PARSING;
        $this->processing_token = $tokens->generate();
        $this->error_message = null;
        $this->updated = $impression;

        $this->recordThat(new EventProtocolUpdated($this->id, $this->processing_token, $impression));
    }

    public function isParsing(string $token): bool
    {
        return $this->processing_token === $token && $this->processing_status === EventProcessingStatus::PARSING;
    }

    public function protocolResultsCleaned(string $token, Impression $impression, CupCacheInvalidator $invalidator): void
    {
        if ($this->cups->isNotEmpty()) {
            $invalidator->invalidate();
        }

        if (!$this->active || !$this->isParsing($token)) {
            return;
        }

        $this->updated = $impression;
        $this->recordThat(new EventProtocolCleaned($this->id, $token, $impression));
    }

    public function create(): void
    {
        $this->save();

        if ($this->processing_status === EventProcessingStatus::READY) {
            return;
        }

        $this->recordThat(new EventCreated($this));

        if ($this->processing_status === EventProcessingStatus::PARSING) {
            $this->recordThat(new EventParsingStarted($this->id, $this->processing_token, $this->created));
        }

        $this->save();
    }

    /** @return list<ProtocolLine> */
    public function parse(
        string $token,
        ProtocolParser $parser,
        ProtocolLinesFactory $linesFactory,
        Impression $impression,
    ): array {
        if (!$this->isParsing($token)) {
            return [];
        }

        try {
            $protocolLinesInputs = $parser->parse($this);
            $lines = $linesFactory->create($this, $protocolLinesInputs, $impression->by);

            if (count($lines) === 0) {
                throw new EventParsingError('Empty lines list.');
            }

            $this->updated = array_last($lines)->created;
            $this->processing_status = EventProcessingStatus::IDENTIFYING;

            $this->recordThat(new EventParsed($this->id, $token, $this->updated));
        } catch (EventParsingError|UnableToCreateProtocolLine $e) {
            $this->processing_status = EventProcessingStatus::PARSING_ERROR;
            $this->error_message = $e->getMessage();
            $lines = [];

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } catch (Throwable) {
            $this->processing_status = EventProcessingStatus::PARSING_ERROR;
            $this->error_message = 'Ошибка парсинга протокола. Свяжитесь с администратором.';
            $lines = [];

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } finally {
            $this->updated = $impression;
        }

        return $lines;
    }

    public function ident(
        string $token,
        ProtocolLineIdentifier $identifier,
        Impression $impression,
    ): void {
        if ($this->processing_token !== $token || $this->processing_status !== EventProcessingStatus::IDENTIFYING) {
            return;
        }

        try {
            $identifier->identify($this, $impression);
            $this->processing_status = EventProcessingStatus::FILLING_BIRTH_YEARS;

            $this->recordThat(new EventIdentified($this->id, $token, $impression));
        } catch (IdentifyingError $e) {
            $this->processing_status = EventProcessingStatus::IDENTIFYING_ERROR;
            $this->error_message = $e->getMessage();

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } catch (Throwable) {
            $this->processing_status = EventProcessingStatus::IDENTIFYING_ERROR;
            $this->error_message = 'Ошибка идентификации протокола. Свяжитесь с администратором.';

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } finally {
            $this->updated = $impression;
        }
    }

    public function fillBirthYears(
        string $token,
        EventPersonBirthYearUpdater $updater,
        Impression $impression,
    ): void {
        if ($this->processing_token !== $token || $this->processing_status !== EventProcessingStatus::FILLING_BIRTH_YEARS) {
            return;
        }

        try {
            $updater->update($this, $impression);
            $this->processing_status = EventProcessingStatus::REBUILDING_RANKS;

            $this->recordThat(new EventBirthYearsFilled($this->id, $token, $impression));
        } catch (Throwable) {
            $this->processing_status = EventProcessingStatus::FILLING_BIRTH_YEARS_ERROR;
            $this->error_message = 'Памылка запаўнення гадоў нараджэння. Звяжыцеся з адміністратарам.';

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } finally {
            $this->updated = $impression;
        }
    }

    public function updateRanks(
        string $token,
        EventPersonRankUpdater $updater,
        Impression $impression,
    ): void {
        if ($this->processing_token !== $token || $this->processing_status !== EventProcessingStatus::REBUILDING_RANKS) {
            return;
        }

        try {
            $updater->update($this, $impression);
            $this->processing_status = EventProcessingStatus::READY;

            $this->recordThat(new EventRanksUpdated($this->id, $token, $impression));
        } catch (RanksUpdatingError $e) {
            $this->processing_status = EventProcessingStatus::REBUILDING_RANKS_ERROR;
            $this->error_message = $e->getMessage();

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } catch (Throwable) {
            $this->processing_status = EventProcessingStatus::REBUILDING_RANKS_ERROR;
            $this->error_message = 'Ошибка обновления разрядов. Свяжитесь с администратором.';

            $this->recordThat(new EventProcessingFailed($this, $this->processing_status));
        } finally {
            $this->updated = $impression;
        }
    }

    protected function casts(): array
    {
        return [
            'date' => 'datetime:Y-m-d',
            'created' => ImpressionCast::class,
            'updated' => ImpressionCast::class,
            'processing_status' => EventProcessingStatus::class,
        ];
    }
}
