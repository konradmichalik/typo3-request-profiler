# Configuration

Every setting is an environment variable. Nothing goes into extension configuration.

| Variable | Default | Effect |
| --- | --- | --- |
| [`TYPO3_REQUEST_PROFILER`](#typo3_request_profiler) | on | `0` turns profiling off, over every other mechanism |
| [`TYPO3_REQUEST_PROFILER_FORCE`](#typo3_request_profiler_force) | off | `1` profiles every request outside Development |
| [`TYPO3_REQUEST_PROFILER_SECRET`](#typo3_request_profiler_secret) | unset | Token for the header trigger outside Development |
| [`TYPO3_REQUEST_PROFILER_MIN_MS`](#typo3_request_profiler_min_ms) | `0` | Minimum request time for a profile to be written |
| [`TYPO3_REQUEST_PROFILER_KEEP`](#typo3_request_profiler_keep) | `50` | Number of newest profiles kept |
| [`TYPO3_REQUEST_PROFILER_MAX_AGE_S`](#typo3_request_profiler_max_age_s) | off | Maximum age of a profile in seconds |
| [`TYPO3_REQUEST_PROFILER_TRACE`](#typo3_request_profiler_trace) | off | `1` records the call site of every flagged query |
| [`TYPO3_REQUEST_PROFILER_EVENTS`](#typo3_request_profiler_events) | off | `1` times dispatched PSR-14 events |
| [`TYPO3_REQUEST_PROFILER_BUDGETS`](#typo3_request_profiler_budgets) | unset | Path of the budget file for `profiler:check` |

## `TYPO3_REQUEST_PROFILER`

Set to `0` to disable profiling for a request or process. This is the kill switch: it wins over the Development context, `TYPO3_REQUEST_PROFILER_FORCE`, the temporary toggle and the header trigger.

```bash
TYPO3_REQUEST_PROFILER=0
```

## `TYPO3_REQUEST_PROFILER_FORCE`

Set to `1` to enable profiling outside the Development context, for example on staging. Set it deliberately and never in real production.

```bash
TYPO3_REQUEST_PROFILER_FORCE=1
```

## `TYPO3_REQUEST_PROFILER_SECRET`

Shared secret for the `Typo3-Profiler` header outside Development, at least 32 characters. Provision it as an environment variable, never as persisted extension configuration. A shorter secret counts as not configured, see [Profile one request](usage.md#profile-one-request-and-get-its-artifact).

```bash
TYPO3_REQUEST_PROFILER_SECRET=$(openssl rand -hex 32)
```

## `TYPO3_REQUEST_PROFILER_MIN_MS`

Only persist requests whose total time exceeds this threshold in milliseconds. The header trigger bypasses it for its request.

```bash
TYPO3_REQUEST_PROFILER_MIN_MS=200
```

## `TYPO3_REQUEST_PROFILER_KEEP`

Number of most recent profiles to retain. Older files are pruned automatically.

```bash
TYPO3_REQUEST_PROFILER_KEEP=500
```

## `TYPO3_REQUEST_PROFILER_MAX_AGE_S`

Also prune profiles older than this many seconds, on top of `TYPO3_REQUEST_PROFILER_KEEP`. Disabled by default.

```bash
TYPO3_REQUEST_PROFILER_MAX_AGE_S=86400
```

## `TYPO3_REQUEST_PROFILER_TRACE`

Set to `1` to capture the calling `Class::method (file:line)` of each flagged query. It is added as `origin` to `slow_queries` and `duplicate_queries`.

```bash
TYPO3_REQUEST_PROFILER_TRACE=1
```

> [!TIP]
> Tracing uses `debug_backtrace` per query and is therefore opt-in for performance. No bound parameter values are ever captured, only the call site.

## `TYPO3_REQUEST_PROFILER_EVENTS`

Set to `1` to time dispatched PSR-14 events and add an `events` section: the count and the most expensive event classes.

```bash
TYPO3_REQUEST_PROFILER_EVENTS=1
```

> [!TIP]
> The flag wraps the core PSR-14 dispatcher and measures every dispatched event. Dispatch happens very often, so the timing is opt-in; when off, events are dispatched without any measurement and the `events` section is omitted. The flag is the only gate for the timing itself, so it also works outside Development with the temporary toggle, the header trigger or `TYPO3_REQUEST_PROFILER_FORCE=1`. Activation is decided per request in the middleware, after the first events are dispatched. So on an instance where the flag stays set, every request pays for the timing, but only activated requests write a profile.

## `TYPO3_REQUEST_PROFILER_BUDGETS`

Path to the JSON [budget file](reference/budget-file.md) read by `profiler:check`, absolute or relative to the TYPO3 project path. Unset means no budgets.

```bash
TYPO3_REQUEST_PROFILER_BUDGETS=config/profiler-budgets.json
```
