# Perysee for WordPress

## Changelog (always)

Every change to the plugin (outside tests, CI, `bin/` and Markdown) adds a line under `## [Unreleased]` of
`CHANGELOG.md`, in the same pull request. The CI job "Changelog" and a Claude Code hook (`git push`,
`gh pr create`) refuse a change without it: `node scripts/changelog.mjs check`.

- Write for the people who install the plugin, one sentence per line, under `### Added`, `### Changed`,
  `### Fixed`, `### Security`. No PR number, no `feat(scope):`.
- Keep a one-sentence title of the coming release as a quote (`> …`) at the top of `[Unreleased]`.
- A change nobody can see (refactor): the commit trailer `Changelog: none`, or the PR label `no-changelog`.
- To release X.Y.Z: `node scripts/changelog.mjs release X.Y.Z`, then copy the lines into `== Changelog ==` of
  `readme.txt` as `= X.Y.Z =` with `*` bullets, raise the version in `perysee.php` and the `Stable tag`, then tag
  `vX.Y.Z`. The release workflow refuses a tag whose version is missing from `readme.txt`, and takes the GitHub
  release notes from `CHANGELOG.md`.
