# Documentation

Documentation for the TYPO3 extension `typo3_request_profiler`.

| Topic | What's inside |
|-------|---------------|
| [Activation](activation.md) | Development context, forcing it elsewhere via an env var, the `profiler:activate` CLI toggle, and the HTTP header trigger for per-request correlation |
| [Configuration](configuration.md) | Sampling threshold, retention, query tracing, and PSR-14 event timing |
| [Profile Format](profile-format.md) | The full JSON schema, provenance metadata, and the `ProfileReader` read API |
| [Compare](compare.md) | `profiler:compare`: diff two profiles, with text and JSON output |
| [Budgets](budgets.md) | `profiler:check`: check profiles against performance budgets and fail CI on violations, with a Playwright example |
