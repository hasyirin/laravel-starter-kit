<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Contracts\Policies\HasStepAccess;
use App\Domain\Shared\Common\Support\StepAccess;
use App\Domain\Shared\Documentation\Sections\Swimlanes;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\Models\Memo;
use Tests\Fixtures\Models\Ticket;
use Tests\Fixtures\Policies\StepAccessTicketPolicy;
use Tests\Fixtures\Policies\TicketPolicy;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

test('each lane holds the steps that one group of roles can do', function (): void {
    config([
        'system.permissions.bypass-authorization' => 'bypass-authorization',
        'system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS,
    ]);
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);
    Role::query()->create(['name' => 'reviewer'])->givePermissionTo(['internal.tickets.in-review', 'internal.tickets.returned']);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve']);

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        flowchart LR
            subgraph lane_1["approver"]
                in_review__approved["Approve"]
            end
            subgraph lane_2["reviewer"]
                open__in_review["In Review"]
                returned__in_review["In Review"]
                in_review__returned["Returned"]
            end
            subgraph lane_3["No role"]
                in_review__rejected["Rejected"]
            end
            open__in_review --> in_review__returned
            open__in_review --> in_review__approved
            open__in_review --> in_review__rejected
            returned__in_review --> in_review__returned
            returned__in_review --> in_review__approved
            returned__in_review --> in_review__rejected
            in_review__returned --> returned__in_review
        ```

        A role with `bypass-authorization` passes every check.
        MD);
});

test('a step that every other state can take has no arrows into it', function (): void {
    expect(new Swimlanes()->render(['model' => Memo::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        flowchart LR
            subgraph lane_1["No role"]
                draft__review["Review"]
                review__approved["Approved"]
                any_state__on_hold["On Hold (from any state)"]
                on_hold__draft["Draft"]
            end
            draft__review --> review__approved
            any_state__on_hold --> on_hold__draft
            on_hold__draft --> draft__review
        ```
        MD);
});

test('quotes in a lane name are escaped', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'lead "reviewer"'])->givePermissionTo(array_values(TicketPolicy::PERMISSIONS));

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toContain('subgraph lane_1["lead #quot;reviewer#quot;"]');
});

