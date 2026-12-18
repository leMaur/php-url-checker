# Changelog

All notable changes to `php-url-checker` will be documented in this file.

## 4.0.0 - 2026-12-18

### Breaking changes

- A `303` response with a `Location` header is followed. Its status code was returned before.
- A redirect with a relative `Location` header is followed, and a redirect with no `Location` header (or an empty one) is returned as it is. Both returned status `500` before.
- A URL that cannot be parsed, such as `http://`, returns status `500` with `FailureKind::InvalidUrl`. `check()` threw a `MalformedUriException` before.
- `UrlChecker::fake()` serves one queued item per request and then repeats the last one. Every request of a check was served the first item before, so a test that queues several items can now get another result.

### New

- `CheckData::$failureKind` (`Lemaur\UrlChecker\Enums\FailureKind`) tells why a check ended without an HTTP response: `DnsResolution`, `ConnectionFailed`, `Timeout`, `Tls`, `InvalidUrl` or `Unknown`. It is `null` when a server answered. The status code of a failed check is still `500`.
- `check()` takes a `headers` argument for extra request headers. A `User-Agent` entry replaces the whole default user agent. `Authorization` and `Cookie` are not sent on when a redirect leads to another origin.

### Upgrade

1. Change the constraint to `^4.0`.
2. If your code treats status `303` or `500` as a final answer, read the breaking changes above: some of those checks now follow the redirect.
3. If your code catches an exception from `check()` for a malformed URL, test for `FailureKind::InvalidUrl` instead.
4. If a test queues more than one item with `UrlChecker::fake()`, check that the order matches the requests of the check.

### What's Changed

* docs: update CHANGELOG for 3.0.0 by @github-actions\[bot\] in https://github.com/leMaur/php-url-checker/pull/47
* Sign the CHANGELOG commit by @leMaur in https://github.com/leMaur/php-url-checker/pull/48
* Hold new Composer releases for five days by @leMaur in https://github.com/leMaur/php-url-checker/pull/49
* Run every test job when one of them fails by @leMaur in https://github.com/leMaur/php-url-checker/pull/51
* Report why a check failed, follow relative redirects, send extra headers by @leMaur in https://github.com/leMaur/php-url-checker/pull/50

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/3.0.0...4.0.0

## 3.0.0 - 2026-12-17

### What's Changed

* docs: update CHANGELOG for 2.1.1 by @github-actions\[bot\] in https://github.com/leMaur/php-url-checker/pull/40
* chore(deps): bump stefanzweifel/changelog-updater-action from 1.12.0 to 1.13.3 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/43
* chore(deps): bump peter-evans/create-pull-request from 8.1.1 to 8.1.3 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/42
* Run Dependabot auto-merge on pull_request by @leMaur in https://github.com/leMaur/php-url-checker/pull/45
* Drop PHP 8.2 support by @leMaur in https://github.com/leMaur/php-url-checker/pull/46
* chore(deps): bump stefanzweifel/changelog-updater-action from 1.13.3 to 1.13.4 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/44

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/2.1.1...3.0.0

## 2.1.1 - 2026-10-21

### What's Changed

* fix(deps): require patched guzzlehttp/guzzle by @leMaur in https://github.com/leMaur/php-url-checker/pull/38
* chore(deps): upgrade to Pest 5, PHPStan 2 and Rector 2 by @leMaur in https://github.com/leMaur/php-url-checker/pull/39

The minimum Guzzle version is now `^7.15.2 || ^8.0.1`. Earlier 7.x releases and 8.0.0 are affected by CVE-2026-69246 (a noncanonical host can bypass host-based checks) and CVE-2026-69245 (a noncanonical cookie domain keeps subdomain scope). The public API is unchanged.

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/2.1.0...2.1.1

## 2.1.0 - 2026-07-21

### What's Changed

* docs: update CHANGELOG for 2.0.1 by @github-actions\[bot\] in https://github.com/leMaur/php-url-checker/pull/27
* docs(ci): correct stale rationale comment in dependabot-auto-merge by @leMaur in https://github.com/leMaur/php-url-checker/pull/28
* Bump actions/checkout from 6.0.2 to 6.0.3 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/29
* Bump shivammathur/setup-php from 2.37.1 to 2.37.2 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/30
* Bump ramsey/composer-install from 5c2bcf28d7b060ef3c601d7b476d5430a7b46c27 to 26d8a556604053a9612623447203a691f406fbe6 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/31
* ci: set persist-credentials: false on checkout steps by @leMaur in https://github.com/leMaur/php-url-checker/pull/32
* Bump actions/checkout from 6.0.3 to 7.0.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/33
* Bump actions/checkout from 7.0.0 to 7.0.1 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/34
* Widen guzzlehttp/guzzle constraint to ^7.8 || ^8.0 and add PHP 8.5 to CI by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/35

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/2.0.1...2.1.0

