---
name: Bug report
about: Something is not working as expected
title: "[BUG] "
labels: bug
assignees: ''

---

## Description

A clear, concise description of what the bug is.

## Steps to reproduce

1. Go to '...'
2. Click on '...'
3. Scroll down to '...'
4. See error

## Expected behavior

What you expected to happen.

## Actual behavior

What actually happened, including the exact error message.

## Environment

- **phpIPAM version:** (run `git -C /var/www/phpipam describe --tags`)
- **This tool's version:** (check `index.php` header or `CHANGELOG.md`)
- **PHP version:** (run `php -v | head -1`)
- **Database:** MariaDB/MySQL version
- **Web server:** Apache 2.4 / Nginx / other
- **Browser:** Firefox 115 / Chrome 120 / Safari 17 / other
- **Operating system:** Ubuntu 24.04 / Debian 12 / RHEL 9 / other

## Logs

Relevant excerpt from `/var/log/apache2/phpipam_error.log` (last 50 lines or so):

```
paste log here
```

## Additional context

Screenshots, screen recordings, config snippets, or anything else that helps diagnose the issue.
