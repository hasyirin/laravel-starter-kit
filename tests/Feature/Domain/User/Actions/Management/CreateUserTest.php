<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Organization\Models\Branch;
use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Management\CreateUser;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\VerifyEmail;
use App\Domain\User\Support\Placement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

test('creating a user gives them a first profile with the placement', function (): void {
    $department = Department::factory()->create();
    $placement = new Placement(
        organizationId: $department->organization_id,
        branchId: Branch::factory()->for($department->organization)->create()->id,
        departmentId: $department->id,
        positionId: Position::factory()->forDepartment($department)->create()->id,
    );

    $user = CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'Ada Lovelace',
        email: 'ada@example.com',
        phone: '+60123456781',
        password: 'secret-password',
        placement: $placement,
    );

    expect($user->exists)->toBeTrue()
        ->and($user->name)->toBe('Ada Lovelace')
        ->and($user->email)->toBe('ada@example.com')
        ->and(Hash::check('secret-password', $user->password))->toBeTrue()
        ->and($user->profiles()->count())->toBe(1)
        ->and(Placement::of($user->profile()->first()))->toEqual($placement);
});

test('the first profile gets the given roles and permissions', function (): void {
    $this->seed(PermissionSeeder::class);
    Role::query()->create(['name' => 'editor']);

    $user = CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'Ada Lovelace',
        email: 'ada@example.com',
        phone: '+60123456782',
        password: 'secret-password',
        placement: new Placement,
        roles: ['editor'],
        permissions: ['internal.access'],
    );

    $profile = $user->profile()->first();
    expect($user->profiles()->count())->toBe(1)
        ->and($profile?->getRoleNames()->all())->toBe(['editor'])
        ->and($profile?->getPermissionNames()->all())->toBe(['internal.access']);
});

test('a refused bypass role leaves no user behind', function (): void {
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);

    expect(fn (): User => CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'Ada Lovelace',
        email: 'ada@example.com',
        phone: '+60123456783',
        password: 'secret-password',
        placement: new Placement,
        roles: [config()->string('system.roles.system-admin')],
    ))
        ->toThrow(AuthorizationException::class);

    $this->assertDatabaseMissing('users', ['email' => 'ada@example.com']);
});

test('a new user starts with an unverified phone number', function (): void {
    $user = CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'New Person',
        email: 'new.person@example.com',
        phone: '+60123456789',
        password: 'password',
        placement: new Placement,
    );

    expect($user->phone)->toBe('+60123456789')
        ->and($user->phone_verified_at)->toBeNull();
});

test('a new user gets a verification email', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    Notification::fake();

    $user = CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'New Person',
        email: 'new.person@example.com',
        phone: '+60123456789',
        password: 'password',
        placement: new Placement,
    );

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('a new user that an outer transaction rolls back gets no verification email', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    $actor = User::factory()->create();
    Event::fake([NotificationSent::class]);
    $create = fn (string $email): User => CreateUser::make()->execute(
        actor: $actor,
        name: 'New Person',
        email: $email,
        phone: null,
        password: 'password',
        placement: new Placement,
    );

    expect(fn (): mixed => DB::transaction(function () use ($create): void {
        $create('rolled.back@example.com');

        throw new RuntimeException('A later step failed.');
    }))->toThrow(RuntimeException::class);

    $create('committed@example.com');

    Event::assertDispatchedTimes(NotificationSent::class, 1);
    Event::assertDispatched(fn (NotificationSent $event): bool => $event->notifiable instanceof User && $event->notifiable->email === 'committed@example.com');
});

test('a new user gets no verification email when email verification is off', function (): void {
    $this->disableFeature(Feature::EmailVerification);
    Notification::fake();

    $user = CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'New Person',
        email: 'new.person@example.com',
        phone: '+60123456789',
        password: 'password',
        placement: new Placement,
    );

    Notification::assertNotSentTo($user, VerifyEmail::class);
});

test('a refused new user gets no verification email', function (): void {
    Notification::fake();
    $this->seed([PermissionSeeder::class, SystemAdminRoleSeeder::class]);

    expect(fn (): User => CreateUser::make()->execute(
        actor: User::factory()->create(),
        name: 'New Admin',
        email: 'new.admin@example.com',
        phone: '+60123456789',
        password: 'password',
        placement: new Placement,
        roles: [config()->string('system.roles.system-admin')],
    ))->toThrow(AuthorizationException::class);

    Notification::assertNothingSent();
});
