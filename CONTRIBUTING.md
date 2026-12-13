# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project. To ensure a smooth process and maintain high code quality, please follow the steps below.

## Requirements

- [DDEV](https://ddev.readthedocs.io/en/stable/)

## Preparation

```bash
# Clone repository
git clone https://github.com/konradmichalik/typo3-request-profiler.git
cd typo3-request-profiler

# Start the project with DDEV
ddev start

# Install dependencies
ddev composer install
```

## Run linters

```bash
# All linters
ddev composer cgl lint

# Specific linters
ddev composer cgl lint:composer
ddev composer cgl lint:editorconfig
ddev composer cgl lint:language
ddev composer cgl lint:php

# Fix all CGL issues
ddev composer cgl fix

# Fix specific CGL issues
ddev composer cgl fix:composer
ddev composer cgl fix:editorconfig
ddev composer cgl fix:php
```

## Run static code analysis

```bash
# All static code analyzers
ddev composer cgl sca

# Specific static code analyzers
ddev composer cgl sca:php

# Composer dependency analysis
ddev composer cgl analyze
```

## Run migrations

```bash
# Rector, dry run first
ddev composer cgl migration:rector -- --dry-run
ddev composer cgl migration
```

## Run tests

```bash
# Unit tests
ddev composer test:unit

# Functional tests
ddev composer test:functional

# Full suite with code coverage
ddev composer test:coverage
```

Coverage uses pcov, which `.ddev/config.yaml` installs.

## TYPO3 Setup

For testing the extension, you need to set up the TYPO3 instances.

```bash
# Install all TYPO3 versions, which are supported by the extension
ddev install all

# Or install specific TYPO3 versions
ddev install 13
ddev install 14

# Open the overview page
ddev launch

# Run TYPO3 specific commands
ddev 14 typo3 cache:flush
ddev all typo3 database:updateschema
```

The `Tests/Acceptance/Fixtures/packages/sitepackage` package contains a deliberate N+1 demo page for verifying the profiler end to end in the browser.

## Submit a pull request

1. Fork the repository and create a feature branch from `main`.
1. Make your changes and ensure all linters and tests pass.
1. Use descriptive commit messages following the conventional commits format: `<type>: <description>` (e.g. `feat: add Redis section`, `fix: mask userinfo in outgoing URLs`).
1. **Open a pull request** and describe your changes. Ideally, it references an issue that explains the problem you are addressing.

When behaviour changes, update the affected [documentation](docs/README.md) in the same pull request.

All mentioned code quality tools run automatically on every pull request, see the [workflows](.github/workflows).
