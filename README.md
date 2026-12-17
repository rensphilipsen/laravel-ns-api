# Laravel NS API

Laravel wrapper for Nederlandse Spoorwegen APIs.

## Compatibility

- PHP: `^8.1` (including PHP 8.5)
- Laravel / Illuminate Support: `^10.0 || ^11.0 || ^12.0 || ^13.0`
- Guzzle: `^7.19.1 || ^8.8.1`

Laravel 10 depends on Carbon 2, which has open security advisories. Recent Composer versions may refuse to install it.

## Installation

Install via Composer:

```bash
composer require rensphilipsen/laravel-ns-api
```

## Configuration

Publish the configuration:

```bash
php artisan vendor:publish --provider="RensPhilipsen\NSApi\NSApiServiceProvider" --tag="config"
```

Environment variables:

- `NS_SUBSCRIPTION_KEY`
- `NS_API_URL` (default: `https://gateway.apiportal.ns.nl/reisinformatie-api/api/v2/`)
- `NS_DISRUPTIONS_API_URL` (default: `https://gateway.apiportal.ns.nl/disruptions`)
- `NS_STATIONS_API_URL` (default: none, which uses the stations endpoint of `NS_API_URL`)
- `NS_API_CACHE_TTL` (default: `0`, no caching)
- `NS_API_CACHE_STORE` (default: your default cache store)
- `NS_API_CONNECT_TIMEOUT` (default: `10`)
- `NS_API_TIMEOUT` (default: `30`)

## Usage

```php
use RensPhilipsen\NSApi\NSApi;

$api = new NSApi();
```

In Laravel you can also resolve it from the container or use the `NSApi` facade. If you pass your own Guzzle client to the constructor, it must set its own `base_uri`, `Ocp-Apim-Subscription-Key` header and timeouts.

### Stations

```php
$stations = $api->getStations();

// Search by name, optionally filtered by country
$stations = $api->getStations(5, 'utrecht', ['nl']);
```

NS only applies a limit to searches, so without a search term this returns every station. A search returns at most 10 stations unless you pass a higher limit.

NS has deprecated the stations endpoint of the Reisinformatie API. To use the NS-APP Stations API instead, set `NS_STATIONS_API_URL=https://gateway.apiportal.ns.nl/nsapp-stations/v2`; your subscription needs access to that API. It will become the default in 2.0.

### Departures by station code

```php
$departures = $api->getDeparturesByStationCode('ut', 32);
```

### Arrivals by station code

```php
$arrivals = $api->getArrivalsByStationCode('ut', 32);
```

Departures and arrivals have `$messages` with any disruption or maintenance notices, as returned by NS, and `$status` (`ON_STATION`, `INCOMING`, `DEPARTED` or `UNKNOWN`).

### Trips

```php
$advice = $api->getTrips('ut', 'asd', [
    'dateTime' => '2026-12-24T09:00:00+01:00',
    'searchForArrival' => true,
]);
```

This calls `/api/v3/trips` of the Reisinformatie API and returns the decoded response. See the NS documentation for the other options. Pass lists as arrays; they are sent as repeated parameters. The URL is resolved relative to `NS_API_URL`, so a custom value must end in a version segment such as `/api/v2/`.

### Caching

NS allows external, non-paying users 300 requests per 5 minutes, and answers `429` above that. To cache successful GET responses, set `NS_API_CACHE_TTL` to a number of seconds. Errors and responses that are not JSON are not cached. Without Laravel, call `$api->setCache($cacheRepository, 60)`.

### Disruptions API (v3)

```php
// List disruptions/maintenance/calamities
$disruptions = $api->getDisruptions([
    'type' => 'maintenance',
    'isActive' => true,
], 'nl');

// Fetch one disruption by type and id
$singleDisruption = $api->getDisruption('calamity', 'calamity-id', 'en');

// Fetch disruptions for a station
$stationDisruptions = $api->getDisruptionsByStationCode('ut', 'en');
```

`type` is `disruption`, `maintenance` or `calamity`; leave it out to get all three. `isActive` limits maintenance to work that is happening now. These methods return plain arrays. NS only translates calamities, so other items may be in Dutch whatever language you ask for.

### Other NS APIs

`get()` also accepts a full URL, so you can call any NS API that your subscription key covers:

```php
$train = $api->get('https://gateway.apiportal.ns.nl/virtual-train-api/v1/trein/1234', [
    'features' => 'drukte',
]);
```

### Additional HTTP helpers

```php
$api->post('some-endpoint', ['field' => 'value']);
$api->postJson('some-endpoint', ['field' => 'value']);
$api->postMultipart('upload', [
    ['name' => 'file', 'contents' => fopen('/path/to/file', 'r')],
]);
```

## Error handling

Non-2xx responses are mapped to package exceptions where applicable:

- `404` => `NotFoundException`
- `422` => `ValidationException`
- `400` and `429` => `FailedActionException`
- Connection failures and timeouts => `TimeoutException`

Other HTTP failures, such as `401` for an invalid key, throw `Exception`. For `FailedActionException` and `Exception`, `getCode()` returns the HTTP status.

## Package maintenance

This package includes GitHub automation for common package checks and releases:

- CI workflow: tests PHP 8.1 to 8.5 and Laravel 10 to 13 with Guzzle 7 and 8.
- Integrity workflow checks: `composer validate --strict` and `composer audit`.
- Static analysis: `composer analyse` (PHPStan).
- Coverage workflow: `composer test:coverage`, artifact upload, and optional Codecov upload.
- Dependabot updates for Composer dependencies and GitHub Actions.
- Release workflow on version tags (`*.*.*` and `v*.*.*`) that runs tests, creates a GitHub Release, and publishes a provenance attestation.

### Releasing a new version

1. Update `CHANGELOG.md` with the release notes.
2. Commit and merge to your release branch.
3. Create and push a SemVer tag, for example `1.2.0`.
4. The release workflow will run tests and publish the GitHub Release automatically.

### Signed tags

If your organization requires signed tags, create and push an annotated signed tag:

```bash
git tag -s 1.2.0 -m "Release 1.2.0"
git push origin 1.2.0
```
