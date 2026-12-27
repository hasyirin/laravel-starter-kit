<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Sections;

use App\Domain\Shared\Common\Enums\StepAccessKind;
use App\Domain\Shared\Common\Support\StepAccess;
use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\StateGraph;

class Swimlanes implements Section
{
    private const string NO_ROLE = 'No role';

    private const int OWNER_LANES = 0;

    private const int ROLE_LANES = 1;

    private const int SYSTEM_LANE = 2;

    private const int NO_ROLE_LANE = 3;

    public function render(array $options): string
    {
        $graph = StateGraph::fromOptions($options);
        $steps = $graph->steps();
        $lanes = [];

        foreach ($steps as $step) {
            $actors = $graph->actors($step['step']);
            $name = $actors === [] ? self::NO_ROLE : collect($actors)->implode('label', ', ');
            $group = $this->group($graph->access($step['step']), $actors);
            $lanes["{$group}:{$name}"] ??= ['group' => $group, 'name' => $name, 'steps' => []];
            $lanes["{$group}:{$name}"]['steps'][] = $step;
        }

        $lanes = collect($lanes)
            ->sort(fn (array $a, array $b): int => [$a['group'], $a['name']] <=> [$b['group'], $b['name']])
            ->values();

        $lines = ['```mermaid', 'flowchart LR'];

        foreach ($lanes as $index => $lane) {
            $lines[] = '    subgraph lane_'.($index + 1).'["'.StateGraph::quote($lane['name']).'"]';

            foreach ($lane['steps'] as $step) {
                $lines[] = '        '.$this->id($step).'["'.StateGraph::quote($this->label($graph, $step, $graph->actors($step['step']))).'"]';
            }

            $lines[] = '    end';
        }

        foreach ($steps as $from) {
            foreach ($steps as $to) {
                if ($to['from'] !== null && $from['to'] === $to['from']) {
                    $lines[] = '    '.$this->id($from).' --> '.$this->id($to);
                }
            }
        }

        $lines[] = '```';

        return collect([implode("\n", $lines), $graph->bypassNote()])->filter()->implode("\n\n");
    }

    /**
     * @param  list<StepAccess>  $access
     * @param  list<array{label: string, holder: bool}>  $actors
     */
    private function group(array $access, array $actors): int
    {
        $kinds = collect($access)->pluck('kind');

        return match (true) {
            $kinds->contains(StepAccessKind::Owner) => self::OWNER_LANES,
            $actors === [] => self::NO_ROLE_LANE,
            $kinds->contains(StepAccessKind::System) && count($actors) === 1 => self::SYSTEM_LANE,
            default => self::ROLE_LANES,
        };
    }

    /**
     * @param  array{from: string|null, to: string, step: string}  $step
     * @param  list<array{label: string, holder: bool}>  $actors
     */
    private function label(StateGraph $graph, array $step, array $actors): string
    {
        $notes = collect([
            $step['from'] === null ? 'from any state' : null,
            $this->holderNote($graph->access($step['step']), $actors),
        ])->filter();

        $label = str($step['step'])->headline()->value();

        if ($notes->isEmpty()) {
            return $label;
        }

        return "{$label} ({$notes->implode(', ')})";
    }

    /**
     * @param  list<StepAccess>  $access
     * @param  list<array{label: string, holder: bool}>  $actors
     */
    private function holderNote(array $access, array $actors): ?string
    {
        if ($access !== [] && collect($access)->every(fn (StepAccess $entry): bool => $entry->kind === StepAccessKind::Holder)) {
            return StateGraph::CURRENT_HOLDER;
        }

        $holders = collect($actors)->where('holder', true)->pluck('label');

        if ($holders->isEmpty()) {
            return null;
        }

        return StateGraph::CURRENT_HOLDER.': '.$holders->implode(', ');
    }

    /**
     * @param  array{from: string|null, to: string, step: string}  $step
     */
    private function id(array $step): string
    {
        return ($step['from'] ?? StateGraph::ANY)."__{$step['to']}";
    }
}
