[Docs](../README.md) › [Reference](../reference.md) › Profile format

# Profile format

The JSON artifact every profiled request writes to `var/log/profiles/{request_id}.json`, and the PHP API to read it. The file is written on a single line, so pipe it through `jq .` to read it. The example below is formatted for readability:

```json
{
  "schemaVersion": 1,
  "token": "<RequestId>",
  "time": "2026-06-15T10:00:00+00:00",
  "method": "GET",
  "url": "https://example.ddev.site/",
  "status": 200,
  "meta": {
    "activationMode": "context",
    "applicationContext": "Development",
    "typo3Version": "13.4.6",
    "extensionVersion": "0.4.0"
  },
  "page": { "id": 1, "type": 0 },
  "cache": { "hit": false, "cacheable": false, "disabled_reasons": ["&no_cache=1 query parameter was given"] },
  "timing": { "total_ms": 142.5 },
  "memory": { "peak_mb": 16.1, "limit_mb": 512, "peak_pct": 3.1 },
  "php": { "included_files": 432 },
  "queries": { "count": 101, "total_ms": 38.2 },
  "slow_queries": [
    { "sql": "SELECT * FROM pages WHERE slug = ? ORDER BY slug desc", "ms": 12.4 }
  ],
  "duplicate_queries": [
    { "sql": "SELECT COUNT(*) FROM tt_content WHERE pid = ? AND deleted = ?", "count": 100, "total_ms": 31.4 }
  ],
  "http": { "count": 3, "total_ms": 812.4 },
  "slow_http": [
    { "method": "GET", "url": "https://api.example.org/v1/products?page=?", "ms": 604.1, "status": 200 }
  ],
  "log": {
    "count": 3,
    "by_level": { "warning": 2, "notice": 1 },
    "top_components": [
      { "component": "TYPO3.CMS.Core.Authentication.BackendUserAuthentication", "count": 2 }
    ]
  },
  "events": {
    "count": 142,
    "total_ms": 12.3,
    "top": [
      { "event": "TYPO3\\CMS\\Core\\Cache\\Event\\CacheFlushEvent", "count": 100, "total_ms": 8.1 }
    ]
  }
}
```

## Profile schema

The artifact carries a versioned schema contract in the top-level `schemaVersion` field. It is written first, so it is visible in every file. It is incremented only when a field is renamed, removed or restructured. Additive changes, such as new optional fields or sections, keep the same version; the `meta` block was added that way.

### Top-level fields

| Field | Type | Description |
|-------|------|-------------|
| `schemaVersion` | int | Schema contract version of the artifact (currently `1`). |
| `token` | string | Request identifier; also the file name. |
| `time` | string | Request time as ISO 8601 (`date('c')`). |
| `method` | string | HTTP request method. |
| `url` | string | Request URI with masked query values (`?q=?&page=?`): parameter names are kept, values are never persisted (they regularly carry search terms, e-mail addresses or one-time tokens). Query parts without `=` are masked as `?`, and userinfo (`user:password@`) is dropped. |
| `status` | int | HTTP response status code. Absent when the request threw before a response existed; see the `exception` section below. |
| `meta` | object | Provenance: `activationMode` (`context`/`stateFile`/`header`), `applicationContext`, `typo3Version`, `extensionVersion`. Lets a consumer tell "page-cache hit" apart from "wrong mode/context" without guessing. Note `activationMode` reflects why profiling was active, not whether the HTTP header trigger's correlation header was also sent; see [Profile one request](../usage.md#profile-one-request-and-get-its-artifact). |

### Sections

The key is `Section::name()`. Each section appears only when it is enabled and produced data.

| Key | Shape |
|-----|-------|
| `page` | `{ id, type }` |
| `cache` | `{ hit, cacheable, disabled_reasons[] }` |
| `timing` | `{ total_ms }` |
| `memory` | `{ peak_mb, limit_mb, peak_pct? }`: `limit_mb` is `null` and `peak_pct` is omitted when `memory_limit` is unlimited (`-1`) |
| `php` | `{ included_files }` |
| `queries` | `{ count, total_ms, truncated? }` |
| `slow_queries` | `[{ sql, ms, origin? }]` |
| `duplicate_queries` | `[{ sql, count, total_ms, origin? }]` |
| `http` | `{ count, total_ms, truncated? }` |
| `slow_http` | `[{ method, url, ms, status? }]`: the 5 slowest outgoing HTTP calls, sorted by duration descending |
| `log` | `{ count, by_level{}, top_components[{ component, count }] }` |
| `events` | `{ count, total_ms, top[{ event, count, total_ms }] }` |
| `exception` | `{ class, file, line, code? }` |

### Section details

| Section | Detail |
| --- | --- |
| `log` | Appears only when the request produced log entries. Only the level and component are recorded, never the message body, so no user data leaks into the profile |
| `events` | Appears only with [`TYPO3_REQUEST_PROFILER_EVENTS=1`](../configuration.md#typo3_request_profiler_events) |
| `exception` | Appears only when the request threw before a response was produced (uncaught in the frontend request handler). `status` is then absent. `file` is relative to the TYPO3 project path, or just the file name when the file lies outside the project, so no absolute path is persisted. The exception still propagates to TYPO3's regular error handling unchanged; the profiler only observes it |
| `http`, `slow_http` | Cover outgoing calls through TYPO3's Guzzle client factory, and Symfony HttpClient calls when [wired up](../usage.md#record-symfony-httpclient-calls). `status` is absent on a call that never received a response, such as a connect timeout. URLs are masked like the top-level `url` (query values, value-only query parts, userinfo) |
| `queries`, `http` | `truncated: true` appears only when the collector cap of 10,000 recorded entries was exceeded, as happens in long-running processes. `count` and `total_ms` stay exact; `slow_queries`, `duplicate_queries` and `slow_http` are then derived from the first 10,000 entries only. Below the cap the key is absent |
| `slow_queries`, `duplicate_queries` | Every `sql` is normalised: comments are dropped, string, hex and numeric literals and `:dcValueN` placeholders become `?`, `IN (...)` lists collapse to `IN (?)`, and the result is capped at 1,000 characters (cut with a trailing `...`) |

> [!WARNING]
> The `exception` section never carries the exception message: messages regularly contain user input, record data or absolute paths.
>
> Secrets inside URL path segments are not masked. Double-quoted text in SQL is not masked either, because it is an identifier quote on PostgreSQL and SQLite: a value written as `"max@example.org"` (MySQL without `ANSI_QUOTES`) stays in clear text.

## Reading profiles

`KonradMichalik\Typo3RequestProfiler\Profiling\ProfileReader` is the supported, framework-agnostic read API for these artifacts. Use it instead of re-implementing the `glob`, sort and `json_decode` logic:

| Method | Returns |
|--------|---------|
| `all()` | All profiles, newest first. |
| `latest(int $limit = 10)` | The `$limit` newest profiles, newest first. |
| `byToken(string $token)` | A single profile by its token, or `null` if unknown. |

The reader is directory-based and carries no framework dependency. Its public signature is kept stable as a contract for consumers.

```php
use KonradMichalik\Typo3RequestProfiler\Profiling\ProfileReader;
use KonradMichalik\Typo3RequestProfiler\Profiling\ProfileWriter;

$reader = new ProfileReader(ProfileWriter::defaultDirectory());
$latest = $reader->latest(5);
```

`ProfileWriter::defaultDirectory()` is the directory the writer persists to.
