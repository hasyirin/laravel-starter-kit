<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Domain\Shared\Common\Models\Model;
use Hasyirin\Address\Concerns\InteractsWithAddresses;
use Hasyirin\Address\Contracts\Addressable;
use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * @property int $id
 * @property string $name
 */
#[Table(name: 'fixture_venues')]
class Venue extends Model implements Addressable
{
    use InteractsWithAddresses;

    protected $fillable = [
        'name',
    ];
}
