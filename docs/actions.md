# Action Classes

An Action class holds one business operation, for example updating the information of a user. Livewire components, jobs, and commands call Action classes, so each operation lives in one place and every caller runs the same rules.

## Write an Action Class

Put the class in the Actions folder of its domain, for example `app/Domain/User/Actions/Settings/UpdateUserInformation.php`. Name it after the operation. Use the `Actionable` trait, and give the class one public `execute()` method with typed parameters:

```php
class UpdateUserInformation
{
    use Actionable;

    public function execute(User $user, string $name, string $email, #[\SensitiveParameter] ?string $phone): bool
    {
        $user->fill(['name' => $name, 'email' => $email, 'phone' => $phone]);

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($user->isDirty('phone')) {
            $user->phone_verified_at = null;
        }

        $user->save();

        return $emailChanged;
    }
}
```

- An Action class takes models and plain values, not the request.
- An Action class never shows a toast, flashes the session, or redirects. Its caller does that.
- The caller validates the input and authorizes the user before it calls the Action class.
- Every caller, another Action class too, gets the Action class with `UpdateUserInformation::make()`. It comes from the container, so a test can swap it.
- Nothing takes an Action class or another class as a parameter or through a constructor. Get any other class where you use it, with `resolve()`, such as `resolve(DeletePasskey::class)`.
- Every Action class uses the trait, and a test fails when one does not. An Action class that implements a Fortify contract keeps the method name of the contract instead of `execute()`, for example `RegisterUser::create()`.

## Group Action Classes

Keep the Actions folder flat while a domain has few Action classes. When a domain has two or more clear groups, add group folders and put every Action class in one of them. The User domain has five groups:

| Group         | Holds                                               | Example                 |
| ------------- | --------------------------------------------------- | ----------------------- |
| Registration  | How a person becomes a user                         | `RegisterUser`          |
| Security      | How you prove who you are                           | `UpdatePassword`        |
| Settings      | Changes to your own user                            | `UpdateUserInformation` |
| Management    | Work that a user does on other users, by permission | `CreateUser`            |
| Impersonation | The start and the stop of an impersonation          | `StartImpersonation`    |

- Name a group after a topic, not after the area that calls it. An Action class stays in the Management group when a second area starts to call it.
- Give each Action class a name that is unique in its domain, for example `DeleteOtherUser` in the Management group and `DeleteUser` in the Settings group.
- Use `User` before the object in a name only when the operation is on another user, for example `VerifyUserEmail`.
- A group can hold one Action class. Add a second level only when a group is crowded itself.
- Put the test of an Action class in the same group folder under `tests/Feature/Domain`.

## Call an Action Class from a Component

A component validates the input, authorizes the user, calls an Action class for the work, and shows the result. Call the Action class with `make()`:

```php
public function save(): void
{
    /** @var User $user */
    $user = auth()->user();

    $this->validate($this->userInformationRules($user->id, phoneRequired: $this->phoneRequired));

    $emailChanged = UpdateUserInformation::make()->execute($user, $this->name, $this->email, $this->phone === '' ? null : $this->phone);

    Flux::toast(variant: 'success', text: __('user/settings.user_information.updated'));

    if ($emailChanged) {
        $this->sendVerificationLink($user);
    }
}
```

A component can still read data for its view without an Action class.

## Transactions

An Action class opens its own transaction when its writes must commit together, or when it locks a row with `lockForUpdate()`. It can also run inside the transaction of a caller: a form, a component, or another Action class. For example, `UpdateUser` calls `ChangeUserProfile` inside its own transaction. Laravel then makes a savepoint, and nothing commits until the outer transaction commits. See the Transactions section of [Livewire Components](livewire.md) for what this means for locks, exceptions, and models.

So write each Action class to work inside an outer transaction:

- Undo work outside the database in `afterRollBack()`, inside the transaction. A file that the Action class writes to a disk itself is an example. A catch block around the own transaction does not run when a later step of the caller fails. Media files need no callback. The kit's `MediaObserver` removes the files of a new media on a rollback. It deletes the files of a deleted media only after the commit (kit ADR-0023).
- Know that a rollback resets the database, not the models in memory. Most callers stop after a failure: the request shows an error, a failed job loads its models again, and Livewire loads a model property again on each request. So a changed model needs no care in most code.
- Put a model back only when its caller keeps using it after a rollback. This happens when the caller catches the exception and stays on the page, goes on with the next record in a loop, or tries the transaction again. Then call `ModelSnapshot::restoreOnRollBack()` as the first step in the transaction, or load the model again with `fresh()`. Laravel runs rollback callbacks oldest first, so a plain snapshot in `afterRollBack()` is wrong when two operations change one model. The helper lets the earliest snapshot win.
- The `Transition` base class takes a snapshot because a component stays on the page after a failed step. Without it, the page shows the new state of a step that did not happen. An Action class that a form calls needs none: `transaction()` of `App\Livewire\Form` takes a snapshot of each public or protected model property of the form. For example, `LetterForm` keeps the new letter on the page after a taken reference number. Without the snapshot, the letter keeps the id of a row that rolled back, and the next request cannot find it.
- Start mail, jobs, and other effects after the commit, with `afterCommit()` or `Illuminate\Contracts\Queue\ShouldQueueAfterCommit`. `SaveLetter` deletes the images that the letter no longer uses in `afterCommit()`.
- If an Action class changes the signed-in user's password through another instance, refresh the signed-in user in `afterCommit()`. Otherwise the session ends at the user's next request. `UpdateUser` refreshes `$actor` this way. See [Routes and access areas](routing.md).
- Do not catch an exception inside a transaction to continue. Let it go out, so the whole operation rolls back. The only safe place to catch it is around code that opened its own nested transaction, because that savepoint has rolled back. Give that reason in a comment.
- Keep `ACTIVITYLOG_BUFFER_ENABLED` off. With the buffer on, the audit log keeps its entries in memory and writes them when the request or the job ends. It does not watch rollbacks, so it also writes the entries of a transaction that rolled back. The audit log then shows changes that never happened.

## State Steps

A state step needs no Action class, because its transition class holds the work: the checks in `reason()` and the changes in `apply()`. A component runs the step with its own `transitionTo()`, which only checks the permission and shows toasts. An Action class calls `$model->state->transitionTo()` only when the step is one part of a bigger operation. If a component calls such an Action class and the step fails, the component still shows the same toasts. Its `exception()` hook catches the failure. See [Workflows](workflows.md).
