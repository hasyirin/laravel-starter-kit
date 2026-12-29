# Identity Confirmation for an Action Happens in a Dialog and the Action Continues

When an action needs identity confirmation, a dialog opens on the page of the action, over the modal or table dialog of the action. A confirmation method that confirms on the page, such as a password or a passkey, confirms in that dialog. The action then continues, and the user does not click again. A confirmation method that sends the person to an identity provider outside the app keeps the waiting action in the session. When the person comes back to the page, the action continues. The Security tab keeps the confirm page, because it guards a whole page and not one action.

Before, each action sent the person to the confirm page and back. The modal closed, and the person had to start the action again.

## Considered Options

- **The confirm page for each action**: rejected. This was the old flow. The state of the modal is lost, and the person clicks the action a second time.
- **The modal opens, the confirm page confirms, and the action continues on return**: rejected. Each confirmation leaves the page, also for a password. Each action must then keep its state in the session and restore it, and a table action must be restored on each confirmation, not only for an identity provider.
- **The modal itself changes to the confirmation step**: rejected. A table dialog and a plain button have no modal of their own, so they would need a second mechanism.
- **The dialog has its own markup for each method**: rejected. An app would write two views for each method, one for the page and one for the dialog.
- **The dialog keeps the waiting action from the data of its event**: rejected. The browser could then choose the method that the server calls.
- **After an identity provider, the modal opens again and the person clicks again**: rejected. In an app where an identity provider is the only method of most users, the second click stays for most confirmations.

## Consequences

- The confirm page and the dialog show the same form. Each method has one view.
- The name of the waiting action comes only from server code. The event that ends the dialog only asks the action to run again. The action runs from its first line and checks its authorization and the confirmation in the session again, so the event alone cannot run it.
- The check inside the action is the protection, not the dialog. A browser can call the action directly, so each action keeps its own check, as it did with the confirm page.
- The filter of [kit ADR-0029](0029-identity-confirmation-records-its-method.md) for the method that an action needs applies to the dialog as well as to the confirm page. The action checks the method again.
- A wrong password counts against one limit for the person at the browser, in the dialog and on the confirm page. During impersonation, that person is the impersonator.
- The add-passkey dialog confirms before it opens, because the passkey registration routes need a fresh confirmation from the `password.confirm` middleware.
- A waiting action for an identity provider lasts 10 minutes at most and runs once. It runs only when a confirmation newer than the waiting action exists, and it runs in a Livewire request, not in the GET request of the return.
- After an identity provider refuses, the person can confirm on the confirm page. A confirmation there by any method that the action accepts lets the waiting action continue, while it is still valid.
- The confirm step of two-factor setup also continues after an identity provider. The person returns to the code step with the same secret, and types a new code, because the session keeps no code. On every other page load, the Security tab removes an unconfirmed secret. Before the confirmation lasted only 10 minutes, the setup started again.
- An app that calls the identity confirmation of a component gives the name of the action. An app enum of methods says whether its method sends the person to an identity provider.
