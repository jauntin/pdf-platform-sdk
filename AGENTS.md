# PDF Platform SDK

Laravel package wrap PDF Platform HTTP API (`platform` repo, local API on port 8010). Create templates, create documents, get document + links. Consumer apps (`gatherguard/backend`, `gbli-events/backend`, `basicare-plus/backend`, `accident-and-health-microservice`) install from GitHub VCS with `^4.0.0`. Breaking change = new major tag for all four.

## Request flow

`*Request::request(*RequestData)` → `Client::request()` → Laravel `Http` → `*ResponseData`.

- One endpoint = `Request` subclass (`$method`, `$path`) + `RequestData` + `ResponseData` in feature folder (`Auth/`, `Document/`, `Template/`).
- `Data` map keys by reflection on public properties: snake_case API ↔ camelCase PHP. Unknown key throw `InvalidInputException`. New API response field = new public property, else response parse fail.
- `Client` auth lazily with OAuth client credentials. Token cached under `pdf_platform_access_token`, fetched under `Cache::lock` (consumer cache store must support locks). On 401, re-auth once, retry once.
- Config keys `location`, `clientId`, `clientSecret` from `PDFPLATFORM_*` env (`config/config.php`).

## Commands

Run inside app container at `/workspace/pdf-platform-sdk`. No composer scripts, call binaries direct:

- `vendor/bin/phpunit`
- `vendor/bin/pint --test`
- `vendor/bin/phpstan` (level 8 on `src`)

`composer.lock` and `vendor/` gitignored. "Composer detected issues in your platform" error = `vendor/` built on different PHP. Run `composer update` in container.

## Tests and CI

Tests never hit real service. `Client` tests fake HTTP with `Http::fake`. `Request` tests mock `Client` with Mockery.

`GoldenTest` pin wire requests and parsed responses to text snapshot in `tests/Unit/__snapshots__/` (`spatie/phpunit-snapshot-assertions`). Text snapshot keep exact bytes, JSON snapshot would ignore key order and `1.0` vs `1`. Red after intended change: run `UPDATE_SNAPSHOTS=true vendor/bin/phpunit`, review snapshot diff in PR. CI set `CREATE_SNAPSHOTS=false`: missing snapshot fail, not pass.

CI run PHPUnit with both `--prefer-lowest` and `--prefer-stable`. Code must work on lowest versions `composer.json` allow. On PRs, CI run Pint, push fix commit — pull before push again.
