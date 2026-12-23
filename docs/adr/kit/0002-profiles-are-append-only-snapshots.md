# Profiles Are Append-Only Snapshots

A profile records a user's placement, roles, and permissions at one point in time. Other records show the profile that was active then, for example the position on an act. So the kit never changes a profile: a change creates a new profile, and the newest one is active. See **Profiles** in the README for the rules.

## Considered Options

- **A stored `ended_at` column**: rejected. It gives plain reads and can end a profile without a successor, but each change needs an insert and an update. `Profile::withEndedAt()` derives the end from the next profile's creation time, so each change stays one insert. To end a profile without a successor, create a profile with no placement and no roles.
- **Spatie's deferred role assignment**: rejected. For an unsaved model, Spatie attaches the roles in a `saved` listener. `DatabaseSeeder` turns model events off, so seeded profiles lost their roles without an error. `HasFrozenRoles` attaches them in its own `save()` instead.
- **A cascade when a role is deleted**: rejected, because it would change old profiles. The kit soft-deletes the role instead, so old profiles keep it.
- **No delete while any profile has the role**: rejected. The kit did this at first. A role that was given once could then never be deleted, because its old profiles stay.

## Consequences

- `Role::delete()` throws while a user holds the role, through the active profile or a direct grant. A deactivated user counts, because staff can activate them again. A deleted user does not count, because nobody can change their roles.
- A deleted role gives no access, and no list or role picker shows it. The audit entry of an old profile shows it with a mark.
- A deleted role cannot be restored. A new role can take its name.
