<?php

declare(strict_types=1);

use App\Domain\Shared\Documentation\Sections\StateDiagram;
use App\Domain\Shared\Documentation\Support\StateGraph;
use Tests\Fixtures\Models\Memo;
use Tests\Fixtures\Models\Ticket;

test('the diagram shows the states, the default state, the steps, and the final states', function (): void {
    expect(new StateDiagram()->render(['model' => Ticket::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        stateDiagram-v2
            state "Approved" as approved
            state "In Review" as in_review
            state "Open" as open
            state "Turned Down" as rejected
            state "Returned" as returned
            [*] --> open
            open --> in_review: in-review
            returned --> in_review: in-review
            in_review --> returned: returned
            in_review --> approved: approve
            in_review --> rejected: rejected
            approved --> [*]
            rejected --> [*]
        ```
        MD);
});

test('the steps that every other state can take collapse into one arrow from any state', function (): void {
    expect(new StateDiagram()->render(['model' => Memo::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        stateDiagram-v2
            state "Approved" as approved
            state "Draft" as draft
            state "On Hold" as on_hold
            state "Review" as review
            state "Any state" as any_state
            [*] --> draft
            draft --> review: review
            review --> approved: approved
            any_state --> on_hold: on-hold
            on_hold --> draft: draft
        ```
        MD);
});

test('a state section needs a model and its state field', function (array $options): void {
    expect(fn (): string => new StateDiagram()->render($options))->toThrow(InvalidArgumentException::class);
})->with([
    'no options' => [[]],
    'a class that is not a model' => [['model' => StateGraph::class, 'field' => 'state']],
    'a field that is not a state' => [['model' => Ticket::class, 'field' => 'title']],
]);

test('the diagram writes its fixed text in the language of the section', function (): void {
    app()->setLocale('ms');

    expect(new StateDiagram()->render(['model' => Memo::class, 'field' => 'state', 'language' => 'ms']))
        ->toContain('    state "Mana-mana status" as any_state');
});

test('a step label replaces the step name on its arrow only when the section names its language', function (): void {
    trans()->addLines(['common/workflows.steps.approve' => 'Luluskan'], 'ms');
    app()->setLocale('ms');

    expect(new StateDiagram()->render(['model' => Ticket::class, 'field' => 'state', 'language' => 'ms']))->toContain("    in_review --> approved: Luluskan\n")
        ->and(new StateDiagram()->render(['model' => Ticket::class, 'field' => 'state']))->toContain("    in_review --> approved: approve\n");
});

test('a step label with Mermaid characters gives one arrow line', function (): void {
    trans()->addLines(['common/workflows.steps.approve' => "Say \"yes\": now; #1 <b>\nnext"], 'en');

    expect(new StateDiagram()->render(['model' => Ticket::class, 'field' => 'state', 'language' => 'en']))
        ->toContain("\n    in_review --> approved: Say \"yes\"#58; now#59; #35;1 #60;b#62; next\n    in_review --> rejected: rejected\n");
});
