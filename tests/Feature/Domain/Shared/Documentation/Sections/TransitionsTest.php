<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\StepAccess;
use App\Domain\Shared\Documentation\Sections\Transitions;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\Models\Memo;
use Tests\Fixtures\Models\Ticket;
use Tests\Fixtures\Policies\StepAccessTicketPolicy;
use Tests\Fixtures\Policies\TicketPolicy;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;
use Tests\Fixtures\States\Memo\MemoState;

test('the table shows the permission and the roles of each step', function (): void {
    config([
        'system.permissions.bypass-authorization' => 'bypass-authorization',
        'system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS,
    ]);
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);
    Role::query()->create(['name' => 'reviewer'])->givePermissionTo(['internal.tickets.in-review', 'internal.tickets.returned']);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve', 'internal.tickets.rejected']);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| From +\| To +\| Step +\| Permission +\| Roles +\|$/m')
        ->toMatch('/^\| Open +\| In Review +\| in-review +\| `internal\.tickets\.in-review` +\| reviewer +\|$/m')
        ->toMatch('/^\| Returned +\| In Review +\| in-review +\| `internal\.tickets\.in-review` +\| reviewer +\|$/m')
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| `internal\.tickets\.approve` +\| approver +\|$/m')
        ->toMatch('/^\| In Review +\| Turned Down +\| rejected +\| `internal\.tickets\.rejected` +\| approver +\|$/m')
        ->toEndWith('A role with `bypass-authorization` passes every check.');
});

test('the table shows one row from any state for a step that every other state can take', function (): void {
    expect(new Transitions()->render(['model' => Memo::class, 'field' => 'state']))
        ->toMatch('/^\| Any state +\| On Hold +\| on-hold +\| No policy +\| +\|$/m')
        ->toMatch('/^\| On Hold +\| Draft +\| draft +\| No policy +\| +\|$/m')
        ->not->toMatch('/^\| (Draft|Review|Approved) +\| On Hold /m');
});

test('the table marks a step whose permission is not in the config', function (): void {
    config(['system.permissions.internal.tickets' => Arr::except(TicketPolicy::PERMISSIONS, 'rejected')]);
    $this->seed(PermissionSeeder::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| In Review +\| Turned Down +\| rejected +\| Not in config\/system\.php +\| +\|$/m')
        ->not->toContain('passes every check');
});

test('the table shows the permission and the roles that the policy names for a step', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'reviewer'])->givePermissionTo(['internal.tickets.returned']);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, StepAccessTicketPolicy::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| Open +\| In Review +\| in-review +\| `internal\.tickets\.returned` +\| Record owner, reviewer +\|$/m')
        ->toMatch('/^\| Returned +\| In Review +\| in-review +\| `internal\.tickets\.returned` +\| Record owner, reviewer +\|$/m');
});

test('the table shows the record owner and the system as the roles of a step', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'clerk'])->givePermissionTo(['internal.tickets.approve', 'internal.tickets.returned']);
    Role::query()->create(['name' => 'lead'])->givePermissionTo(['internal.tickets.approve', 'internal.tickets.rejected']);
    Gate::policy(Ticket::class, new class extends StepAccessTicketPolicy
    {
        public function stepAccess(): array
        {
            return [
                'in-review' => StepAccess::owner(),
                'approve' => [StepAccess::system(), StepAccess::permission('approve'), StepAccess::owner(), StepAccess::permission('rejected'), StepAccess::permission('approve')],
            ];
        }
    }::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| Open +\| In Review +\| in-review +\| +\| Record owner +\|$/m')
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| `internal\.tickets\.approve`, `internal\.tickets\.rejected` +\| Record owner, clerk, lead, System +\|$/m');
});

test('the table marks a step that only the current holder can do', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'lead'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, StepAccessTicketPolicy::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| In Review +\| Returned +\| returned +\| `internal\.tickets\.approve` +\| approver \(current holder only\), lead \(current holder only\) +\|$/m')
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| +\| System +\|$/m');
});

test('a role that a permission of the step gives shows without the holder note', function (array $access, string $permission, string $roles): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'lead'])->givePermissionTo(['internal.tickets.approve', 'internal.tickets.rejected']);
    Role::query()->create(['name' => 'clerk'])->givePermissionTo(['internal.tickets.approve']);
    $policy = new class extends StepAccessTicketPolicy
    {
        /**
         * @var array<string, StepAccess|list<StepAccess>>
         */
        public static array $access = [];

        public function stepAccess(): array
        {
            return self::$access;
        }
    };
    $policy::$access = ['approve' => $access];
    Gate::policy(Ticket::class, $policy::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toContain("| In Review | Approved    | approve   | {$permission} | {$roles} |");
})->with([
    'holder first' => [fn (): array => [StepAccess::holder('approve'), StepAccess::permission('rejected')], '`internal.tickets.approve`, `internal.tickets.rejected`', 'clerk (current holder only), lead'],
    'permission first' => [fn (): array => [StepAccess::permission('rejected'), StepAccess::holder('approve')], '`internal.tickets.rejected`, `internal.tickets.approve`', 'lead, clerk (current holder only)'],
]);

test('a step that the policy does not name keeps the permission of its own name', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.rejected']);
    Gate::policy(Ticket::class, StepAccessTicketPolicy::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| In Review +\| Turned Down +\| rejected +\| `internal\.tickets\.rejected` +\| approver +\|$/m');
});

