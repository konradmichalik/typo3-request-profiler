<div align="center">

![Extension icon](Resources/Public/Icons/Extension.png)

# TYPO3 extension `typo3_request_profiler`

[![Latest Stable Version](https://typo3-badges.dev/badge/typo3_request_profiler/version/shields.svg)](https://extensions.typo3.org/extension/typo3_request_profiler)
[![Supported TYPO3 versions](https://typo3-badges.dev/badge/typo3_request_profiler/typo3/shields.svg)](https://extensions.typo3.org/extension/typo3_request_profiler)
[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/konradmichalik/typo3-request-profiler/php?logo=php)](https://packagist.org/packages/konradmichalik/typo3-request-profiler)
[![Coverage](https://coveralls.io/repos/github/konradmichalik/typo3-request-profiler/badge.svg?branch=main)](https://coveralls.io/github/konradmichalik/typo3-request-profiler)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-request-profiler/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/typo3-request-profiler/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/typo3-request-profiler/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/typo3-request-profiler/actions/workflows/tests.yml)
[![License](https://poser.pugx.org/konradmichalik/typo3-request-profiler/license)](LICENSE.md)

</div>

A _dev-only_ TYPO3 frontend request profiler. It instruments live frontend requests and writes one compact JSON profile per request (SQL queries, N+1 patterns, cache state, and timing) to `var/log/profiles/{request_id}.json`.

> [!IMPORTANT]
> This extension is **active by default only in a Development context** (`Environment::getContext()->isDevelopment()`). Outside Development it stays off and collects no data unless explicitly opted in; see [Activation](docs/usage.md).

The profiler is a thin, standalone collector with no external dependencies. It is inspired by the [Symfony Profiler](https://symfony.com/doc/current/profiler.html) and by some of the metrics the [TYPO3 Admin Panel](https://docs.typo3.org/c/typo3/cms-adminpanel/main/en-us/) surfaces, but records them as compact, machine-readable JSON instead of an interactive panel.

## ✨ Features

- **Timing and memory**: wall-clock and SQL timing, peak memory usage, included PHP file count
- **Query analysis**: full query count, top slow queries, and [N+1 duplicate detection](docs/configuration.md)
- **Outgoing HTTP client calls**: count, total time, and the slowest requests, for Guzzle and [Symfony HttpClient](docs/reference/profile-format.md#symfony-httpclient)
- **Cache state**: hit/miss with disabled reasons
- **Log activity**: count by level and the noisiest components
- **Optional query tracing**: call-site origin (`Class::method (file:line)`) for every flagged query, see [Configuration](docs/configuration.md)
- **Optional PSR-14 event timing**: count and the most expensive event classes, see [Configuration](docs/configuration.md)
- **Uncaught exceptions**: class, file, and line, never the message, even though no response was produced

## 🔥 Installation

### Requirements

* TYPO3 13.4 LTS or 14.x
* PHP 8.2, 8.3, 8.4, 8.5, or 8.6
* Doctrine DBAL 3.x or 4.x

### Composer

[![Packagist](https://img.shields.io/packagist/v/konradmichalik/typo3-request-profiler?label=version&logo=packagist)](https://packagist.org/packages/konradmichalik/typo3-request-profiler)
[![Packagist Downloads](https://img.shields.io/packagist/dt/konradmichalik/typo3-request-profiler?color=brightgreen)](https://packagist.org/packages/konradmichalik/typo3-request-profiler)

```bash
composer require --dev konradmichalik/typo3-request-profiler
```

### TER

[![TER downloads](https://typo3-badges.dev/badge/typo3_request_profiler/downloads/shields.svg)](https://extensions.typo3.org/extension/typo3_request_profiler)

Download the zip file from [TYPO3 extension repository (TER)](https://extensions.typo3.org/extension/typo3_request_profiler).

## 🚀 Quick start

Start it up in a `Development` context (no configuration needed) and every request writes a compact JSON profile to `var/log/profiles/{request_id}.json`:

```json
{
  "schemaVersion": 1,
  "token": "<RequestId>",
  "url": "https://example.ddev.site/",
  "status": 200,
  "meta": { "activationMode": "context" },
  "timing": { "total_ms": 142.5 },
  "queries": { "count": 101, "total_ms": 38.2 },
  "slow_queries": [
    { "sql": "SELECT * FROM pages WHERE slug = ? ORDER BY slug desc", "ms": 12.4 }
  ]
}
```

That's the gist. The full artifact also carries cache state, memory usage, PHP include count, N+1 duplicate-query detection, log activity, and optional PSR-14 event timing. See [Profile Format](docs/reference/profile-format.md) for the complete schema.

## 🔗 Related

- [`typo3-ai-mate`](https://github.com/konradmichalik/typo3-ai-mate): a `symfony/ai-mate` bridge that serves these profiles to AI coding assistants over MCP

## 📚 Documentation

| Topic | What's inside |
|-------|---------------|
| [Activation](docs/usage.md) | Development context, forcing it elsewhere via an env var, the `profiler:activate` CLI toggle, and the HTTP header trigger for per-request correlation |
| [Configuration](docs/configuration.md) | Sampling threshold, retention, query tracing, and PSR-14 event timing |
| [Profile Format](docs/reference/profile-format.md) | The full JSON schema, provenance metadata, and the `ProfileReader` read API |
| [Compare](docs/reference/commands.md) | `profiler:compare`: diff two profiles, with text and JSON output |
| [Budgets](docs/reference/budget-file.md) | `profiler:check`: check profiles against performance budgets and fail CI on violations, with a Playwright example |

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed under [GNU General Public License 2.0 (or later)](LICENSE.md).
