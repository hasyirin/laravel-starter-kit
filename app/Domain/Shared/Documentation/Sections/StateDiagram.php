<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Sections;

use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\StateGraph;

class StateDiagram implements Section
{
    public function render(array $options): string
    {
        $graph = StateGraph::fromOptions($options);
        $states = $graph->states();
        $steps = $graph->steps();
        $default = $graph->default();

        $stateLines = collect($states)
            ->map(fn (string $label, string $name): string => '    state "'.StateGraph::quote($label)."\" as {$name}")
            ->values()
            ->all();

        $stepLines = collect($steps)
            ->map(fn (array $step): string => '    '.($step['from'] ?? StateGraph::ANY)." --> {$step['to']}: {$this->arrowText($graph, $step['step'])}")
            ->all();

        $finalLines = collect($states)
            ->keys()
            ->diff(array_column($graph->transitions(), 'from'))
            ->map(fn (string $name): string => "    {$name} --> [*]")
            ->values()
            ->all();

        return implode("\n", [
            '```mermaid',
            'stateDiagram-v2',
            ...$stateLines,
            ...(in_array(null, array_column($steps, 'from'), true) ? ['    state "'.StateGraph::quote((string) __('docs.sections.any_state')).'" as '.StateGraph::ANY] : []),
            ...($default === null ? [] : ["    [*] --> {$default}"]),
            ...$stepLines,
            ...$finalLines,
            '```',
        ]);
    }

    private function arrowText(StateGraph $graph, string $step): string
    {
        $label = $graph->stepLabel($step);

        if ($label === null) {
            return $step;
        }

        return strtr($label, ['#' => '#35;', ';' => '#59;', ':' => '#58;', '<' => '#60;', '>' => '#62;', "\r\n" => ' ', "\r" => ' ', "\n" => ' ']);
    }
}
