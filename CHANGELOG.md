# Changelog
All notable changes to `laravel-ns-api` will be documented in this file

## 1.3.0 - 2026-12-17

This release fixes the station methods, which sent no query parameters in 1.2.0. Upgrade from 1.2.0 is recommended.

### Added
- `getStations()` can use the NS-APP Stations API: set `NS_STATIONS_API_URL=https://gateway.apiportal.ns.nl/nsapp-stations/v2`. NS has deprecated the stations endpoint of the Reisinformatie API, which is still the default and will change in 2.0.
- `getStations()` can search by name and filter by country code.
- Added `getTrips()` for the trip planner.
- Departures and arrivals now include `$messages` and `$journeyDetailRef`.
- Optional caching of GET responses (`NS_API_CACHE_TTL`, `NS_API_CACHE_STORE`, `setCache()`). Errors and non-JSON responses are not cached.
- Releases now include the source archive and its checksum, and the provenance attestation covers the archive.

### Fixed
- Fixed `getStations()`, `getArrivalsByStationCode()` and `getDeparturesByStationCode()` sending no query parameters. This was broken in 1.2.0.
- Fixed `getDelay()` returning fractions of a minute, and reporting early trains as delayed on Laravel 10. It now returns whole minutes.
- Fixed request timeouts on Guzzle 8 throwing `FailedActionException` instead of `TimeoutException`.
- Fixed `getDisruption()` rejecting the upper-case types that the API returns.
- Fixed boolean query values being sent as `1` and `0` instead of `true` and `false`.
- Fixed `post()`, `put()` and `delete()` overriding or conflicting with a body passed in the options.
- Fixed `NS_API_URL` losing its last path segment when it had no trailing slash.
- Config values that are `null` now use the default. Use `0` for no timeout.
- Unexpected API responses now throw package exceptions instead of a `TypeError`.
- Array query values are sent as repeated parameters (`a=1&a=2`), which is what the NS APIs expect.
- Empty config values, such as `NS_API_TIMEOUT=`, now use the defaults instead of disabling the timeout.

### Changed
- `NSApi` has a new public method `setCache()`. Subclasses that declare a method with that name need to rename it.
- `getCode()` on `FailedActionException` and on the generic `Exception` now returns the HTTP status.
- Raised the minimum Guzzle versions to 7.19.1 and 8.8.1 because of security advisories.

## 1.2.0 - 2026-08-26
- Added compatibility with `guzzlehttp/guzzle:^8.0` while keeping support for `^7.8`.
- Added explicit support for PHP 8.5 and Laravel 13 (`illuminate/support:^13`).
- Improved HTTP handling:
	- Correctly maps non-2xx responses to package exceptions.
	- Converts connection failures to `TimeoutException`.
	- Returns full decoded response when the `payload` wrapper is not present.
	- Added `postJson()` and `postMultipart()` helper methods.
- Added disruptions API wrapper methods:
	- `getDisruptions()`
	- `getDisruption()`
	- `getDisruptionsByStationCode()`
- Added request timeout config options and disruptions API URL config.
- Fixed package alias registration to the correct facade class.
- Fixed namespace casing and resource hydration edge cases for newer PHP versions.
- Added PHPUnit test suite covering request methods, payload modes, error handling, and timeout behavior.

## 1.0.0 - 2020-05-05
Initial setup

## 1.0.1 - 2020-10-04
 - Add `Product` and `RouteStation` entities.
 - Update the name of the fields being used on the NS API for entity `Departure`.
 - Add new method `getDelay()` to calculate the actual delay of the departure.