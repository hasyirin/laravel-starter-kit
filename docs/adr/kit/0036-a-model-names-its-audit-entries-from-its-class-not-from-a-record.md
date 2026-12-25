# A Model Names Its Audit Entries from Its Class, Not from a Record

A model can give its own names to the events, fields, and values in its audit entries. The audit log asks a new, empty instance of the model for these names. It never asks the record that the entry is about. So the names also work for a deleted record, and the search can use the names of events without loading a record.

An event that belongs to no model has no class to ask, so this decision does not cover it.

## Considered Options

- **Ask the record of the entry**: rejected. A deleted record can give no names. The search has no record to ask, so it could not find an entry by the name of its event that the reader sees.
- **A central list of names for all models**: rejected. An app would keep a second list beside its models, and could forget to change it.
- **Store the name in the entry**: rejected. The name then stays in the language of the person who made the change, and a later correction does not reach old entries.

## Consequences

- A model cannot choose a name from the data of the record. For example, a field that means different things for different types of a record gets one name.
- A name must depend only on the event, the field, or the value, and on the language of the reader. If the code behind a name fails, the page of the audit log fails.
- A model without its own names keeps the names of the kit.
- When a model changes a name, all old entries show the new name.
