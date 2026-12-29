<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Domain\Shared\Common\Models\Model;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $notebook_id
 * @property string|null $parcel_id
 * @property string $title
 * @property string|null $type
 * @property bool $hidden
 * @property bool $locked
 * @property Notebook $notebook
 * @property Parcel|null $parcel
 */
#[Table(name: 'fixture_notes')]
class Note extends Model
{
    protected $fillable = [
        'notebook_id',
        'parcel_id',
        'title',
        'hidden',
        'locked',
    ];

    /**
     * @return BelongsTo<Notebook, $this>
     */
    public function notebook(): BelongsTo
    {
        return $this->belongsTo(Notebook::class);
    }

    /**
     * @return BelongsTo<Parcel, $this>
     */
    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    protected function casts(): array
    {
        return [
            'hidden' => 'boolean',
            'locked' => 'boolean',
        ];
    }
}
