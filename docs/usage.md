# Usage

Turn profiling on, find the profile of a request, and compare or check profiles in CI.

## Profile every request in Development

1. Run TYPO3 in the `Development` application context.
1. Request any frontend page.

Every request writes a profile to `var/log/profiles/{request_id}.json`, with no configuration. [`TYPO3_REQUEST_PROFILER=0`](configuration.md#typo3_request_profiler) turns it off.

## Profile outside Development

1. Set [`TYPO3_REQUEST_PROFILER_FORCE=1`](configuration.md#typo3_request_profiler_force) on the instance, for example a staging server.
1. Request any frontend page.

Every request on that instance writes a profile.

> [!WARNING]
> Set `TYPO3_REQUEST_PROFILER_FORCE` deliberately and never in real production.

## Profile for a limited time

An xdebug-style toggle for a quick investigation on an environment that otherwise stays off.

1. Turn profiling on, for 15 minutes by default:

    ```bash
    vendor/bin/typo3 profiler:activate --duration=1h
    ```

1. Request the pages you want to profile.
1. Turn it off before it expires, if you are done earlier:

    ```bash
    vendor/bin/typo3 profiler:deactivate
    ```

Every request writes a profile until the toggle expires. The toggle is a state file under `var/log/`, so it reaches only the nodes that share that directory, see [How activation is decided](background.md#how-activation-is-decided). Options: [`profiler:activate`](reference/commands.md#profileractivate).

## Profile one request and get its artifact

"The newest profile" is ambiguous once requests run concurrently. Automated tooling (Playwright, curl, LLM agents) sends the `Typo3-Profiler` header instead and gets the profile's token back.

1. Send the header. In Development any value except `0` works; outside Development the value must be [`TYPO3_REQUEST_PROFILER_SECRET`](configuration.md#typo3_request_profiler_secret):

    ```bash
    curl -H "Typo3-Profiler: 1" https://shop.ddev.site/
    curl -H "Typo3-Profiler: $TYPO3_REQUEST_PROFILER_SECRET" https://staging.shop.example/
    ```

1. Read the token from the response header:

    ```text
    Typo3-Profiler-Artifact: eefe9195053a9
    ```

1. Open `var/log/profiles/eefe9195053a9.json`, or pass the token to the CLI or MCP tooling.

The response is marked `Cache-Control: no-store`, so the header never ends up in a CDN or Varnish cache. The trigger works on top of any other activation, and it bypasses [`TYPO3_REQUEST_PROFILER_MIN_MS`](configuration.md#typo3_request_profiler_min_ms) for that one request. A request that throws has no response and so no token header; its profile is still written, find it with [`ProfileReader::latest()`](reference/profile-format.md#reading-profiles).

> [!IMPORTANT]
> Outside Development, the trigger is **hard-disabled** unless [`TYPO3_REQUEST_PROFILER_SECRET`](configuration.md#typo3_request_profiler_secret) has at least 32 characters (for example `openssl rand -hex 32`). Accept the trigger only over TLS; behind a reverse proxy this depends on correct `reverseProxySSL` and trusted-proxy configuration.

## Compare two profiles

1. Take a baseline profile before your change and note its token.
1. Make the change and take a second profile of the same page.
1. Compare them:

    ```bash
    vendor/bin/typo3 profiler:compare eefe9195053a9 5c3287961ad2c
    ```

The output lists only the metrics and queries that changed. Profiles are pruned after [`TYPO3_REQUEST_PROFILER_KEEP`](configuration.md#typo3_request_profiler_keep), so copy the baseline file elsewhere and pass its path to keep it through a longer test run. Details: [`profiler:compare`](reference/commands.md#profilercompare).

## Fail CI on a budget violation

`profiler:check` answers "is this page still cheap enough?": a new N+1 pattern fails the pipeline the day it is introduced.

1. Write a [budget file](reference/budget-file.md), for example `config/profiler-budgets.json`:

    ```json
    {
      "defaults": {
        "queries.count": 100,
        "duplicate_queries.max_count": 5,
        "http.count": 3
      }
    }
    ```

1. Point [`TYPO3_REQUEST_PROFILER_BUDGETS`](configuration.md#typo3_request_profiler_budgets) at it, in DDEV through `.ddev/config.yaml`:

    ```yaml
    web_environment:
      - TYPO3_REQUEST_PROFILER_BUDGETS=config/profiler-budgets.json
    ```

1. Collect the tokens of your E2E run with the header trigger and check them at the end:

    ```bash
    vendor/bin/typo3 profiler:check eefe9195053a9 5c3287961ad2c
    ```

The command exits with `1` when a profile is over budget, which fails the run. Raise [`TYPO3_REQUEST_PROFILER_KEEP`](configuration.md#typo3_request_profiler_keep) (default `50`) when a run produces more profiles than that, or the tokens from the start of the run are gone when the check runs.

> [!TIP]
> Gate on count budgets (`queries.count`, `duplicate_queries.max_count`, `http.count`, `log.by_level.error`). They are deterministic for a page and a data set. Millisecond budgets (`*_ms`) depend on the machine and fluctuate in CI, so use generous limits or leave them out of a gating run.

<details>
<summary>Playwright: collect the tokens and run the check after the suite</summary>

```ts
import { test } from '@playwright/test';
import { execFileSync } from 'node:child_process';

const tokens = new Set<string>();

test.beforeEach(async ({ page }) => {
  await page.setExtraHTTPHeaders({ 'Typo3-Profiler': '1' });
  page.on('response', (response) => {
    const token = response.headers()['typo3-profiler-artifact'];
    if (token) {
      tokens.add(token);
    }
  });
});

test.afterAll(() => {
  if (tokens.size > 0) {
    execFileSync('ddev', ['exec', 'vendor/bin/typo3', 'profiler:check', ...tokens], { stdio: 'inherit' });
  }
});
```

</details>

## Record Symfony HttpClient calls

Calls through TYPO3's Guzzle client factory are recorded out of the box. Calls with `symfony/http-client` need the `ProfilingHttpClient` decorator, which records them into the same `http` and `slow_http` sections.

1. Install `symfony/http-client-contracts`, which TYPO3 core does not require. Any `symfony/http-client` pulls it in. Without it the extension works as before and the decorator stays unregistered.
1. If `Symfony\Contracts\HttpClient\HttpClientInterface` is registered as a container service, nothing else is needed: it is decorated automatically. Nothing happens when no such service exists.
1. If an extension builds the client itself, wrap it:

    ```php
    use KonradMichalik\Typo3RequestProfiler\Profiling\Collector\HttpCollector;
    use KonradMichalik\Typo3RequestProfiler\Profiling\Instrumentation\Http\ProfilingHttpClient;
    use Symfony\Component\HttpClient\HttpClient;
    use TYPO3\CMS\Core\Utility\GeneralUtility;

    $client = new ProfilingHttpClient(
        HttpClient::create(),
        GeneralUtility::makeInstance(HttpCollector::class),
    );
    ```

The calls appear in the next profile. When a call counts as recorded: [Symfony HttpClient calls](background.md#symfony-httpclient-calls).
