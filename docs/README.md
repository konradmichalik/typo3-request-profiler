# Documentation

A dev-only profiler that writes one JSON profile per TYPO3 frontend request. Start with [Usage](usage.md).

| Chapter | What's inside |
| --- | --- |
| [Usage](usage.md) | Turn profiling on in and outside Development, get the profile of one request, compare profiles, fail CI on a budget, record Symfony HttpClient calls |
| [Configuration](configuration.md) | The nine environment variables: activation, header secret, sampling, retention, tracing, event timing, budget file |
| [Reference](reference.md) | [Commands](reference/commands.md), [Profile format](reference/profile-format.md), [Budget file](reference/budget-file.md) |
| [Background](background.md) | How activation is decided, page cache hits, when Symfony HttpClient calls are recorded |
