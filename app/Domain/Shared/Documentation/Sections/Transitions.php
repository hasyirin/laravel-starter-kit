<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Sections;

use App\Domain\Shared\Common\Policies\Policy;
use App\Domain\Shared\Common\Support\StepAccess;
use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\MarkdownTable;
use App\Domain\Shared\Documentation\Support\StateGraph;

class Transitions implements Section
{
    public function render(array $options): string
    {
        $graph = StateGraph::fromOptions($options);
        $states = $graph->states();

        $rows = collect($graph->steps())->map(fn (array $step): array => [
            $step['from'] === null ? (string) __('docs.sections.any_state') : $states[$step['from']] ?? $step['from'],
            $states[$step['to']] ?? $step['to'],
            $graph->stepLabel($step['step']) ?? $step['step'],
            $this->permission($graph, $step['step']),
            collect($graph->actors($step['step']))
                ->map(fn (array $actor): string => $actor['holder'] ? "{$actor['label']} (".__('docs.sections.current_holder').')' : $actor['label'])
                ->implode(', '),
        ])->all();

        $table = MarkdownTable::render([
            (string) __('docs.sections.from'),
            (string) __('docs.sections.to'),
            (string) __('docs.sections.step'),
            (string) __('docs.sections.permission'),
            (string) __('docs.sections.roles'),
        ], $rows);

        return collect([$table, $graph->bypassNote()])->filter()->implode("\n\n");
    }

    private function permission(StateGraph $graph, string $step): string
    {
        $access = $graph->access($step);

        if ($access !== []) {
            return collect($access)
                ->map(fn (StepAccess $entry): ?string => $entry->ability === null ? null : $graph->permission($entry->ability))
                ->filter()
                ->unique()
                ->map(fn (string $permission): string => "`{$permission}`")
                ->implode(', ');
        }

        $permission = $graph->permission($step);

        return match (true) {
            $permission !== null => "`{$permission}`",
            $graph->policy() instanceof Policy => (string) __('docs.sections.not_in_config'),
            default => (string) __('docs.sections.no_policy'),
        };
    }
}
