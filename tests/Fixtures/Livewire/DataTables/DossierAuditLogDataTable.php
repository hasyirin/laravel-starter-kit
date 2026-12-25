<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\DataTables;

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Domain\Shared\Common\Support\AuditLog;
use App\Livewire\DataTables\AuditLogDataTable;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Livewire\PlainAuditEntryModal;

class DossierAuditLogDataTable extends AuditLogDataTable
{
    /**
     * @return Builder<covariant Activity>
     */
    protected function query(): Builder
    {
        return AuditEntry::query()->with(['causer', 'subject'])->where('subject_type', 'dossier')->latest('id');
    }

    protected function modal(): string
    {
        return PlainAuditEntryModal::class;
    }

    /**
     * @return array<string, string>
     */
    protected function events(): array
    {
        return AuditLog::events('dossier');
    }
}
