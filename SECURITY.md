# Security policy

Picsou handles personal financial data, so security reports are taken seriously.

## Supported versions

Only the latest commit on the `main` branch is supported. There are no maintained release branches.

## Reporting a vulnerability

Please **do not open a public issue** for a security problem.

Use GitHub's private vulnerability reporting instead: go to the
[Security tab](https://github.com/marc3k18/app-picsou/security) of this repository and choose
"Report a vulnerability". Include the affected file or route, the steps to reproduce, and the impact you expect.

You can expect a first answer within a week. Once a fix is available, the report can be disclosed.

## Scope

In scope: the PHP application, the command-line tools in `bin/`, and the reference configuration in `deploy/`.

Out of scope: third-party components (Apache ECharts, fonts), and weaknesses that require an already compromised
server or root access.

## Deployment hardening

The application expects to be deployed with the settings in `deploy/` (PHP-FPM pool with `open_basedir` and
`disable_functions`, Apache allow list for static files, strict Content Security Policy). See
[docs/security-review.md](docs/security-review.md) for the design review.
