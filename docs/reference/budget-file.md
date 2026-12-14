[Docs](../README.md) › [Reference](../reference.md) › Budget file

# Budget file

The JSON file that [`profiler:check`](commands.md#profilercheck) reads its limits from. [`TYPO3_REQUEST_PROFILER_BUDGETS`](../configuration.md#typo3_request_profiler_budgets) points at it.

```json
{
  "defaults": {
    "queries.count": 100,
    "duplicate_queries.max_count": 5,
    "http.count": 3,
    "timing.total_ms": 300
  },
  "pages": [
    { "match": { "path": "/news" }, "budgets": { "queries.count": 140 } },
    { "match": { "page_id": 1 }, "budgets": { "timing.total_ms": 200 } }
  ]
}
```

## Budget keys

A value passes when it does not exceed its limit. Limits are non-negative numbers.

| Budget key | Persisted field | Notes |
| --- | --- | --- |
| `timing.total_ms` | `timing.total_ms` | |
| `queries.count` | `queries.count` | |
| `queries.total_ms` | `queries.total_ms` | |
| `duplicate_queries.max_count` | highest `count` in `duplicate_queries` | `0` when there are none. A violation prints the offending SQL |
| `http.count` | `http.count` | `0` when the request made no outgoing calls |
| `http.total_ms` | `http.total_ms` | |
| `memory.peak_mb` | `memory.peak_mb` | |
| `memory.peak_pct` | `memory.peak_pct` | Absent when `memory_limit` is unlimited |
| `log.by_level.error` | `log.by_level.error` | `0` when nothing was logged at `error`. Other levels are not budgeted |

A key that the profile cannot measure (`timing`, `memory.peak_mb` or `memory.peak_pct` missing) is reported as `n/a`. It is shown in the output but does not fail the check or change the exit code.

## Matching pages

`defaults` apply to every profile. Each entry in `pages` has a `match` and its own `budgets`, which override the defaults for that key.

| Rule | Behaviour |
| --- | --- |
| `path` | Starts with `/`. The URL path of the profile, compared exactly: `/news` does not match `/news/`. Query values are masked in the artifact anyway, so the query string is not part of the match |
| `page_id` | An integer, `page.id` of the profile. It is only as stable across environments as the database is |
| Both in one `match` | Both need to fit |
| Several matching entries | They apply in file order, so a later entry wins |

## Invalid files

A typo must never silently disable a budget. These end the run with exit code `2`:

- an unreadable file, invalid JSON, or a document that is not a JSON object (`{}` and `[]` count as an empty document)
- an unknown key at the top level or in a `match`
- an unknown budget key; the message lists the valid keys
- a limit that is not a non-negative number
- `defaults` that is not an object, `pages` that is not a list (`null` included), or an entry without a `match` and a `budgets` object
- a `match` without `path` or `page_id`, a `path` not starting with `/`, or a `page_id` that is not an integer

## PHP API

The same evaluation is available in PHP through the instance methods `KonradMichalik\Typo3RequestProfiler\Profiling\Budget\BudgetEvaluator->report($profiles, $budgets)` and `BudgetLoader->load($file)` for the budget file.
