<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Domain\Shared\Common\Contracts\Models\HasAuditLabels;
use App\Domain\Shared\Common\Models\Model;
use Illuminate\Database\Eloquent\Attributes\Table;
use SensitiveParameter;
use Tests\Fixtures\Enums\Folder;
use Tests\Fixtures\Enums\HtmlLabelSignInResult;
use Tests\Fixtures\Enums\Plan;
use Tests\Fixtures\Enums\Status;
use Tests\Fixtures\Enums\Urgency;

/**
 * @property int $id
 * @property string $name
 * @property string|null $code
 */
#[Table(name: 'fixture_dossiers')]
class Dossier extends Model implements HasAuditLabels
{
    protected $fillable = [
        'name',
        'code',
    ];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'urgency' => Urgency::class,
            'plan' => Plan::class,
            'result' => HtmlLabelSignInResult::class,
            'folder' => Folder::class,
        ];
    }

    public function auditEvents(): array
    {
        return [
            'created' => 'Opened',
            'sealed' => 'Sealed',
        ];
    }

    public function auditFieldLabel(string $field): ?string
    {
        return match ($field) {
            'code' => 'reference',
            default => null,
        };
    }

    public function auditValueLabel(string $field, #[SensitiveParameter] mixed $value): ?string
    {
        return match (true) {
            $value === null => 'Nothing',
            $field === 'code' && $value === 'A-1' => 'Alpha one',
            $field === 'status' && $value === 'draft' => 'Not yet sent',
            default => null,
        };
    }
}
