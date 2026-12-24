# A Two-Factor Code Confirms Identity, and an App Can Hide the Password

A two-factor code is a kit confirmation method. The person types the code from their authenticator app. The method is available when the two-factor feature is on and the person has confirmed two-factor authentication. During an impersonation, the impersonator types their own code.

An app can hide the password from people who have a stronger method. `system.identity_confirmation.password_unless` lists confirmation methods. If the person at the browser can use any method in the list, the form does not show the password, and the password does not confirm. If the person can use none of them, the password stays, so nobody loses their only method. The default list is empty, so the password stays for everyone. The list can hold app methods, such as a new sign-in with MyDigital ID.

An action can also accept only some methods. `identityConfirmed()` and `ensureIdentityConfirmed()` take one method or a list of methods. An action whose list does not hold the password never accepts it. If the person can use no method in the list, the form says so. When the list holds the two-factor code and the two-factor feature is on, the form also tells the person to turn on two-factor authentication on the Security tab.

The form shows the password first when it shows it. The two-factor code comes next, then the passkey, then the methods of the app in the order of `system.identity_confirmation.methods`. The form shows one typed method at a time, and an icon switches between the password and the two-factor code. This changes [kit ADR-0029](0029-identity-confirmation-records-its-method.md), where the order of the list alone set the primary method.

## Considered Options

- **A recovery code also confirms**: rejected. The person at the form has already signed in. A recovery code is the last way through the sign-in, and each confirmation would use one up. A person who lost their authenticator and has no other method gets help from staff instead.
- **Skip the confirmation for a person with two-factor authentication**: rejected. Two-factor authentication at the sign-in proves nothing about the person at the browser hours later.
- **A true or false switch that hides the password for a person with two-factor authentication**: rejected. It cannot count a method of the app, such as MyDigital ID, as a reason to hide the password.
- **A switch for each action that applies the global rule**: rejected. A list of accepted methods covers it, and it reuses the argument that already takes one method.
- **The passkey first**: rejected. The password stays the method that most people know, so it comes first when the form shows it.

## Consequences

- A person who hid the password, has no passkey, and lost their authenticator cannot confirm. They cannot open the Security tab to turn off two-factor authentication. Staff with the permission for it reset the two-factor authentication of that user on the user page, after their own identity confirmation ([#106](https://github.com/hasyirin/laravel-starter-kit/issues/106)). Staff cannot reset their own there, so a reset always needs a second person. The reset ends no session, because the password does not change. The user gets an email.
- A confirmation by a two-factor code sets Laravel's confirmation time, so the `password.confirm` middleware of Fortify accepts it.
- The code check uses the two-factor provider of Fortify, which refuses a code that was already used. Wrong codes have their own limit of five a minute.
- An action that needs one method keeps working. One method is a list with one entry.
