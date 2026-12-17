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
     * Get all stations
     *
     * NS only applies the limit to searches, so this normally returns every station.
     *
     * @return mixed
     */
    public function getStations(int $limit = 0)
    {
        $stations = $this->get('stations', $limit > 0 ? ['limit' => $limit] : []);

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