test('the lanes show the record owner, the roles and the system that the policy names', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'reviewer'])->givePermissionTo(['internal.tickets.returned']);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'Clerk'])->givePermissionTo(['internal.tickets.rejected']);
    Gate::policy(Ticket::class, StepAccessTicketPolicy::class);

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        flowchart LR
            subgraph lane_1["Record owner, reviewer"]
                open__in_review["In Review"]
                returned__in_review["In Review"]
            end
            subgraph lane_2["Clerk"]
                in_review__rejected["Rejected"]
            end
            subgraph lane_3["approver"]
                in_review__returned["Returned (current holder only)"]
            end
            subgraph lane_4["System"]
                in_review__approved["Approve"]
            end
            open__in_review --> in_review__returned
            open__in_review --> in_review__approved
            open__in_review --> in_review__rejected
            returned__in_review --> in_review__returned
            returned__in_review --> in_review__approved
            returned__in_review --> in_review__rejected
            in_review__returned --> returned__in_review
        ```
        MD);
});

test('a step from any state that only the current holder can do shows both notes', function (): void {
    config(['system.permissions.internal.memos' => ['on-hold' => 'internal.memos.on-hold']]);
    Gate::policy(Memo::class, new class extends TicketPolicy implements HasStepAccess
    {
        protected static ?string $model = Memo::class;

        /**
         * @return array<string, StepAccess>
         */
        public function stepAccess(): array
        {
            return [
                'review' => StepAccess::owner(),
                'on-hold' => StepAccess::holder('on-hold'),
                'draft' => StepAccess::system(),
            ];
        }
    }::class);

    expect(new Swimlanes()->render(['model' => Memo::class, 'field' => 'state']))->toBe(<<<'MD'
        ```mermaid
        flowchart LR
            subgraph lane_1["Record owner"]
                draft__review["Review"]
            end
            subgraph lane_2["System"]
                on_hold__draft["Draft"]
            end
            subgraph lane_3["No role"]
                review__approved["Approved"]
                any_state__on_hold["On Hold (from any state, current holder only)"]
            end
            draft__review --> review__approved
            any_state__on_hold --> on_hold__draft
            on_hold__draft --> draft__review
        ```
        MD);
});

test('a step for the current holder and other roles names the holder roles in its note', function (): void {
    config(['system.permissions.internal.tickets' => [...TicketPolicy::PERMISSIONS, 'archive' => 'internal.tickets.archive']]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'clerk'])->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'inspector'])->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'lead'])->givePermissionTo(['internal.tickets.in-review', 'internal.tickets.approve', 'internal.tickets.returned', 'internal.tickets.rejected']);
    Gate::policy(Ticket::class, new class extends StepAccessTicketPolicy
    {
        public function stepAccess(): array
        {
            return [
                'in-review' => [StepAccess::permission('in-review'), StepAccess::holder('approve')],
                'returned' => [StepAccess::holder('rejected'), StepAccess::permission('returned')],
                'approve' => [StepAccess::owner(), StepAccess::holder('archive')],
            ];
        }
    }::class);

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toContain(<<<'MD'
                subgraph lane_1["Record owner"]
                    in_review__approved["Approve"]
                end
                subgraph lane_2["lead"]
                    in_review__returned["Returned"]
                    in_review__rejected["Rejected"]
                end
                subgraph lane_3["lead, clerk, inspector"]
                    open__in_review["In Review (current holder only: clerk, inspector)"]
                    returned__in_review["In Review (current holder only: clerk, inspector)"]
                end
            MD);
});

test('a step from any state for the current holder and another role names both notes', function (): void {
    config(['system.permissions.internal.memos' => ['on-hold' => 'internal.memos.on-hold', 'draft' => 'internal.memos.draft']]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'inspector'])->givePermissionTo(['internal.memos.on-hold']);
    Role::query()->create(['name' => 'lead'])->givePermissionTo(['internal.memos.draft']);
    Gate::policy(Memo::class, new class extends TicketPolicy implements HasStepAccess
    {
        protected static ?string $model = Memo::class;

        public function stepAccess(): array
        {
            return ['on-hold' => [StepAccess::permission('draft'), StepAccess::holder('on-hold')]];
        }
    }::class);

    expect(new Swimlanes()->render(['model' => Memo::class, 'field' => 'state']))
        ->toContain('any_state__on_hold["On Hold (from any state, current holder only: inspector)"]');
});

test('the lanes write their fixed text in the language of the section', function (): void {
    config(['system.permissions.internal.memos' => ['on-hold' => 'internal.memos.on-hold']]);
    Gate::policy(Memo::class, new class extends TicketPolicy implements HasStepAccess
    {
        protected static ?string $model = Memo::class;

        /**
         * @return array<string, StepAccess>
         */
        public function stepAccess(): array
        {
            return [
                'review' => StepAccess::owner(),
                'on-hold' => StepAccess::holder('on-hold'),
                'draft' => StepAccess::system(),
            ];
        }
    }::class);
    app()->setLocale('ms');

    expect(new Swimlanes()->render(['model' => Memo::class, 'field' => 'state', 'language' => 'ms']))
        ->toContain(
            'subgraph lane_1["Pemilik rekod"]',
            'subgraph lane_2["Sistem"]',
            'subgraph lane_3["Tiada peranan"]',
            'any_state__on_hold["On Hold (dari mana-mana status, pemegang semasa sahaja)"]',
        );
});

test('a step label replaces the step name in its box only when the section names its language', function (): void {
    trans()->addLines(['common/workflows.steps.approve' => 'Luluskan'], 'ms');
    app()->setLocale('ms');

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state', 'language' => 'ms']))->toContain('in_review__approved["Luluskan"]')
        ->and(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toContain('in_review__approved["Approve"]');
});

test('two roles with the same label get a lane each', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    trans()->addLines(['user/roles.clerk' => 'Clerk'], 'en');
    $systemClerk = new Role(['name' => 'clerk']);
    $systemClerk->is_system = true;
    $systemClerk->save();
    $systemClerk->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'Clerk'])->givePermissionTo(['internal.tickets.rejected']);

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toContain(<<<'MD'
            subgraph lane_1["Clerk"]
                in_review__approved["Approve"]
            end
            subgraph lane_2["Clerk"]
                in_review__rejected["Rejected"]
            end
        MD);
});

test('a role with the label System stays apart from the system', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'System'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, new class extends StepAccessTicketPolicy
    {
        /**
         * @return array<string, list<StepAccess>>
         */
        public function stepAccess(): array
        {
            return [
                'approve' => [StepAccess::owner(), StepAccess::permission('approve')],
                'returned' => [StepAccess::owner(), StepAccess::system()],
            ];
        }
    }::class);

    expect(new Swimlanes()->render(['model' => Ticket::class, 'field' => 'state']))->toContain(<<<'MD'
            subgraph lane_1["Record owner, System"]
                in_review__approved["Approve"]
            end
            subgraph lane_2["Record owner, System"]
                in_review__returned["Returned"]
            end
        MD);
});
