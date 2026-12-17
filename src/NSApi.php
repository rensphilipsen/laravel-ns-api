<?php

namespace RensPhilipsen\NSApi;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use Illuminate\Contracts\Cache\Repository as Cache;

class NSApi
{
    use MakesHttpRequests,
        TransformsCollections,
        Actions\ManagesStations,
        Actions\ManagesDisruptions;

    /**
     * Client use to make requests
     */
    protected ClientInterface $guzzle;

    /**
     * API Key of NS
     *
     * @var string
     */
    protected $apiKey;

    /**
     * API Url of NS
     *
     * @var string
     */
    protected $apiUrl;

    /**
     * Disruptions API Url of NS
     *
     * @var string
     */
    protected $disruptionsApiUrl;

    /**
     * Stations API Url of NS. Null uses the stations endpoint of the API Url.
     *
     * @var string|null
     */
    protected $stationsApiUrl;

    /**
     * Cache for GET responses, if enabled
     */
    private ?Cache $cache = null;

    /**
     * Seconds to cache GET responses
     */
    private int $cacheTtl = 0;

    /**
     * NSApi constructor.
     *
     * An injected client must carry its own base_uri, subscription key header and timeouts:
     * $apiKey and $apiUrl only configure the default client.
     */
    public function __construct(
        ?ClientInterface $client = null,
        ?string $apiKey = null,
        ?string $apiUrl = null,
        ?string $disruptionsApiUrl = null,
        ?string $stationsApiUrl = null
    )
    {
        $this->apiKey = $apiKey ?? $this->readConfig('nsapi.api_key', '');
        $this->apiUrl = $apiUrl ?? $this->readConfig('nsapi.api_url', 'https://gateway.apiportal.ns.nl/reisinformatie-api/api/v2/');
        $this->disruptionsApiUrl = $disruptionsApiUrl ?? $this->readConfig('nsapi.disruptions_api_url', 'https://gateway.apiportal.ns.nl/disruptions');
        $this->stationsApiUrl = $stationsApiUrl ?? $this->readConfig('nsapi.stations_api_url');
        $this->guzzle = $client ?? $this->setupGuzzleClient();
        $this->setupCacheFromConfig();
    }

    /**
     * Cache GET responses for the given number of seconds. Pass null or 0 to disable.
     *
     * @return $this
     */
    public function setCache(?Cache $cache, int $ttl = 60)
    {
        $this->cache = $cache;
        $this->cacheTtl = $cache === null ? 0 : max(0, $ttl);

        return $this;
    }

    protected function readConfig(string $key, $default = null)
    {
        if (!function_exists('\\config')) {
            return $default;
        }

        $value = \config($key);

        // An empty environment variable gives '', which should not disable a timeout or URL.
        return $value === null || $value === '' ? $default : $value;
    }

    /**
     * Use the configured cache when running in a Laravel application with nsapi.cache_ttl set.
     */
    protected function setupCacheFromConfig(): void
    {
        $ttl = (int) $this->readConfig('nsapi.cache_ttl', 0);

        if ($ttl <= 0 || !function_exists('\\app') || !\app()->bound('cache')) {
            return;
        }

        $this->setCache(\app('cache')->store($this->readConfig('nsapi.cache_store')), $ttl);
    }

    /**
     * Setup the Guzzle Client
     */
    protected function setupGuzzleClient(): ClientInterface
    {
        $headers = [
            'Ocp-Apim-Subscription-Key' => $this->apiKey
        ];

        $options = [
            'base_uri' => rtrim($this->apiUrl, '/') . '/',
            'headers'  => $headers,
            'http_errors' => false,
            'connect_timeout' => (float) $this->readConfig('nsapi.connect_timeout', 10),
            'timeout' => (float) $this->readConfig('nsapi.timeout', 30),
        ];

        return new GuzzleClient($options);
    }
}
