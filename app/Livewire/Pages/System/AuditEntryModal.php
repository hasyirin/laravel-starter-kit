<?php

declare(strict_types=1);

namespace App\Livewire\Pages\System;

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Common\Support\AuditLog;
use App\Livewire\Pages\Shared\AuditEntryModal as Modal;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Activity;

class AuditEntryModal extends Modal
{
    protected function authorizeLog(): void
    {
        $this->authorize(config()->string('system.permissions.system.logs.audits.view'));
    }

    protected function descriptionWithoutChanges(Activity $entry): ?string
    {
        return AuditLog::descriptionWithoutChanges($entry);
    }

    protected function showsLetter(): bool
    {
        return true;
    }

    protected function find(int $id): Activity
    {
        return AuditEntry::query()->with(['media', 'causer' => fn (MorphTo $causer): MorphTo => $causer->withTrashed()])->findOrFail($id);
    }
}
