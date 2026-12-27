# Permissions

The app checks access with permissions, and a role is a set of permissions. See [Profiles](#profiles) for where a user gets them.

## Profiles

A profile (`App\Domain\User\Models\Profile`) records the placement (organization, department, position, and branch), roles, and permissions of a user. A user can have many profiles, and the newest one is active.

A user has the roles and permissions of their active profile, plus any given to the user directly. The checks and lists on a user, such as `hasRole()` and `getPermissionNames()`, count both. The `role()` and `permission()` query scopes count both too.

The kit itself gives access only through profiles. So its user pages do not show a direct grant, and its audit log does not record one. See [kit ADR-0007](../adr/kit/0007-access-comes-from-the-active-profile-and-direct-grants.md).

Profiles are snapshots. You cannot update or delete a profile. To change any of its values, create a new profile. See [kit ADR-0002](../adr/kit/0002-profiles-are-append-only-snapshots.md) and [kit ADR-0003](../adr/kit/0003-user-is-the-actor-with-a-profile-snapshot.md).

- `withEndedAt()` adds `ended_at`, the creation time of the next profile of the user.
- The department and the branch must belong to the organization of the profile. The position must belong to the organization and to the department.
- Give a profile its roles and permissions before its first save, because they cannot change after that.
- Old profiles do not stop the delete of a role. See [Delete a Role](#delete-a-role).

## Add a Permission

1. Add the permission to `permissions` in `config/system.php`. Give it a key path that matches its name, for example `internal.controls.roles.view`.
2. Run `php artisan db:seed --class="App\Domain\Shared\Permission\Seeders\PermissionSeeder"`. It creates the new permission and deletes the permissions that are no longer in the config. Do not run all the seeders after the first install, because `UserSeeder` creates the default users.
3. Check the permission in a policy that extends `Policy`. `Policy::path()` builds the config key of a permission from the root, the policy prefix, the plural model name, and the ability. For example, `RolePolicy` checks `internal.controls.roles.view` for the `view` ability.

## Add a Role

Add the role to `RoleSeeder::data()`, or to the `data()` method of a seeder that extends `RoleSeeder`. Add a new role seeder to `system.update_seeders` in `config/system.php`, so that each update and the first install run it. `php artisan docs:generate` runs every seeder that extends `RoleSeeder`, so the permission matrix shows its roles. It finds them in each Seeders folder under `app/` and in `database/seeders`. Each role lists permission patterns and exceptions, and `*` matches any text. `RoleSeeder` only adds permissions to a role, so the changes that people make in production stay.

The seeders create the system roles (`roles.is_system`). Nobody can rename or delete a system role.

## Delete a Role

You can delete a role only when no user holds it, through the active profile or a direct grant. A deactivated user holds their roles too, because staff can activate them again. A deleted user does not. Remove a direct grant before you delete its role. See [kit ADR-0002](../adr/kit/0002-profiles-are-append-only-snapshots.md) and [kit ADR-0007](../adr/kit/0007-access-comes-from-the-active-profile-and-direct-grants.md).

The delete is a soft delete (`roles.deleted_at`), so old profiles keep the role:

- A deleted role gives no access, and no list or role picker shows it. Its page gives 404.
- It keeps its permissions. Nobody can restore it, but a new role can take its name.
- The audit entry of an old profile shows it with a "(deleted)" mark.
- A role that any profile has, old or active, cannot be force deleted.

If your app pulls this change from the kit, do these steps:

1. Run the migration. Its rollback stops while a deleted role exists, because the rollback would make deleted roles active again. Delete those rows for good first, or keep the migration. `forceDelete()` refuses a role that any profile has, so delete the rows from the roles table directly. Old profiles then lose those roles from their history.
2. Add `whereNull('deleted_at')` to your own validation rules and raw queries on the roles table.
3. Use `roles()->withTrashed()` where you show the roles of an old profile.
4. Remove each direct grant of a role before you delete the role.

## Bypass

A user with `bypass-authorization` passes every check, because `AppServiceProvider` checks it in `Gate::before`. The `system-admin` role has this permission.

An API client is not a `User`, so `Gate::before` gives no answer for it, and it has no roles and no permissions. Its API token has scopes instead. See [API](../api.md#scopes).

## Permission Matrix

The roles that `RoleSeeder` and the seeders that extend it create, and the permissions of each role. `php artisan docs:generate` writes this table.

<!-- generated:permission-matrix -->

| Permission                                       | Label                                                         | System Administrator |
|--------------------------------------------------|---------------------------------------------------------------|----------------------|
| `bypass-authorization`                           | Bypass authorization                                          | ✓                    |
| `internal.access`                                | Internal > Access                                             | ✓                    |
| `internal.controls.roles.view-any`               | Internal > Controls > Roles > View any                        | ✓                    |
| `internal.controls.roles.view`                   | Internal > Controls > Roles > View                            | ✓                    |
| `internal.controls.roles.create`                 | Internal > Controls > Roles > Create                          | ✓                    |
| `internal.controls.roles.update`                 | Internal > Controls > Roles > Update                          | ✓                    |
| `internal.controls.roles.update-permissions`     | Internal > Controls > Roles > Update permissions              | ✓                    |
| `internal.controls.roles.delete`                 | Internal > Controls > Roles > Delete                          | ✓                    |
| `internal.controls.roles.view-audit-log`         | Internal > Controls > Roles > View audit log                  | ✓                    |
| `internal.controls.users.view-any`               | Internal > Controls > Users > View any                        | ✓                    |
| `internal.controls.users.view`                   | Internal > Controls > Users > View                            | ✓                    |
| `internal.controls.users.create`                 | Internal > Controls > Users > Create                          | ✓                    |
| `internal.controls.users.update`                 | Internal > Controls > Users > Update                          | ✓                    |
| `internal.controls.users.update-permissions`     | Internal > Controls > Users > Update permissions              | ✓                    |
| `internal.controls.users.update-roles`           | Internal > Controls > Users > Update roles                    | ✓                    |
| `internal.controls.users.update-sessions`        | Internal > Controls > Users > End sessions                    | ✓                    |
| `internal.controls.users.update-status`          | Internal > Controls > Users > Deactivate and activate users   | ✓                    |
| `internal.controls.users.update-two-factor`      | Internal > Controls > Users > Reset two-factor authentication | ✓                    |
| `internal.controls.users.delete`                 | Internal > Controls > Users > Delete                          | ✓                    |
| `internal.controls.users.impersonate`            | Internal > Controls > Users > Impersonate                     | ✓                    |
| `internal.controls.users.view-audit-log`         | Internal > Controls > Users > View audit log                  | ✓                    |
| `internal.controls.users.view-sign-in-log`       | Internal > Controls > Users > View sign-in log                | ✓                    |
| `internal.controls.organizations.view-any`       | Internal > Controls > Organizations > View any                | ✓                    |
| `internal.controls.organizations.view`           | Internal > Controls > Organizations > View                    | ✓                    |
| `internal.controls.organizations.create`         | Internal > Controls > Organizations > Create                  | ✓                    |
| `internal.controls.organizations.update`         | Internal > Controls > Organizations > Update                  | ✓                    |
| `internal.controls.organizations.delete`         | Internal > Controls > Organizations > Delete                  | ✓                    |
| `internal.controls.organizations.view-audit-log` | Internal > Controls > Organizations > View audit log          | ✓                    |
| `internal.controls.geography.view-any`           | Internal > Controls > Geography > View any                    | ✓                    |
| `internal.controls.geography.view`               | Internal > Controls > Geography > View                        | ✓                    |
| `internal.controls.geography.create`             | Internal > Controls > Geography > Create                      | ✓                    |
| `internal.controls.geography.update`             | Internal > Controls > Geography > Update                      | ✓                    |
| `internal.controls.geography.delete`             | Internal > Controls > Geography > Delete                      | ✓                    |
| `internal.controls.geography.view-audit-log`     | Internal > Controls > Geography > View audit log              | ✓                    |
| `internal.controls.letterheads.view-any`         | Internal > Controls > Letterheads > View any                  | ✓                    |
| `internal.controls.letterheads.view`             | Internal > Controls > Letterheads > View                      | ✓                    |
| `internal.controls.letterheads.create`           | Internal > Controls > Letterheads > Create                    | ✓                    |
| `internal.controls.letterheads.update`           | Internal > Controls > Letterheads > Update                    | ✓                    |
| `internal.controls.letterheads.delete`           | Internal > Controls > Letterheads > Delete                    | ✓                    |
| `system.access`                                  | System > Access                                               | ✓                    |
| `system.horizon.view`                            | System > Horizon > View                                       | ✓                    |
| `system.api-clients.view-any`                    | System > API clients > View any                               | ✓                    |
| `system.api-clients.view`                        | System > API clients > View                                   | ✓                    |
| `system.api-clients.create`                      | System > API clients > Create                                 | ✓                    |
| `system.api-clients.update`                      | System > API clients > Update                                 | ✓                    |
| `system.api-clients.delete`                      | System > API clients > Delete                                 | ✓                    |
| `system.api-clients.view-audit-log`              | System > API clients > View audit log                         | ✓                    |
| `system.logs.audits.view`                        | System > Logs > Audit log > View                              | ✓                    |
| `system.logs.messages.view`                      | System > Logs > Message log > View                            | ✓                    |
| `system.logs.messages.resend`                    | System > Logs > Message log > Resend                          | ✓                    |
| `system.logs.api.view`                           | System > Logs > API log > View                                | ✓                    |
| `system.logs.sign-ins.view`                      | System > Logs > Sign-in log > View                            | ✓                    |
| `system.letters.compose`                         | System > Letters > Compose                                    | ✓                    |

A role with `bypass-authorization` passes every check.

<!-- /generated:permission-matrix -->

## Rules

The names of the tests in `tests/Feature/Domain/Shared/Permission`. A failing test fails the build, so each rule is true.

<!-- generated:test-rules path="tests/Feature/Domain/Shared/Permission" -->

### CreateRole

- a new role gets the web guard and its permissions
- a new role is logged once with its permissions
- a new role can take the name of a deleted role
- bypass-authorization cannot be given without bypass
- bypass-authorization can be given with bypass

### DeleteRole

- a role is deleted
- a role with bypass-authorization cannot be deleted without bypass

### UpdateRole

- the name and the permissions change in one logged update
- a change to the permissions alone is logged
- nothing is logged when nothing changes
- the permissions stay when they are not given
- a role with bypass-authorization cannot be changed without bypass
- bypass-authorization cannot be added without bypass
- bypass-authorization cannot be removed from a role that you hold
- during an impersonation bypass-authorization cannot be removed from a role that the impersonator holds
- during an impersonation bypass-authorization can be removed from a role that neither user holds
- an impersonator who no longer exists does not stop the removal of bypass-authorization
- bypass-authorization can be removed from another role with bypass

### HasFrozenRoles

- a model keeps the roles and permissions that it gets before its first save
- a model keeps the roles and permissions from every call before its first save
- syncing before the first save replaces the roles and permissions given before
- saving a model with roles returns false when a listener stops the save
- a model is not saved when one of its roles does not exist
- the roles and permissions of a model cannot change after its first save
- roles and permissions cannot be removed even before the first save

### HasPermissions

- a user has the permissions of their active profile
- a user does not have the permissions of an inactive profile
- the permission helpers and scopes count the direct grants and the active profile
- the permissions through roles count the direct grants and the active profile
- a user can get and lose permissions directly

### HasRoles

- a user has the roles of their active profile
- a user does not have the roles of an inactive profile
- the role helpers and scopes count the direct grants and the active profile
- a user can get and lose roles directly

### Role

- a new role is not a system role
- the label of a system role is translated
- the label of a role that is not a system role is its name
- role changes are recorded in the audit log
- the audit entry of a role leaves out its guard name
- a role knows when a profile holds it
- is_system cannot be mass assigned
- a system role cannot be renamed
- a system role cannot be deleted
- other attributes of a system role can be updated
- a role that is not a system role can be renamed and deleted
- a role is deleted after it is taken from every user
- a role that the active profile of a user has cannot be deleted
- a role that a user has as a direct grant cannot be deleted
- a role that a deactivated user holds cannot be deleted
- a role that only a deleted user holds can be deleted
- a role that the newest profile of a user dropped is not held
- a role that only a deactivated user has as a direct grant is held
- a role is held exactly when the role scope finds a user who holds it
- a deleted role is not held by a restored user who still has it
- the profiles of a force deleted user do not keep a role from being deleted
- an old profile keeps a deleted role
- a deleted role keeps its permissions
- a deleted role gives no access
- a deleted role cannot be restored
- a new role can take the name of a deleted role
- two live roles cannot share a name and guard
- a role that any profile has cannot be force deleted
- a role cannot be assigned to a profile
- a role cannot be removed from a profile
- a role that a profile has cannot be synced to other models
- a role cannot be synced to a profile
- a role that no profile has can be synced to users

### RolePolicy

- view any needs the view-any permission
- view needs the view-any or view permission
- having a role does not let a user view it
- viewing a type needs the view permission for that type
- create needs the create permission
- creating a type needs the update permission for that type
- update needs the update permission
- the name of a system role cannot be updated
- updating a type needs the update permission for that type
- delete needs the delete permission
- a system role cannot be deleted

### PermissionSeeder

- seeding creates every permission in the config
- seeding twice does not duplicate permissions
- seeding removes permissions that are no longer in the config

### RoleSeeder

- seeding creates the system-admin role as a system role, with only the bypass-authorization permission
- seeding gives the system-admin role the bypass permission that the config names
- seeding leaves out permissions that match an except pattern
- seeding keeps permissions that were given to a role later
- seeding reuses an existing role with the same name

### PermissionTree

- a resource holds its abilities as permissions
- a permission directly under a group is listed on the group
- a one-segment permission is listed at the root
- a missing label falls back to the headline
- a node with only an access permission is a group

<!-- /generated:test-rules -->