test('a policy that names a wrong step or ability makes the section fail', function (array $access, string $message): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $policy = new class extends StepAccessTicketPolicy
    {
        /**
         * @var array<string, StepAccess|list<StepAccess>>
         */
        public static array $access = [];

        public function stepAccess(): array
        {
            return self::$access;
        }
    };
    $policy::$access = $access;
    Gate::policy(Ticket::class, $policy::class);

    expect(fn (): string => new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'unknown step' => [fn (): array => ['closed' => StepAccess::system()], 'but [closed] is not one'],
    'unknown ability' => [fn (): array => ['approve' => [StepAccess::owner(), StepAccess::holder('archive')]], '[archive] of [approve] has none at [system.permissions.internal.tickets.archive]'],
    'empty list' => [fn (): array => ['approve' => []], 'but [approve] has none'],
]);

test('a policy can name the steps of another state column of its model', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $model = new class extends Ticket
    {
        protected function casts(): array
        {
            return [...parent::casts(), 'stage' => MemoState::class];
        }
    };
    Gate::policy($model::class, new class extends StepAccessTicketPolicy
    {
        public function stepAccess(): array
        {
            return [...parent::stepAccess(), 'on-hold' => StepAccess::system()];
        }
    }::class);

    expect(new Transitions()->render(['model' => $model::class, 'field' => 'state']))->toMatch('/^\| In Review +\| Approved +\| approve +\| +\| System +\|$/m')
        ->and(new Transitions()->render(['model' => $model::class, 'field' => 'stage']))->toMatch('/^\| Any state +\| On Hold +\| on-hold +\| +\| System +\|$/m');
});

test('the table writes its fixed text in the language of the section', function (): void {
    config([
        'system.permissions.bypass-authorization' => 'bypass-authorization',
        'system.permissions.internal.tickets' => Arr::except(TicketPolicy::PERMISSIONS, 'rejected'),
    ]);
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);
    Role::query()->create(['name' => 'reviewer'])->givePermissionTo(['internal.tickets.returned']);
    Role::query()->create(['name' => 'approver'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, StepAccessTicketPolicy::class);
    app()->setLocale('ms');

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state', 'language' => 'ms']))
        ->toMatch('/^\| Dari +\| Ke +\| Langkah +\| Akses +\| Peranan +\|$/m')
        ->toMatch('/^\| Open +\| In Review +\| in-review +\| `internal\.tickets\.returned` +\| Pemilik rekod, reviewer +\|$/m')
        ->toMatch('/^\| In Review +\| Returned +\| returned +\| `internal\.tickets\.approve` +\| approver \(pemegang semasa sahaja\) +\|$/m')
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| +\| Sistem +\|$/m')
        ->toMatch('/^\| In Review +\| Turned Down +\| rejected +\| Tiada dalam config\/system\.php +\| +\|$/m')
        ->toEndWith('Peranan dengan `bypass-authorization` melepasi setiap semakan.')
        ->and(new Transitions()->render(['model' => Memo::class, 'field' => 'state', 'language' => 'ms']))
        ->toMatch('/^\| Mana-mana status +\| On Hold +\| on-hold +\| Tiada policy +\| +\|$/m');
});

test('the table shows the step label only when the section names a language that has it', function (array $lines, array $options, string $step): void {
    collect($lines)->each(fn (string $line, string $language) => trans()->addLines(['common/workflows.steps.approve' => $line], $language));
    app()->setLocale('ms');

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state', ...$options]))
        ->toMatch("/^\\| In Review +\\| Approved +\\| {$step} +\\|/m");
})->with([
    'a label in the language of the section' => [['ms' => 'Luluskan'], ['language' => 'ms'], 'Luluskan'],
    'a section without a language' => [['ms' => 'Luluskan'], [], 'approve'],
    'a label in English only' => [['en' => 'Approve it'], ['language' => 'ms'], 'approve'],
]);

test('two roles with the same label stay two roles of a step', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    trans()->addLines(['user/roles.clerk' => 'Clerk'], 'en');
    $systemClerk = new Role(['name' => 'clerk']);
    $systemClerk->is_system = true;
    $systemClerk->save();
    $systemClerk->givePermissionTo(['internal.tickets.approve']);
    Role::query()->create(['name' => 'Clerk'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, new class extends StepAccessTicketPolicy
    {
        /**
         * @return array<string, StepAccess>
         */
        public function stepAccess(): array
        {
            return ['approve' => StepAccess::permission('approve')];
        }
    }::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| `internal\.tickets\.approve` +\| Clerk, Clerk +\|$/m');
});

test('of two roles with the same label, only the one that gets the step as holder has the holder note', function (): void {
    config(['system.permissions.internal.tickets' => TicketPolicy::PERMISSIONS]);
    $this->seed(PermissionSeeder::class);
    trans()->addLines(['user/roles.clerk' => 'Clerk'], 'en');
    $systemClerk = new Role(['name' => 'clerk']);
    $systemClerk->is_system = true;
    $systemClerk->save();
    $systemClerk->givePermissionTo(['internal.tickets.rejected']);
    Role::query()->create(['name' => 'Clerk'])->givePermissionTo(['internal.tickets.approve']);
    Gate::policy(Ticket::class, new class extends StepAccessTicketPolicy
    {
        /**
         * @return array<string, list<StepAccess>>
         */
        public function stepAccess(): array
        {
            return ['approve' => [StepAccess::permission('rejected'), StepAccess::holder('approve')]];
        }
    }::class);

    expect(new Transitions()->render(['model' => Ticket::class, 'field' => 'state']))
        ->toMatch('/^\| In Review +\| Approved +\| approve +\| `internal\.tickets\.rejected`, `internal\.tickets\.approve` +\| Clerk, Clerk \(current holder only\) +\|$/m');
});
