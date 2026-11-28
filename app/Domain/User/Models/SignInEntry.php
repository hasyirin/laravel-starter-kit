<?php

declare(strict_types=1);

namespace App\Domain\User\Models;

use App\Domain\Shared\Common\Models\Model;
use App\Domain\User\Casts\AsSignInMethod;
use App\Domain\User\Casts\AsSignInResult;
use App\Domain\User\Contracts\Enums\IsSignInMethod;
use App\Domain\User\Contracts\Enums\IsSignInResult;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Factories\SignInEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property SignInEvent $event
 * @property IsSignInResult|null $result
 * @property IsSignInMethod|null $method
 * @property bool $two_factor
 * @property int|null $user_id
 * @property int|null $impersonator_id
 * @property int|null $ended_by_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $trace_id
 * @property-read User|null $user
 * @property-read User|null $impersonator
 * @property-read User|null $endedBy
 */
class SignInEntry extends Model
{
    /** @use HasFactory<SignInEntryFactory> */
    use HasFactory;

    protected $fillable = [
        'event',
        'result',
        'method',
        'two_factor',
        'user_id',
        'impersonator_id',
        'ended_by_id',
        'ip_address',
        'user_agent',
        'trace_id',
    ];

    protected function casts(): array
    {
        return [
            'event' => SignInEvent::class,
            'result' => AsSignInResult::class,
            'method' => AsSignInMethod::class,
            'two_factor' => 'boolean',
        ];
    }

    protected static function newFactory(): SignInEntryFactory
    {
        return SignInEntryFactory::new();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id')->withTrashed();
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesToArray(): array
    {
        $attributes = collect(parent::attributesToArray());

        // The casts read a known value as an enum case and an unknown value as null.
        // toArray() and the archive of pruned entries keep the stored text.
        $stored = collect($this->getAttributes())
            ->only(['result', 'method'])
            ->intersectByKeys($attributes);

        return $attributes
            ->merge($stored)
            ->all();
    }

    protected function shouldLogEvent(string $eventName): bool
    {
        // The sign-in log is a log of its own, so its rows stay out of the audit log.
        return false;
    }
}
