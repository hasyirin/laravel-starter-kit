# Next Version

This file lists the work for the kit changes that have no version yet. At the release, it gets the name of the version.

## `signers()` Gets the Letter Source (#96)

Who: an app with a letter type that overrides `signers()`. Also an app with a form that calls `signerOptions()` of the trait `HandlesLetterFields`.

`LetterType::signers()` now gets the letter source as the third parameter. An override with two parameters stops PHP with a fatal error.

Do:

1. Find the overrides: `grep -rn 'function signers(Builder' app tests`. Skip the `LetterType` class of the kit.
2. Add the third parameter to each one. Import `Illuminate\Database\Eloquent\Model`.

Before:

```php
public function signers(Builder $users, User $printer): Builder
```

After:

```php
public function signers(Builder $users, User $printer, ?Model $source = null): Builder
```

3. If an app form calls `signerOptions()` of the trait `HandlesLetterFields`, pass the letter source or null as the second argument.

### If Your App Patched the Kit

This part is for an app that added one of the new methods itself, before the kit had it.

1. In a conflict in a kit file, take the kit version.
2. Compare each override in the letter types of the app with the kit signature.

The new methods of `LetterType`:

```php
public static function signerQuery(User $printer, bool $acrossOrganizations)
public function creatableByHand()
public function deletable()
public function extraDefaults(Model $source, User $user)
public function numbered(Letter $letter, Model $source, User $printer)
```

The new methods of `WordLetterType`:

```php
public function templateFor(?Model $source)
public function templates()
public function requiresEveryFieldPlace()
```

The new method of `Field`:

```php
public function description(string $description): static
```
