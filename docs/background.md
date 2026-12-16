# Background

How the profiler decides whether a request is profiled, and what a profile can and cannot show.

## How activation is decided

There are four ways to turn profiling on. For every request the middleware checks them in the order below and stops at the first match, which also sets `meta.activationMode`. [`TYPO3_REQUEST_PROFILER=0`](configuration.md#typo3_request_profiler) is a kill switch checked before all of them.

| Order | Mechanism | Scope | `activationMode` |
| --- | --- | --- | --- |
| 1 | [Temporary toggle](usage.md#profile-for-a-limited-time) | Every request, until expiry | `stateFile` |
| 2 | [Development context](usage.md#profile-every-request-in-development) | Every request, always | `context` |
| 2 | [`TYPO3_REQUEST_PROFILER_FORCE`](usage.md#profile-outside-development) | Every request on that instance | `context` |
| 3 | [HTTP header trigger](usage.md#profile-one-request-and-get-its-artifact) | A single request | `header` |

So an active toggle records `stateFile` even in Development, and a forced profile on staging records `context` like Development does: `meta.applicationContext` tells the two apart. The mode does not record whether the header was also sent; a valid header still returns the token and bypasses sampling on any activated request.

Query and log instrumentation is wired up unconditionally at bootstrap, as a cheap in-memory append per request. That is why none of the four mechanisms needs a cache flush to take effect.

The temporary toggle follows the topology of `var/log`. If it is node-local, `profiler:activate` only affects the node it runs on. If `var/` is shared across a multi-node setup, the toggle applies to every node reading that state file, so plan its scope accordingly.

PSR-14 event timing is the exception to the per-request decision. Activation is decided in the middleware, after the first events are dispatched, so [`TYPO3_REQUEST_PROFILER_EVENTS`](configuration.md#typo3_request_profiler_events) wraps the dispatcher for every request while it is set. Every request pays for the timing, but only activated requests write a profile. The flag works with every mechanism above, also outside Development.

## Page cache hits

A profile of a full page cache hit is nearly empty. This is expected, not a bug: use [`meta.activationMode`](reference/profile-format.md#top-level-fields) together with the section keys present to tell it apart from a wrong mode or context.

Bypassing the cache would change the very behaviour being profiled. Profile a deliberately warmed or cleared cache instead of relying on `no_cache`, which modern TYPO3 discourages anyway. For the same reason `profiler:check` skips page cache hits and `profiler:compare` marks a comparison across them as not comparable.

## Symfony HttpClient calls

Symfony HttpClient responses are lazy. A call is recorded once its body was read (`getContent()`, `toArray()`), once the response was canceled, or, as the fallback, when the response object is destroyed. Reading only the status or the headers does not record it yet.

`withOptions()` returns a decorated client again. Headers and bodies are never recorded, and the URL is masked like every other URL in the profile. A response that is still unfinished when it is destroyed reports the `total_time` reached by then.
