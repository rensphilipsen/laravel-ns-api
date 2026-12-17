<?php

namespace RensPhilipsen\NSApi\Actions;

use RensPhilipsen\NSApi\Exceptions\FailedActionException;
use RensPhilipsen\NSApi\MakesHttpRequests;
use RensPhilipsen\NSApi\TransformsCollections;
use RensPhilipsen\NSApi\Resources\Arrival;
use RensPhilipsen\NSApi\Resources\Departure;
use RensPhilipsen\NSApi\Resources\Station;

trait ManagesStations
{
    use MakesHttpRequests, TransformsCollections;

    /**
     * Get all stations, or search them by name.
     *
     * NS only applies the limit to searches, so without a query this returns every station.
     * A search returns at most 10 stations unless you pass a higher limit.
     *
     * @param int $limit
     * @param string|null $query Name to search for, at least 2 characters
     * @param array $countryCodes Country codes to filter by, such as ['nl', 'd', 'b']
     * @return Station[]
     */
    public function getStations(int $limit = 0, ?string $query = null, array $countryCodes = [])
    {
        $stations = $this->get($this->stationsApiUrl ?? 'stations', array_filter([
            'q' => $query,
            'countryCodes' => implode(',', $countryCodes),
            'limit' => $limit > 0 ? $limit : null,
        ], static fn ($value) => $value !== null && $value !== ''));

        return $this->transform($this->guardList($stations), Station::class);
    }

    /**
     * Get all arrivals by station code
     *
     * @param string $code
     * @param int $maxJourneys
     * @return mixed
     */
    public function getArrivalsByStationCode(string $code, int $maxJourneys = 32)
    {
        $payload = $this->get('arrivals', ['station' => $code, 'maxJourneys' => $maxJourneys]);

        return $this->transform($this->guardList($payload['arrivals'] ?? null), Arrival::class);
    }

    /**
     * Get all departures by station code
     *
     * @param string $code
     * @param int $maxJourneys
     * @return mixed
     */
    public function getDeparturesByStationCode(string $code, int $maxJourneys = 32)
    {
        $payload = $this->get('departures', ['station' => $code, 'maxJourneys' => $maxJourneys]);

        return $this->transform($this->guardList($payload['departures'] ?? null), Departure::class);
    }

    /**
     * Plan a trip between two stations.
     *
     * Returns the decoded travel advice; see the Reisinformatie API documentation of
     * /api/v3/trips for the response and for other options, such as dateTime,
     * searchForArrival and viaStation. The URL is resolved relative to the API Url,
     * so a custom NS_API_URL must end in a version segment such as /api/v2/.
     *
     * @param string $fromStation Station code of the origin, such as 'UT'
     * @param string $toStation Station code of the destination, such as 'ASD'
     * @param array $query Other query parameters
     * @return mixed
     */
    public function getTrips(string $fromStation, string $toStation, array $query = [])
    {
        return $this->get('../v3/trips', ['fromStation' => $fromStation, 'toStation' => $toStation] + $query);
    }

    /**
     * @param mixed $items
     * @throws FailedActionException
     */
    private function guardList($items): array
    {
        if (!is_array($items)) {
            throw new FailedActionException('Unexpected response from the NS API.');
        }

        return $items;
    }
}
