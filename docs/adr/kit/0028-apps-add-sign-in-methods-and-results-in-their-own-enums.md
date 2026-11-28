# Apps Add Sign-in Methods and Results in Their Own Enums

The sign-in methods and sign-in results of the kit are enums in kit files. An app adds its own methods and results in enums of its own, and lists those enums in the config next to the kit enums. An app does not add cases to the kit enums, because each later pull from the kit then conflicts in those files.

An app needs this when it signs users in through an identity provider outside the app, for example with Laravel Socialite. It also needs this when it refuses a sign-in for a reason of its own, for example staff without two-factor authentication. The kit does not depend on Socialite or on any identity provider.

## Considered Options

- **The app adds cases to the kit enums**: rejected. Each pull from the kit conflicts in those files.
- **Plain strings with labels in a lang file**: rejected. Code then has no typed value, and a result has no color.
- **A registry that a service provider fills**: rejected. The kit already lists letter types in the config. One pattern is easier to find.
- **The route alone gives the method**: rejected. An app can sign users in through one identity provider from several places: a callback route, a local stand-in route, and a registration step in a Livewire component. So app code names the method before the sign-in. The route of each listed enum is the fallback.

## Consequences

- A value is unique across the enums of one list. A method and a result can have the same value. A clash fails when the sign-in log is used, not when the app boots. Pages that do not use the log keep working. A kit test reads the real config, so the tests of the app find a clash before a deploy.
- Recording a method or a result whose enum is not listed fails. An entry then never holds a value that no enum can read.
- A stored value that no listed enum knows has no method or result in code. The log pages show the stored text, and the archive of pruned entries keeps it. So an app never changes the value of a case that has stored entries.
- An app keeps the labels of its own methods and results in its own lang files, because the sign-in log lang files are kit files.
- This adds to [kit ADR-0026](0026-one-sign-in-log-records-who-used-which-account.md). The sign-in log stays one log.
