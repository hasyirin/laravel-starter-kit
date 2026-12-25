<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Shared;

use App\Livewire\Modal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Spatie\Activitylog\Models\Activity;

abstract class AuditEntryModal extends Modal
{
    #[Locked]
    public ?Activity $entry = null;

    abstract protected function authorizeLog(): void;

    abstract protected function find(int $id): Activity;

    /**
     * An app overrides this to describe an entry without changed fields, such as an event that keeps its details in the properties.
     * A registered event brings its own text through IsAuditEvent.
     *
     * @return string|null
     */
    protected function descriptionWithoutChanges(Activity $entry)
    {
        return null;
    }

    /**
     * An app overrides this to show the letter data and images of a printed manual letter.
     *
     * @return bool
     */
    protected function showsLetter()
    {
        return false;
    }

    public function mount(): void
    {
        $this->authorizeLog();
    }

    #[On('show')]
    public function show(?int $id = null): void
    {
        $this->authorizeLog();

        abort_if($id === null, 404);

        $this->entry = $this->find($id);

        parent::show();
    }

    public function render(): View
    {
        return view('livewire.pages.shared.audit-entry-modal', [
            'description' => $this->entry instanceof Activity ? $this->descriptionWithoutChanges($this->entry) : null,
            'showsLetter' => $this->showsLetter(),
        ]);
    }
}