## 2.0.1 - 2026-06-01

### What's Changed

* docs: update CHANGELOG for 2.0.0 by @github-actions\[bot\] in https://github.com/leMaur/php-url-checker/pull/25
* chore(ci): add Composer malware + advisory audit gate by @leMaur in https://github.com/leMaur/php-url-checker/pull/26

### New Contributors

* @github-actions\[bot\] made their first contribution in https://github.com/leMaur/php-url-checker/pull/25

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/2.0.0...2.0.1

## 2.0.0 - 2026-05-27

### What's Changed

* Bump ramsey/composer-install from 3 to 4 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/17
* Bump dependabot/fetch-metadata from 2.5.0 to 3.0.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/18
* Bump dependabot/fetch-metadata from 3.0.0 to 3.1.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/19
* chore: drop EOL PHP 8.1, modernize test toolchain by @leMaur in https://github.com/leMaur/php-url-checker/pull/21
* Add maxRedirects guard to UrlChecker by @leMaur in https://github.com/leMaur/php-url-checker/pull/20
* chore: SHA-pin all actions + gate Dependabot auto-merge on tests by @leMaur in https://github.com/leMaur/php-url-checker/pull/22
* fix(ci): code-style check-only (no codebase mutation) by @leMaur in https://github.com/leMaur/php-url-checker/pull/23
* chore(ci): PR-based changelog + squash (branch-protection rollout) by @leMaur in https://github.com/leMaur/php-url-checker/pull/24

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/1.1.2...2.0.0

## 1.1.2 - 2026-01-06

### What's Changed

* Bump dependabot/fetch-metadata from 2.2.0 to 2.3.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/6
* Bump aglipanci/laravel-pint-action from 2.4 to 2.5 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/7
* Bump dependabot/fetch-metadata from 2.3.0 to 2.4.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/8
* Bump stefanzweifel/git-auto-commit-action from 5 to 6 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/9
* Potential fix for code scanning alert no. 2: Workflow does not contain permissions by @leMaur in https://github.com/leMaur/php-url-checker/pull/10
* Potential fix for code scanning alert no. 1: Workflow does not contain permissions by @leMaur in https://github.com/leMaur/php-url-checker/pull/11
* Bump aglipanci/laravel-pint-action from 2.5 to 2.6 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/12
* Bump actions/checkout from 4 to 5 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/13
* Bump stefanzweifel/git-auto-commit-action from 6 to 7 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/14
* Bump actions/checkout from 5 to 6 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/15
* Bump dependabot/fetch-metadata from 2.4.0 to 2.5.0 by @dependabot\[bot\] in https://github.com/leMaur/php-url-checker/pull/16

### New Contributors

* @leMaur made their first contribution in https://github.com/leMaur/php-url-checker/pull/10

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/1.1.1...1.1.2

## v1.1.1 - 2024-11-06

### What's Changed

* Bump ramsey/composer-install from 2 to 3 by @dependabot in https://github.com/leMaur/php-url-checker/pull/2
* Bump aglipanci/laravel-pint-action from 2.3.1 to 2.4 by @dependabot in https://github.com/leMaur/php-url-checker/pull/3
* Bump dependabot/fetch-metadata from 2.0.0 to 2.1.0 by @dependabot in https://github.com/leMaur/php-url-checker/pull/4
* Bump dependabot/fetch-metadata from 2.1.0 to 2.2.0 by @dependabot in https://github.com/leMaur/php-url-checker/pull/5

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/1.1.0...1.1.1

## v1.1.0 - 2024-03-24

### What's Changed

* Add `connect-timeout` and `timeout` parameters to `check` method on `UrlChecker` class by @leMaur
* Add type for headers array into CheckData.php by @leMaur
* Extract headers and pass them into CheckData.php by @leMaur

**Full Changelog**: https://github.com/leMaur/php-url-checker/compare/1.0.0...1.1.0

## v1.0.0 - 2024-03-23

### What's Changed

* Bump dependabot/fetch-metadata from 1.6.0 to 2.0.0 by @dependabot in https://github.com/leMaur/php-url-checker/pull/1

### New Contributors

* @dependabot made their first contribution in https://github.com/leMaur/php-url-checker/pull/1

**Full Changelog**: https://github.com/leMaur/php-url-checker/commits/1.0.0
