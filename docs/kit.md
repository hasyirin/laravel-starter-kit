# Kit

This file records how the app relates to the kit. The kit ships it with empty tables and does not change it later, so the app owns it. In the kit itself, the tables stay empty.

## Rules

- Add a row to Kit Issues when the app files a kit issue, patches kit code, or works around a gap in the kit. File the kit issue first.
- Write "kit issue N" in a note at each patched place in the code. A search for "kit issue" then finds them all.
- The kit repository is public. Never name the app, its client, or its people in a kit issue. In a commit message of the app, write "kit issue N", not a link. A link puts a reference to the app on the public issue.
- When you pull the kit, check the state of each listed issue with `gh issue view N -R hasyirin/laravel-starter-kit --json state`. For each closed issue, do the step in "When the fix arrives". Then remove the row and its notes in the code.
- If the kit fix differs from the app patch, take the kit version, unless the app needs more. File a new kit issue for the rest.

## Kit Versions in This App

Add a row after each pull from the kit, in the merge commit.

| Date | Version or commit | What we did | What we skipped, and why |
| --- | --- | --- | --- |

## Kit Issues

| Kit issue | What this app does now (with file paths) | When the fix arrives |
| --- | --- | --- |

## Kit Files Changed on Purpose

Add a row when the app wants to differ from a kit file, with no kit issue. Remove the row when the difference goes away. Use this table to resolve a conflict in a pull.

| File | What differs | Why |
| --- | --- | --- |
