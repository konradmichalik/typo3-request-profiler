[Docs](../README.md) › [Reference](../reference.md) › Commands

# Commands

The console commands of the profiler. Each argument that names a profile takes a token (the file name under `var/log/profiles/`, without `.json`) or the path of a profile JSON file. An existing file wins over a token, and a token can only ever name a file inside the profile directory.

## `profiler:activate`

Turns profiling on for every request until the toggle expires.

```bash
vendor/bin/typo3 profiler:activate [--duration=<duration>]
```

| Option | Effect |
| --- | --- |
| `--duration` | How long profiling stays on: a plain second count or a number with `s`, `m` or `h`, between 1 second and 7 days. Default `15m` |

```bash
vendor/bin/typo3 profiler:activate --duration=1h
```

```text
Profiling activated until 2026-12-13T13:30:37+01:00 (3600 seconds).
```

The toggle writes `var/log/profiler-activation-state.json` with the expiry timestamp. An expired, missing or unreadable state file counts as inactive. The command exits with `1` on an invalid duration or when the state file cannot be written.

## `profiler:deactivate`

Turns the temporary toggle off immediately. The Development context and `TYPO3_REQUEST_PROFILER_FORCE` are not affected.

```bash
vendor/bin/typo3 profiler:deactivate
```

```text
Profiling deactivated.
```

The command exits with `1` when the state file cannot be removed.

## `profiler:compare`

Answers "did my change make it better or worse?" by diffing two profiles and printing only what changed.

```bash
vendor/bin/typo3 profiler:compare [--format=text|json] <base> <head>
```

| Argument or option | Effect |
| --- | --- |
| `base` | Token or file path of the baseline profile |
| `head` | Token or file path of the profile to compare against the baseline |
| `--format` | `text` (default) or `json` |

```bash
vendor/bin/typo3 profiler:compare eefe9195053a9 5c3287961ad2c
```

<details>
<summary>Example output as text, from two runs of the same page</summary>

```text
Comparing eefe9195053a9 → 5c3287961ad2c
timing.total_ms      6.63 → 5.73  -0.9 (-13.6%)
queries.total_ms     2.06 → 1.96  -0.1 (-4.9%)
events.total_ms      1.51 → 1.32  -0.19 (-12.6%)
slow_queries         new: SELECT title FROM pages WHERE uid = ? AND deleted = ? (0.15 ms)
slow_queries         left the top list: SELECT `content` FROM `cache_pages` WHERE (`identifier` = ?) AND (`expires` >= ?) (0.13 ms)
```

Shortened: the run listed five more `slow_queries` lines.

</details>

### What is compared

| Part | Fields |
| --- | --- |
| Aggregates | `timing.total_ms`, `queries.count`, `queries.total_ms`, `memory.peak_mb`, `php.included_files`, `http.count`, `http.total_ms`, `log.count`, `events.count`, `events.total_ms` |
| Top lists | `duplicate_queries` (by `count`) and `slow_queries` (by `ms`), matched by normalized `sql` |

An aggregate is compared when both profiles carry it. The text output lists only metrics whose value changed. A top list that exists in one profile only is not diffed, it is reported as a warning.

The top lists are not complete lists, so the diff reports three kinds of entry:

| Entry | Meaning |
| --- | --- |
| `added` | In the head list, not in the base list. A new N+1 pattern shows up here |
| `left_top_list` | In the base list, not in the head list. The query did not necessarily disappear, it is only no longer among the top entries |
| `changed` | In both lists with a different `count` or `ms` |

### Warnings

A comparison never fails because of its content. Problems are reported in `warnings`, and `comparable` turns `false` when the numbers cannot be compared meaningfully.

| Warning | `comparable` |
| --- | --- |
| `cache.hit` differs (a page cache hit profile is nearly empty by design) | `false` |
| `url` or `page.id` differs | `false` |
| `schemaVersion` differs | `false` |
| A section exists in one profile only, for example `events` was enabled for one run | `true` |
| `queries` or `http` is `truncated` in one profile | `true` |

<details>
<summary>JSON output: fields and an example, shortened to one entry per list</summary>

| Field | Description |
| --- | --- |
| `schemaVersion` | Version of this output format, currently `1`. Independent of the profile `schemaVersion` |
| `base`, `head` | The arguments as given |
| `comparable` | `false` when a warning says the numbers are not comparable |
| `warnings` | List of strings |
| `metrics` | Object keyed by `section.field`, only for aggregates present in both profiles. `delta_pct` is `null` when the base value is `0` |
| `duplicate_queries`, `slow_queries` | `added` and `left_top_list` entries carry `sql` plus `count` or `ms`. `changed` entries carry `sql`, `base`, `head` and `delta` |

