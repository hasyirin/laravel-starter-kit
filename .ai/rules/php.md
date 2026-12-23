---
paths:
  - '**/*.php'
---

# Php

## Prefer collections over arrays
Use Laravel collections instead of plain arrays. When code must keep an array, such as a Livewire property or a return type, change it through a collection. Then turn it back with `->all()`, for example `collect($names)->reject(...)->values()->all()`. Do not change arrays with `array_filter()`, `array_map()`, `array_diff()`, or similar functions. A function that only reads an array is fine, such as `array_keys()`, `array_key_exists()`, or `array_search()`. So is `array_values()` around the `->all()` of a collection, when the return type is a `list`. Tests and config files can use every array function.

## Write comments in the spirit of ASD-STE100
Write each comment by the rules in `.ai/rules/md.md`: short sentences, one idea per sentence, the active voice, and common words. Keep code names exact.

## Return early with guard clauses
Check the edge cases first and return early, so the main path stays at the lowest indent. Do not wrap the main path in an `if`/`else`. Do not hide an edge case in a ternary, such as `return $self ? $locked : [];`; write `if (! $self) { return []; }` and then the main path. A ternary that gives the value itself or `null`, only to narrow its type, is fine. An example is `is_string($value) ? $value : null`.

## Write code that reads easily
Choose readable code over short code. Never nest ternaries: use guard clauses, `if` statements, or `match`. Give each step its own line instead of a long chain on one line. If a variable needs a docblock, such as `/** @var User $actor */`, and the line above it declares another variable, put an empty line between them.

## Choose by enum case with match
When an enum method gives a result for each case, use `match ($this)`. Do not use `if ($this === self::X)`. Name every case in an arm. If cases give the same result, put them in one arm and separate them with commas. Do not repeat the same result in several arms. Prefer a shared arm to `default`: without `default`, PHPStan reports a new case that has no arm. Use `default` only when almost all cases of a large enum give the same result, and the shared arm would be long. A case that needs several steps of logic can keep its own `if`. Static methods are not part of this rule.

```php
return match ($this) {
    self::Sending => 'amber',
    self::Sent => 'green',
    self::Failed => 'red',
};
```

```php
return match ($this) {
    self::Internal, self::System => "{$this->value}.{$name}",
    self::Guest, self::App => $name,
};
```

## Name booleans without is
Name a boolean variable or parameter with the plain word, such as `$self`, `$unchanged`, or `$disabled`, not `$isSelf`. Name a method that returns a boolean in the same way, such as `editable()`, not `canChange()` or `isEditable()`. Keep the `is` or `has` prefix only in these cases:
- The plain word is already in use, by a fluent setter of the same name (`disabled()` sets the state, so `isDisabled()` reads it) or by a property.
- Without the prefix, the name reads like a getter or a noun. `hasRoute()` answers yes or no, but `route()` reads like it returns a route. If a plain word reads as yes or no, use it: `assignedToProfiles()`, not `hasProfiles()`.
- The method overrides a framework or package method, such as `hasRole()`, or sits beside methods of that shape, such as `hasVerifiedPhone()` next to `hasVerifiedEmail()`.
- The method tests its argument, such as `isDate($value)`. Without the prefix, `date($value)` reads like it returns a date.

Start a flag that shows a modal or another part of the page with `showing`. Then name the part, such as `$showingDeleteModal` or `$showingVerificationStep`. If the class name already names the part, such as `DeleteModal`, write only `$showing`. The name then does not repeat the class. Do not write `$deleteOpen` or `$verifying`: the first does not say what opens, and the second reads like a process.

## Name methods short, without repeating the class
Give each method and function the shortest name that is clear in its class. Leave out the words that the class name already says: `DeleteUserForm::delete()`, not `deleteUser()`, and `Preferences::save()`, not `updatePreferences()`. Add a noun only when the class does several things, such as `Security::updatePassword()` and `confirmTwoFactor()`. Keep a name that a framework or contract sets, such as a Livewire hook or `toResponse()`. A trait method becomes part of other classes, so name it for them, such as `userInformationRules()`. A global function, such as a helper in a Pest test file, keeps the words that make it unique.

## Mark secret parameters with #[SensitiveParameter]
A phone number, a password, a one-time code, and a password reset token are secrets. An API token, an SMS text, and an identity document number are secrets too. Add `#[SensitiveParameter]` to each parameter whose value can be a real secret at run time. An identity document number is, for example, a MyKad, passport, army, or police number. A stack trace then shows `SensitiveParameterValue` instead of the value, so the logs do not get it. Mark an interface parameter in the interface and in each class that implements it. Also mark promoted constructor parameters and closure parameters. Import the attribute with `use SensitiveParameter;`.

## Declare the return type in the signature
Declare the return type of each method in its signature. If the kit adds a method to a class that apps extend, an app can already have one of that name with no return type. Then write the type in a `@return` tag. PHP stops with a fatal error if a parent method declares a return type and the child method has none.
