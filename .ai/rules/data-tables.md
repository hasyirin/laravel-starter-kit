---
paths:
  - 'app/Livewire/DataTables/**'
  - 'app/Livewire/Pages/**'
  - 'resources/views/livewire/**'
---

# Data Tables

## Show yes or no with a boolean column, and more with a badge
If a column shows only yes or no, use `IconColumn::make('is_owner')->boolean()`, labelled with the property's name, for example "Owner". Do not turn it into a text badge column with a `state()` that returns a label or null.

If a column shows more than yes or no, use a text badge column. Examples are a status, a kind, and a count. The Resend column of the message log is one: it shows "Resend", "Resent 2 times", or both.

## Show a list of records in a DataTable
Show a list of records in a DataTable. On a public page that lists few records, use `<x-card-list>` instead (see `docs/components/card-list.md`). Use `flux:table` only for a form with rows, or for the few fixed rows inside one record. A list can be a plain list when the user sorts it by hand. It can also be a plain list when it shows groups with subtotals or children.