```json
{
    "schemaVersion": 1,
    "base": "eefe9195053a9",
    "head": "5c3287961ad2c",
    "comparable": true,
    "warnings": [],
    "metrics": {
        "timing.total_ms": {
            "base": 6.63,
            "head": 5.73,
            "delta": -0.9,
            "delta_pct": -13.6
        },
        "queries.count": {
            "base": 37,
            "head": 37,
            "delta": 0,
            "delta_pct": 0
        }
    },
    "duplicate_queries": {
        "added": [],
        "left_top_list": [],
        "changed": []
    },
    "slow_queries": {
        "added": [
            {
                "sql": "SELECT title FROM pages WHERE uid = ? AND deleted = ?",
                "ms": 0.15
            }
        ],
        "left_top_list": [
            {
                "sql": "SELECT `content` FROM `cache_pages` WHERE (`identifier` = ?) AND (`expires` >= ?)",
                "ms": 0.13
            }
        ],
        "changed": []
    }
}
```

</details>

The same comparison is available in PHP through the instance method `KonradMichalik\Typo3RequestProfiler\Profiling\ProfileComparer->compare($base, $head, $baseLabel, $headLabel)`. It takes two decoded profiles and returns this structure as an array.

### Exit codes

| Code | Meaning |
| --- | --- |
| `0` | The comparison ran, including `comparable: false` |
| `1` | An argument is neither a known token nor a readable file with a profile (valid JSON with a `schemaVersion`) |
| `2` | Unknown `--format` |

## `profiler:check`

Checks profiles against the [budget file](budget-file.md) and exits non-zero on a violation.

```bash
vendor/bin/typo3 profiler:check [--format=text|json] <profiles>...
```

| Argument or option | Effect |
| --- | --- |
| `profiles` | One or more tokens or file paths |
| `--format` | `text` (default) or `json` |

```bash
vendor/bin/typo3 profiler:check eefe9195053a9 a55cc00bcba0e
```

<details>
<summary>Example output as text, with one violation and one skipped page cache hit</summary>

```text
✗ / (token eefe9195…)
    queries.count                  37 > 30        FAIL
    duplicate_queries.max_count    25 > 5         FAIL  SELECT title FROM pages WHERE uid = ? AND deleted = ?
    http.count                     0 ≤ 3        ok
- / (token a55cc00b…) skipped
  Notice: page cache hit, not checked: a cached response is nearly empty by design
1 of 2 profiles over budget, 1 skipped
```

</details>

### Skipped profiles and notices

- **Page cache hits are skipped, never passed.** A cached response is nearly empty and would pass any budget, which would hide real problems. Check requests that render the page, for example the first request after a cache flush. A skipped profile does not change the exit code.
- **Truncated queries** (`queries.truncated`, see [Profile format](profile-format.md)) add a notice but are still evaluated. `queries.count` and `queries.total_ms` stay exact, only `duplicate_queries.max_count` covers the first recorded queries and can be too low.
- A profile for which no budget applies is reported as `no budgets apply` and counts as within budget.

<details>
<summary>JSON output: fields and an example from the same run</summary>

| Field | Description |
| --- | --- |
| `schemaVersion` | Version of this output format, currently `1`. Independent of the profile `schemaVersion` |
| `summary` | Counts of checked profiles by outcome |
| `profiles[].reference` | The argument as given |
| `profiles[].token`, `profiles[].path` | Token and URL path of the resolved profile |
| `profiles[].status` | `ok`, `violation` or `skipped` |
| `profiles[].notices` | List of strings, see above |
| `profiles[].checks[]` | One entry per applicable budget. `status` is `ok`, `fail` or `n/a` (`actual` is `null`). `sql` only on a failed `duplicate_queries.max_count` |

```json
{
    "schemaVersion": 1,
    "summary": {
        "profiles": 2,
        "within_budget": 0,
        "over_budget": 1,
        "skipped": 1
    },
    "profiles": [
        {
            "reference": "eefe9195053a9",
            "token": "eefe9195053a9",
            "path": "/",
            "status": "violation",
            "notices": [],
            "checks": [
                {
                    "key": "queries.count",
                    "actual": 37,
                    "limit": 30,
                    "status": "fail"
                },
                {
                    "key": "duplicate_queries.max_count",
                    "actual": 25,
                    "limit": 5,
                    "status": "fail",
                    "sql": "SELECT title FROM pages WHERE uid = ? AND deleted = ?"
                },
                {
                    "key": "http.count",
                    "actual": 0,
                    "limit": 3,
                    "status": "ok"
                }
            ]
        },
        {
            "reference": "a55cc00bcba0e",
            "token": "a55cc00bcba0e",
            "path": "/",
            "status": "skipped",
            "notices": [
                "page cache hit, not checked: a cached response is nearly empty by design"
            ],
            "checks": []
        }
    ]
}
```

</details>

### Exit codes

| Code | Meaning |
| --- | --- |
| `0` | Everything is within budget, or only skipped. Also when no budgets are configured, or the budget file has empty `defaults` and `pages`: the command does not look at the profiles and prints `No budgets configured` in text output, an empty report in JSON |
| `1` | At least one profile is over budget |
| `2` | A token or file could not be resolved, the budget file is invalid or unreadable, or the `--format` is unknown |
