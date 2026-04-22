# Pull Request

## Summary

Brief description of what this PR does and why.

## Related issue(s)

Closes #NN
Refs #NN

## Type of change

- [ ] Bug fix (non-breaking change that fixes an issue)
- [ ] New feature (non-breaking change that adds functionality)
- [ ] Breaking change (fix or feature that would cause existing behavior to change)
- [ ] Documentation update
- [ ] Refactor (no functional change)

## Testing

How did you test this change?

- [ ] Manually tested the affected UI flow
- [ ] Verified PHP syntax with `php -l` on all modified files
- [ ] Tested on a fresh phpIPAM install
- [ ] Tested the upgrade path from the previous version
- [ ] If patches are affected: verified `post-update.sh` still succeeds

## Screenshots (if UI changes)

Attach before/after screenshots for any visible changes.

## Checklist

- [ ] My code follows the style of the existing codebase
- [ ] I have updated `CHANGELOG.md` under the `[Unreleased]` section
- [ ] I have updated documentation where relevant (`README.md`, `docs/INSTALL.md`)
- [ ] User-facing strings use `_()` gettext wrappers
- [ ] All new SQL is idempotent (`IF NOT EXISTS`, `INSERT IGNORE`)
- [ ] Security: user input is validated and output is escaped

## Additional notes

Anything else reviewers should know.
