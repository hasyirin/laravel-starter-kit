---
paths:
  - 'app/Domain/**/Models/*.php'
---

# Models

## Order model members
Order model members like this:
1. `$fillable`
2. `$hidden`
3. `$attributes`
4. `casts()`
5. `newFactory()`
6. Relationships
7. Other methods
8. Attribute accessors and mutators (methods that return `Attribute`)

## Extend the shared base Model
Extend `App\Domain\Shared\Common\Models\Model`, give its table `softDeletesTz()`, and add a morph alias for it in `EloquentServiceProvider`. If the model must extend another class, such as `Authenticatable` or a Spatie model, use the traits in `Shared/Common/Concerns/Models` instead. If a route binds such a model by its integer key, also use `RejectsMalformedRouteKey`. Do not use `RejectsMalformedRouteKey` together with `HasUuids` or `HasUlids`: the traits collide. A model that extends this base class needs an integer key, because the audit log stores its id in the bigint column `activity_log.subject_id`. A model in a kit morph relation also needs an integer key, because the polymorphic id columns of the kit tables are bigints.

## Use model properties, not Laravel 13 attributes
Declare `$fillable`, `$hidden`, `$guarded`, `$visible`, and `$appends` as properties, not as class attributes such as `#[Fillable]` or `#[Hidden]`.

## Document columns with @property docblocks
Add a `@property` docblock for each column the model adds, typed as its cast returns it. Type dates as `CarbonImmutable`, not `Carbon`.

## Prefer accessors over getter methods
Give a value that a model gets from its columns or relations as an accessor. An accessor is a method that returns `Attribute`, and you read it as a property, such as `$profile->name` or `$action->actor_name`. Do not write a getter method such as `actorName()`. Write a method only when the value takes arguments or changes data.

## Keep system flags out of $fillable
Keep system-controlled flags such as `is_owner` and `is_system` out of `$fillable`. Default them to `false` in `$attributes`, cast them to `boolean`, and set them only with `forceFill()` or inside `unguarded()`.

## Link models and factories both ways
Put a model's factory in the sibling `Factories` folder. The model's `newFactory()` returns `XFactory::new()`, and the factory sets `protected $model = X::class`.

## Put model event logic in an observer
Put model event logic in an observer in the `Observers` folder of the model's context. Attach each observer where the model's code looks for it, so that no second observer runs. On a kit model, use `#[ObservedBy(XObserver::class)]`, not `booted()`. On a package model, use the package's config key, such as `media-library.media_observer`. Enforce invariants in the observer by throwing a `LogicException` with a full-sentence message.

## Give a model media through the kit
Implement `App\Domain\Shared\Common\Contracts\Models\HasMedia` and use `App\Domain\Shared\Common\Concerns\Models\InteractsWithMedia`, not Spatie's `HasMedia` and `InteractsWithMedia`. The kit's trait makes the `preview` conversion that the file upload shows, and it takes enum cases as collection names. A model that writes its own `registerMediaConversions()` adds the `preview` again. Add each media collection as a case of `App\Domain\Shared\Media\Enums\MediaCollection`, not as a string or a model constant. Spatie's `toMediaCollection()` takes only a string, so give it the case's `->value`. Add a Livewire upload with `addMediaFromUpload()`, not `addMediaFromStream()`. With `addMediaFromStream()`, Media Library keeps the temp file of a file that it refuses.

## Record who acted on a record with laravel-actor
Record who did something to a record that users work on, such as who approved an application, with `act()` from `Hasyirin\Actor\Concerns\InteractsWithActions`. Do not use columns such as `approved_by` on such a record. Add each kind of action as a case of `App\Domain\Shared\Actor\Enums\Act`. Use `App\Domain\Shared\Actor\Concerns\InteractsWithPreparer` to record who created a record. Show an action with `<x-act>`. See `docs/components/act.md`. A log row records an event. After its write, the app changes only the fields that record what happened later, such as the end time of that event or the count of later events that the row stands for. It never changes the fields of the event that the row first recorded. Examples are entries of the audit, sign-in, API, and message logs. A log row keeps the actor of that event in a plain column, such as `impersonator_id` or `ended_by_id`.
