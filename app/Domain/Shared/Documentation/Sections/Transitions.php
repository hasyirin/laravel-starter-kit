<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Sections;

use App\Domain\Shared\Common\Policies\Policy;
use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\MarkdownTable;
use App\Domain\Shared\Documentation\Support\StateGraph;

class Transitions implements Section
{
    public function render(array $options): string
    {
        $graph = StateGraph::fromOptions($options);
        $states = $graph->states();

        $rows = collect($graph->steps())->map(function (array $step) use ($graph, $states): array {
            $permission = $graph->permission($step['step']);

            return [
                $step['from'] === null ? 'Any state' : $states[$step['from']] ?? $step['from'],
                $states[$step['to']] ?? $step['to'],
                $step['step'],
                match (true) {
                    $permission !== null => "`{$permission}`",
                    $graph->policy() instanceof Policy => 'Not in config/system.php',
                    default => 'No policy',
                },
                $permission === null ? '' : implode(', ', $graph->roles($permission)),
            ];
        })->all();

        $table = MarkdownTable::render(['From', 'To', 'Step', 'Permission', 'Roles'], $rows);

        return collect([$table, $graph->bypassNote()])->filter()->implode("\n\n");
    }
}
