<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Local\Examples;

use Flux\Flux;
use Illuminate\Contracts\View\View;

class Modal extends \App\Livewire\Modal
{
    public string $name = '';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required']];
    }

    public function updatedName(): void
    {
        $this->validateOnly('name');
    }

    public function save(): void
    {
        $this->ensureEnabled();

        $this->validate();

        $this->reset('name');

        Flux::toast(variant: 'success', text: __('docs.examples.modal.saved'));

        $this->close();
    }

    public function render(): View
    {
        return view('livewire.pages.local.examples.modal');
    }
}
