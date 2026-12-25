<?php

declare(strict_types=1);

namespace Tests\Fixtures\Livewire\DataTables;

use App\Domain\Shared\Common\Models\AuditEntry;
use App\Livewire\DataTables\AuditLogDataTable;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\Livewire\PlainAuditEntryModal;

class ValuesAuditLogDataTable extends AuditLogDataTable
{
    /**
     * @return Builder<covariant Activity>
     */
    protected function query(): Builder
    {
        return AuditEntry::query()->with(['causer', 'subject'])->latest('id');
    }

    protected function modal(): string
    {
        return PlainAuditEntryModal::class;
    }

    protected function showsValues(): bool
    {
        return true;
    }
}
