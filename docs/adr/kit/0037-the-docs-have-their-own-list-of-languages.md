# The Docs Have Their Own List of Languages

`system.docs.languages` lists the languages of the module docs. It is separate from `system.languages`, which lists the languages of the screens. The first language in the list is the main docs language, and the default list has English only.

A generated section can name its language. A section that names no language uses the main docs language. It never uses the language of the app.

The docs in the main language stay in the folder of the module docs. A translation goes in a folder below it that has the code of the language as its name.

## Considered Options

- **Use `system.languages`**: rejected. The kit has Malay screens, so each app would also have to write Malay docs. An app can need two languages on its screens and one in its docs.
- **Use the language of the app for a section that names none**: rejected. The same command would then write different docs on two computers with a different `APP_LOCALE`.
- **Always keep the main docs in English**: rejected. A team that writes only Malay docs would then have an English copy that nobody reads.

## Consequences

- An app with an `APP_LOCALE` that is not English must generate its docs again. If it wants its docs in another language than English, it must first set `system.docs.languages`.
- An app that adds a docs language must also translate the labels of its states, roles, and permissions. A label without a translation shows in the fallback language. A step without a label shows its name.
- A change of the main docs language changes every section that names no language.
