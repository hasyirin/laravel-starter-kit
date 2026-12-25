<div class="min-w-56">
    <span>{{ $change['field'] }}:</span>
    @if($change['old'] !== '')
        <del class="inline-block text-zinc-500 line-through dark:text-zinc-400">
            <span class="sr-only">{{ __('common/audit.old') }}:&nbsp;</span>
            {{ str($change['old'])->limit(40)->value() }}
        </del>
    @endif
    @if($change['new'] !== '')
        <ins class="inline-block font-bold no-underline">
            <span class="sr-only">{{ __('common/audit.new') }}:&nbsp;</span>
            {{ str($change['new'])->limit(40)->value() }}
        </ins>
    @endif
</div>
