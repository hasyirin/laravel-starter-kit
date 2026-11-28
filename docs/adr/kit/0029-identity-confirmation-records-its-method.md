# Identity Confirmation Records Its Method

Before a sensitive action, the user gives identity confirmation. The kit gives two confirmation methods: a passkey and a password. An app adds its own methods in enums of its own, and lists those enums in the config next to the kit enum, as [kit ADR-0028](0028-apps-add-sign-in-methods-and-results-in-their-own-enums.md) does for sign-in methods. The order of the list sets the primary method and the fallbacks. The confirm page shows only the methods that the person at the browser can use.

Each confirmation also records which method gave it. So an action can need a confirmation by one method in particular. For example, an app can let a user without a password set one only after a new sign-in with an identity provider outside the app.

## Considered Options

- **Confirmation methods are sign-in methods**: rejected. A two-factor code can confirm identity, but it is not a way to sign in. Each kind has its own contract and its own list.
- **One session value for the last method**: rejected. A second confirmation writes over the first. Laravel and Fortify also write their own confirmation time without a method. Then the last method is wrong.
- **The list holds single cases, not enum classes**: rejected. It gives a finer order, but it is a second config pattern next to the sign-in lists. An app turns off passkeys with the passkeys feature.
- **A passkey confirms during impersonation**: rejected. A passkey belongs to one account, so it can only prove the impersonated user. The impersonator gives the confirmation, so the kit refuses a passkey during impersonation.

## Consequences

- Laravel's confirmation time stays, with its session key and its route. So the `password.confirm` middleware of Fortify accepts each method.
- A confirmation that Laravel or a package wrote without a method counts as a plain confirmation only. An action that needs one method does not accept it.
- The method that an action needs goes on the confirm page as a filter of what the page shows. The action checks the method again, so the filter grants nothing.
- A method whose enum is not listed fails when it records a confirmation.
- All methods use the one timeout of Laravel.
