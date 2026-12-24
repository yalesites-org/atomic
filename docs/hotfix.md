# Hotfix flow

A hotfix ships a fix from `main` without releasing whatever else is on `develop`. The
normal flow is unchanged: feature PRs go to `develop`, and a `develop` to `main` promotion
PR cuts the release.

This repo covers one half of the cross-repo hotfix flow. The cross-repo runbook
([YaleSites-Internal#2473](https://github.com/yalesites-org/YaleSites-Internal/issues/2473),
runbook ticket #2477) covers the release order across tokens, component-library-twig,
atomic and yalesites-project.

## Steps

1. Branch from `main`: `git switch -c <issue>-<slug> origin/main`.
2. Make the fix with a `fix:` commit. A `fix:` produces a patch release.
3. Open a PR into `main`. `main` requires the PR and one approving review.
4. Merge with a merge commit.
5. `.github/workflows/release.yml` releases from `main`, then merges `main` into
   `develop`.

## What the release does to `main`

The release job commits a compiled copy of the component library, tags the release, then
commits its removal. yalesites-project installs atomic from that tag, so the pair of bot
commits is the release artifact and stays on `main`. The removal commit also carries the
`package.json` version bump.

- Both commits are pushed with the org build token (`YALESITES_BUILD_TOKEN`), whose owner is
  a repo admin and bypasses the pull request rule on `main`. Their messages end in
  `[skip ci]`, so the push does not start another release. The token is added to git only
  after `npm ci`, so dependency install scripts never see it.
- Two releases never run at once: the workflow has a concurrency group and does not cancel
  a run in progress. It checks out the latest `main`, not the commit that triggered it.

## The backmerge

After the compiled library is removed, the workflow merges `main` into `develop`, so
`develop` receives both bot commits. It tries a fast-forward first, then a merge commit. If
`develop` moves while the release is running, the fast-forward push is rejected and the
workflow retries as a merge commit on the new `develop`.

- Pushes to `develop` use the org build token. The token's owner must be a repo admin, and
  `enforce_admins` stays off on `develop`, or the push is refused.
- An open `develop` to `main` promotion PR is updated by the backmerge, because its head is
  `develop`. Wait for its checks to finish again before merging it.

## Resolving a conflict PR

A conflict opens a PR named "Backmerge main to develop" from
`backmerge/main-into-develop-<sha>` into `develop`. It is created with the org token. The
same PR also opens if the push to `develop` is refused, for example when the token's owner
is no longer a repo admin: if there is no conflict, fix the token first. Required checks
start when you push your resolution.

1. Fetch, check out the branch and merge `origin/develop` into it:
   `git fetch origin && git switch backmerge/main-into-develop-<sha> && git merge origin/develop`.
2. Resolve each conflict by hand. Never use `-X ours` or `-X theirs`: that silently drops
   the hotfix or the upgrade.
3. For the `@yalesites-org/component-library-twig` pin in `package.json` and for
   `package-lock.json`: keep `develop`'s pin if it is a newer major than `main`'s,
   otherwise take the newer version. Once `develop` pins a newer major, expect a conflict
   there. Take `develop`'s `package-lock.json`, then run `npm install` so the
   lock matches the pin you kept.
4. Push the branch, wait for checks, and merge the PR with a merge commit.

## Branch protection (applied by a repo admin)

After the workflow change merges, a repo admin protects `main`: require a pull request with
one approving review. Do it after the merge, because the release job's build commits need
the token bypass above to reach a protected `main`. Leave `enforce_admins` off on both
`main` and `develop`. If you use a ruleset instead of classic protection, add the token's
owner to its bypass list.
