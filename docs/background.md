# Background

How the profiler decides whether a request is profiled, and what a profile can and cannot show.

## How activation is decided

There are four ways to turn profiling on, checked cheapest first for every request. [`TYPO3_REQUEST_PROFILER=0`](configuration.md#typo3_request_profiler) is a kill switch that wins over all of them.

| # | Mechanism | Scope | Needs a cache flush |
| --- | --- | --- | --- |
| 1 | [Development context](usage.md#profile-every-request-in-development) | Every request, always | No |
| 2 | [`TYPO3_REQUEST_PROFILER_FORCE`](usage.md#profile-outside-development) | Every request on that instance | No |
| 3 | [Temporary toggle](usage.md#profile-for-a-limited-time) | Every request, until expiry | No |
| 4 | [HTTP header trigger](usage.md#profile-one-request-and-get-its-artifact) | A single request | No |

Query and log instrumentation is wired up unconditionally at bootstrap, as a cheap in-memory append per request. That is why none of the four mechanisms needs a cache flush to take effect.

The temporary toggle follows the topology of `var/log`. If it is node-local, `profiler:activate` only affects the node it runs on. If `var/` is shared across a multi-node setup, the toggle applies to every node reading that state file, so plan its scope accordingly.

The `meta.activationMode` field of a profile records why profiling was active: `context`, `stateFile` or `header`. It does not record whether the header trigger was also sent.

## Page cache hits

A profile of a full page cache hit is nearly empty. This is expected, not a bug: use [`meta.activationMode`](reference/profile-format.md#top-level-fields) together with the section keys present to tell it apart from a wrong mode or context.

Bypassing the cache would change the very behaviour being profiled. Profile a deliberately warmed or cleared cache instead of relying on `no_cache`, which modern TYPO3 discourages anyway. For the same reason `profiler:check` skips page cache hits and `profiler:compare` marks a comparison across them as not comparable.

## Symfony HttpClient calls

Symfony HttpClient responses are lazy. A call is recorded once its body was read (`getContent()`, `toArray()`), once the response was canceled, or, as the fallback, when the response object is destroyed. Reading only the status or the headers does not record it yet.

`withOptions()` returns a decorated client again. Headers and bodies are never recorded, and the URL is masked like every other URL in the profile. A response that is still unfinished when it is destroyed reports the `total_time` reached by then.
