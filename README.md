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
- `NS_API_CONNECT_TIMEOUT` (default: `10`)
- `NS_API_TIMEOUT` (default: `30`)

## Usage

```php
use RensPhilipsen\NSApi\NSApi;

$api = new NSApi();
```

### Stations

```php
$stations = $api->getStations();
```

NS only applies a limit to searches, so this returns every station.

### Departures by station code

```php
$departures = $api->getDeparturesByStationCode('ut', 32);
```

### Arrivals by station code

```php
$arrivals = $api->getArrivalsByStationCode('ut', 32);
```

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

NS allows external, non-paying users 300 requests per 5 minutes on the Reisinformatie API and answers `429` above that, so cache responses where you can.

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
