<?php

return [

    /**
     * API Url of the NS API
     */
    'api_url' => env('NS_API_URL', 'https://gateway.apiportal.ns.nl/reisinformatie-api/api/v2/'),

    /**
     * Disruptions API Url of NS
     */
    'disruptions_api_url' => env('NS_DISRUPTIONS_API_URL', 'https://gateway.apiportal.ns.nl/disruptions'),

    /**
     * Stations API Url of NS. The old stations endpoint of the Reisinformatie API
     * (https://gateway.apiportal.ns.nl/reisinformatie-api/api/v2/stations) is deprecated.
     */
    'stations_api_url' => env('NS_STATIONS_API_URL', 'https://gateway.apiportal.ns.nl/nsapp-stations/v2'),

    /**
     * Cache GET responses for this many seconds. 0 disables caching.
     */
    'cache_ttl' => env('NS_API_CACHE_TTL', 0),

    /**
     * Cache store to use. Null uses the default store.
     */
    'cache_store' => env('NS_API_CACHE_STORE'),

    /**
     * Maximum time in seconds to wait while connecting.
     */
    'connect_timeout' => env('NS_API_CONNECT_TIMEOUT', 10),

    /**
     * Maximum total request time in seconds.
     */
    'timeout' => env('NS_API_TIMEOUT', 30),

    /**
     * API Key of the NS API
     */
    'api_key' => env('NS_SUBSCRIPTION_KEY', '')

];