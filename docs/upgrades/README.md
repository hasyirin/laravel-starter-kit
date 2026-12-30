# Upgrades

This folder tells an app what it must do when it pulls a new version of the kit. An app pulls the kit from a git remote named template. Add the remote once:

```bash
git remote add template https://github.com/hasyirin/laravel-starter-kit.git
```

## Versions

A kit version is a git tag, such as kit-1.0.0. The three numbers mean:

| Number | Goes up when |
| --- | --- |
| First | An app must do something after the pull. |
| Second | The kit adds features. |
| Third | The kit fixes bugs. |

The tags kit-0.1.0 to kit-0.4.0 are steps before the first release. They have no file of their own. `docs/upgrades/kit-1.0.0.md` holds their work, and each entry names its first tag in the line "From:".

Only a version that needs work in an app has a file in this folder. `docs/upgrades/next.md` holds the work for the kit changes that have no version yet. At the release, the file gets the name of the version, and a new `docs/upgrades/next.md` starts. A release with entries in `docs/upgrades/next.md` raises the first number.

## Find the Version of the App

```bash
git fetch template --tags
git describe --tags --match 'kit-*'
```

The second command gives the last kit version in the app, for example kit-0.3.0-12-g1a2b3c4. If it gives no result, or a version below kit-1.0.0, do `docs/upgrades/kit-1.0.0.md`. Do only the entries that are newer than the version of the app. With no result, do all the entries.

## Find the Files to Do

```bash
git diff --name-only HEAD...template/main -- docs/upgrades
```

The command lists the files that the app has not pulled yet. After you pull the kit, read these files first. Do them in version order, by number and not by text. For example, kit-10.0.0 comes after kit-9.0.0. Do `docs/upgrades/next.md` last, and only when you merge template/main. When you merge a tag, skip it, because its changes are not in the tag.

## Pull in Small Steps

An app can pull one version at a time. Merge each tag or commit in order, with `git merge <tag or commit>`. Run the tests, and release the app between the steps.

A file can be newer than the tag that the app merges, so the app does not have the file yet. Read it straight from the kit:

```bash
git show template/main:docs/upgrades/kit-1.0.0.md
```

At each step, do the entries up to the tag of that step, and no later entry.

## Record the Pull

`docs/kit.md` belongs to the app. It records each kit version that the app pulled, each kit issue that the app waits for, and each kit file that the app changed on purpose. See [Kit](../kit.md).
