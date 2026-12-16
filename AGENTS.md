# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

Dev-only TYPO3 frontend request profiler (`konradmichalik/typo3-request-profiler`). It instruments live frontend requests and writes one compact JSON profile per request (SQL queries, N+1 patterns, cache state, timing) to `var/log/profiles/{request_id}.json`. Active by default only in the Development context, see `docs/activation.md`.

- Extension key: `typo3_request_profiler`
- Namespace: `KonradMichalik\Typo3RequestProfiler\`
- Supported PHP and TYPO3 versions: `require` in `composer.json`

## Structure

- `Classes/Activation/`: activation mode and state handling
- `Classes/Command/`: activate and deactivate console commands
- `Classes/Middleware/PerformanceProfilerMiddleware.php`: frontend middleware entry point
- `Classes/Profiling/`: profile reader and writer, URL sanitizing, `ProfileResolver` (token or file path to profile)
- `Classes/Profiling/Budget/`: budget file loader and evaluator behind `profiler:check`
- `Classes/Profiling/Collector/`, `Instrumentation/` (Doctrine, Http, Log), `Section/`: data collection and profile sections
- `Classes/Configuration.php`: extension configuration
- `Configuration/`: TYPO3 configuration
- `docs/`: `activation.md`, `configuration.md`, `profile-format.md`, `compare.md`, `budgets.md`
- `Tests/Unit/`, `Tests/Functional/`: PHPUnit tests
- `Tests/Acceptance/Fixtures/`: fixtures, including a sitepackage with a deliberate N+1 demo page
- `.ddev/`: managed by the DDEV add-on `konradmichalik/ddev-typo3-multi-version-extension`, never edited by hand. `config.yaml` is the project's own (pcov, profiler environment)
- `Tests/CGL/`: isolated Composer project with the code style and analysis tooling. Its `composer.lock` is committed and updated by Renovate, so tool releases only reach CI through a Renovate PR

## Development commands

```bash
ddev start
ddev composer install
ddev composer cgl lint         # Composer, EditorConfig, language files, PHP CS Fixer
ddev composer cgl fix          # auto-fix
ddev composer cgl sca          # PHPStan
ddev composer cgl migration    # Rector
ddev composer cgl analyze      # missing and unused Composer dependencies
ddev install all               # TYPO3 instances for every supported major
```

Multi-version TYPO3 setup (13 and 14) runs in [DDEV](https://ddev.readthedocs.io/en/stable/) via the `konradmichalik/ddev-typo3-multi-version-extension` add-on, see `CONTRIBUTING.md`.

## Testing

```bash
ddev composer test             # unit and functional, no coverage
ddev composer test:unit
ddev composer test:functional
ddev composer test:coverage    # merged unit and functional coverage (pcov)
```

Functional tests use SQLite unless `typo3DatabaseDriver` is set in the environment. Both PHPUnit configs register `konradmichalik/ttt` and fail on warnings and risky tests. Set global state (`$GLOBALS['TYPO3_CONF_VARS']`, TCA, environment variables, time) through ttt attributes, not by hand.

CI runs the reusable `tests-typo3` workflow on the PHP and TYPO3 versions in `.github/workflows/tests.yml`, with highest and lowest dependencies. It also runs CGL, a security workflow and OpenSSF Scorecard.

Translation files and keys are checked by `ddev composer lint:translations` (`move-elevator/typo3-translation-validator`, validation errors, orphans and missing references fail the run). The validator is not in `composer.json`: `.github/workflows/translations.yml` calls the reusable translations workflow, which installs it in CI. Locally add it first with `ddev composer config allow-plugins.move-elevator/composer-translation-validator true` and `ddev composer require --dev move-elevator/typo3-translation-validator`, and restore `composer.json` and `composer.lock` afterwards.

## Code style and static analysis

- `declare(strict_types=1)` in every PHP file, `final readonly` where sensible
- PHP CS Fixer with `konradmichalik/php-cs-fixer-preset` (`Tests/CGL/.php-cs-fixer.php`). It generates the license header, run `ddev composer cgl fix:php`
- PHPStan level max with `konradmichalik/phpstan-typo3-preset` (`Tests/CGL/phpstan.neon`). Exceptions go below the marked line with a comment, the baseline (`Tests/CGL/phpstan-baseline.neon`) is a last resort
- Dead code detection (`shipmonk/dead-code-detector` with `konradmichalik/phpstan-typo3-dead-code`) and the `ttt.directGlobalState` rule from `konradmichalik/ttt` run as part of `ddev composer cgl sca`. Usages in tests do not count. Mark public API, such as `ProfileContext` for custom sections, with `@api`
- Rector migrates to the lowest supported PHP and TYPO3 versions (`Tests/CGL/rector.php`)
- composer-dependency-analyser, composer-normalize, EditorConfig
- Add tests for every change and keep the suite green
- Read the current time from the TYPO3 date aspect (`$this->context->getAspect('date')->getDateTime()->getTimestamp()`). `ProfilerStateService` and `ProfileWriter` take `Context $context = new Context()` as last constructor argument, so direct instantiation keeps working. `time()`, `date()` without a timestamp and `new DateTimeImmutable()` without an argument are disallowed in `Classes/` by `konradmichalik/phpstan-typo3-preset`, tests are exempt. Tests that reach such code need `#[FreezeTime]` from ttt
- Exception codes are checked by `konradmichalik/phpstan-exception-codes`: every `throw` needs a code between `1000000000` and `2147483647`, and a code is thrown in one place only

## Git workflow

- Branch from `main`, open a pull request
- Commit format: `<type>: <description>` with type one of feat, fix, refactor, docs, test, chore, perf, ci
- The type is mandatory on commits and on PR titles. `.github/workflows/pr-labels.yml` turns it into a label and `.github/release.yml` sorts the generated release notes by it: `feat` and `perf` are Improved, `fix` is Fixed, `docs` is Documentation, `chore(deps)` is Dependencies, `refactor`, `test`, `ci` and `chore` are Changed. Other types end up in Other changes. The scope `security` (`fix(security):`) marks a security fix, a `!` (`feat!:`) a breaking change
- No co-author trailers
