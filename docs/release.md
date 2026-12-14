# Release

How a version of this package is cut, and what the tag means.

## Versioning

Semantic versioning, `vX.Y.Z`, with dotted pre-release identifiers — `v0.2.0-alpha.1`,
`-beta.1`, `-rc.1`. Never `rc1`, never `-pre.N`, never a version without the `v`.

Consumers constrain to `^0.1` while the package is pre-1.0.

## Tags are final

A public version tag is never moved, deleted or reused. Once anything fetches it, the tag is
cached where the cache cannot be cleared — Packagist, and the Go proxy for any repository that
has one — so moving it afterwards does not change what those serve. It only makes them disagree
with git.

Testing uses a pre-release tag, which burns no release number. A bad version is superseded by
the next one, never replaced in place.

## Cutting one

1. `[Unreleased]` in [CHANGELOG.md](../CHANGELOG.md) accumulates entries as changes merge.
2. On the release Friday the section is renamed `## [X.Y.Z] - <Tuesday's date>`.
3. Merging that opens the release candidate, `vX.Y.Z-rc.N`.
4. The reviewed commit is tagged `vX.Y.Z` on the Tuesday. Only fixes land between the two, each
   one cutting the next `rc.N`.
5. Not ready means next Tuesday. A tag is never moved to make a train.

The GitHub release body is the CHANGELOG section for that version, not auto-generated notes. A
release with no real description is incomplete — the contributor list is useful and is not a
summary of what changed.

## Gates

Every one of these passes locally before the branch is pushed, and CI runs them once on the pull
request as confirmation rather than as the debugger:

```bash
vendor/bin/pest
vendor/bin/phpstan analyse --memory-limit=2G
vendor/bin/laranail-pint --test
vendor/bin/rector process --dry-run
```

A guard added in a release is proven able to fail before it ships: introduce the defect it
covers, watch it go red, revert. A guard never seen failing is not known to work, and the
failure that costs most is the one that reports success.

---
[← Docs index](../README.md#documentation)
