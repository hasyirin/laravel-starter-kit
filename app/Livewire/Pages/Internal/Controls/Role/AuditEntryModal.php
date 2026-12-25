<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Internal\Controls\Role;

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Permission\Models\Role;
use App\Livewire\Pages\Shared\AuditEntryModal as Modal;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Livewire\Attributes\Locked;
use Spatie\Activitylog\Models\Activity;

class AuditEntryModal extends Modal
{
    #[Locked]
    public Role $role;

    protected function authorizeLog(): void
    {
        $this->authorize('view', [$this->role, 'audit-log']);
    }

    protected function find(int $id): Activity
    {
        return AuditEntry::query()->with(['causer' => fn (MorphTo $causer): MorphTo => $causer->withTrashed()])->whereMorphedTo('subject', $this->role)->findOrFail($id);
    }
}
