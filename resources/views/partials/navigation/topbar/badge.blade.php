@php
    $colorClasses = match ($color) {
        'red' => 'text-red-700 dark:text-red-300',
        'orange' => 'text-orange-700 dark:text-orange-300',
        'amber' => 'text-amber-700 dark:text-amber-400',
        'yellow' => 'text-yellow-700 dark:text-yellow-400',
        'lime' => 'text-lime-700 dark:text-lime-400',
        'green' => 'text-green-700 dark:text-green-400',
        'emerald' => 'text-emerald-700 dark:text-emerald-400',
        'teal' => 'text-teal-700 dark:text-teal-400',
        'cyan' => 'text-cyan-700 dark:text-cyan-400',
        'sky' => 'text-sky-700 dark:text-sky-400',
        'blue' => 'text-blue-700 dark:text-blue-300',
        'indigo' => 'text-indigo-700 dark:text-indigo-300',
        'violet' => 'text-violet-700 dark:text-violet-300',
        'purple' => 'text-purple-700 dark:text-purple-300',
        'fuchsia' => 'text-fuchsia-700 dark:text-fuchsia-300',
        'pink' => 'text-pink-700 dark:text-pink-300',
        'rose' => 'text-rose-700 dark:text-rose-300',
        default => 'text-zinc-400',
    };
@endphp

<span class="ms-auto text-xs {{ $colorClasses }}">{{ $badge }}</span>
