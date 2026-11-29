# One API Log Row Can Count Many Calls Without a Valid API Token

A call to the API without a valid API token gets its own row in the API log, up to a limit for each IP address in a minute. The default limit is 20 rows (`system.api_log.unauthenticated_rows_per_minute`). After the limit, one more row counts the rest of the calls of that IP address until the minute ends. That row keeps the fields of the first counted call, its call count goes up with each later call, and its update time is the time of the last call. A call with a valid API token always gets its own row. This replaces the sentence "Each row is one call" in [kit ADR-0020](0020-one-api-log-records-both-directions.md).

A call without a valid API token has a missing, unknown, expired, or revoked API token, or the API token of a deleted API client. Such a call can come from anybody on the internet, so one script could add millions of rows before retention removes them. The table would grow, the API log page would get slow, and the real calls would be hard to find.

## Considered Options

- **One row for each call, with a shorter retention for rows without an API client**: rejected. The table still grows without a limit inside the retention period, and the page is slow during an attack.
- **No row after the failed authentication limit applies**: rejected. A system administrator would not see how many calls an IP address made, or when the calls stopped.
- **No row for a path with no route**: rejected. Such calls show a scan of the API, and a system administrator needs to see the scan.
- **The same limit for calls with a valid API token**: rejected. The rate limit of each API client already limits its calls. Each call of a known API client is evidence for that API client, also a call that the API rejects.

## Consequences

- For each IP address, a minute of calls without a valid API token gives at most 21 rows. For example, 600 such calls in one minute give 20 rows and 1 row with a count of 580.
- The rows of a minute keep the evidence: the first 20 calls in full, and the number and the end time of the rest. They do not keep the URL, the status, or the user agent of each counted call.
- A log row now changes after its write, but only in the fields that record later events: the call count and the update time. The fields of the first call never change.
- The list and the dialog of the API log show the call count of a row that counts more than one call.
- A web server or a firewall can also limit these calls, but the kit does not depend on it.
