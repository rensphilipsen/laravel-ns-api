<?php

namespace RensPhilipsen\NSApi\Tests;

use GuzzleHttp\Client;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RensPhilipsen\NSApi\Exceptions\FailedActionException;
use RensPhilipsen\NSApi\Exceptions\NotFoundException;
use RensPhilipsen\NSApi\Exceptions\TimeoutException;
use RensPhilipsen\NSApi\Exceptions\ValidationException;
use RensPhilipsen\NSApi\NSApi;
use RensPhilipsen\NSApi\Resources\Arrival;
use RensPhilipsen\NSApi\Resources\Departure;
use RensPhilipsen\NSApi\Resources\Station;

class NSApiResourcesTest extends TestCase
{
    private const BASE = 'https://gateway.apiportal.ns.nl/reisinformatie-api/api/v2/';

    private const STATIONS = 'https://gateway.apiportal.ns.nl/nsapp-stations/v2';

    private array $history = [];

    public function test_it_gets_departures_for_a_station(): void
    {
        $departures = $this->api(['payload' => ['source' => 'PPV', 'departures' => [[
            'direction' => 'Rotterdam Centraal',
            'departureStatus' => 'INCOMING',
            'product' => ['number' => '2823'],
            'routeStations' => [['uicCode' => '8400258', 'mediumName' => 'Gouda']],
        ]]]])->getDeparturesByStationCode('UT', 5);

        $this->assertSame(self::BASE . 'departures?station=UT&maxJourneys=5', $this->uri());
        $this->assertInstanceOf(Departure::class, $departures[0]);
        $this->assertSame('Rotterdam Centraal', $departures[0]->direction);
        $this->assertSame('INCOMING', $departures[0]->status);
        $this->assertSame('2823', $departures[0]->product->number);
        $this->assertSame('Gouda', $departures[0]->routeStations[0]->mediumName);
    }

    public function test_it_gets_arrivals_for_a_station(): void
    {
        $arrivals = $this->api(['payload' => ['source' => 'PPV', 'arrivals' => [
            ['origin' => 'Gouda', 'arrivalStatus' => 'ON_STATION'],
        ]]])->getArrivalsByStationCode('UT', 5);

        $this->assertSame(self::BASE . 'arrivals?station=UT&maxJourneys=5', $this->uri());
        $this->assertInstanceOf(Arrival::class, $arrivals[0]);
        $this->assertSame('Gouda', $arrivals[0]->origin);
        $this->assertSame('ON_STATION', $arrivals[0]->status);
    }

    public function test_it_gets_stations(): void
    {
        $body = ['payload' => [['code' => 'UT', 'UICCode' => '8400621', 'namen' => ['lang' => 'Utrecht Centraal']]]];

        $stations = $this->api($body)->getStations();
        $this->assertSame(self::BASE . 'stations', $this->uri());
        $this->assertInstanceOf(Station::class, $stations[0]);
        $this->assertSame(8400621, $stations[0]->uicCode);
        $this->assertSame('Utrecht Centraal', $stations[0]->longName);

        $this->api($body)->getStations(3);
        $this->assertSame(self::BASE . 'stations?limit=3', $this->uri());

        $this->api($body)->getStations(5, 'utrecht', ['nl', 'd']);
        $this->assertSame(self::BASE . 'stations?q=utrecht&countryCodes=nl%2Cd&limit=5', $this->uri());
    }

    public function test_the_ns_app_stations_api_can_be_used(): void
    {
        $client = new Client(['base_uri' => self::BASE, 'handler' => $this->stack(new Response(200, [], '{"payload":[]}'))]);

        (new NSApi($client, null, null, null, self::STATIONS))->getStations(0, 'ut');

        $this->assertSame(self::STATIONS . '?q=ut', $this->uri());
    }

    public function test_subclasses_that_skip_the_parent_constructor_still_work(): void
    {
        $api = new class(new Client(['base_uri' => self::BASE, 'handler' => $this->stack(new Response(200, [], '{"payload":[]}'))])) extends NSApi {
            public function __construct(Client $client)
            {
                $this->guzzle = $client;
            }
        };

        $this->assertSame([], $api->getStations());
        $this->assertSame(self::BASE . 'stations', $this->uri());
    }

    public function test_it_sends_lists_as_repeated_parameters(): void
    {
        $this->api([])->getTrips('UT', 'ASD', ['disabledTransportModalities' => ['BUS', 'TRAM'], 'via' => null]);

        $this->assertStringEndsWith(
            'v3/trips?fromStation=UT&toStation=ASD&disabledTransportModalities=BUS&disabledTransportModalities=TRAM',
            $this->uri()
        );
    }

    public function test_it_plans_trips(): void
    {
        $result = $this->api(['trips' => [['uid' => 'a']]])->getTrips('UT', 'ASD', ['searchForArrival' => true]);

        $this->assertSame(
            'https://gateway.apiportal.ns.nl/reisinformatie-api/api/v3/trips?fromStation=UT&toStation=ASD&searchForArrival=true',
            $this->uri()
        );
        $this->assertSame(['trips' => [['uid' => 'a']]], $result);
    }

    public function test_it_maps_journey_messages(): void
    {
        $message = ['id' => '1', 'head' => 'Werkzaamheden', 'type' => 'MAINTENANCE'];
        $attributes = ['messages' => [$message], 'journeyDetailRef' => 'HARP_1'];

        foreach ([new Departure($attributes), new Arrival($attributes)] as $journey) {
            $this->assertSame([$message], $journey->messages);
            $this->assertSame('HARP_1', $journey->journeyDetailRef);
        }

        $this->assertSame([], (new Departure([]))->messages);
    }

    public function test_it_caches_get_requests_when_enabled(): void
    {
        $client = new Client(['base_uri' => self::BASE, 'http_errors' => false, 'handler' => $this->stack(
            new Response(200, [], '{"payload":{"n":1}}'),
            new Response(200, [], '{"payload":{"n":2}}'),
            new Response(200, [], '{"payload":{"n":3}}'),
            new Response(500, [], 'down'),
            new Response(200, [], '{"payload":{"n":4}}'),
        )]);
        $api = (new NSApi($client))->setCache(new CacheRepository(new ArrayStore()), 60);

        $results = [$api->get('stations'), $api->get('stations')];
        $this->assertSame([['n' => 1], ['n' => 1]], $results);
        $this->assertSame(['n' => 2], $api->get('stations', ['q' => 'ut']));
        $this->assertSame(['n' => 3], $api->setCache(null)->get('stations'));

        $api->setCache(new CacheRepository(new ArrayStore()), 60);
        try {
            $api->get('stations');
            $this->fail('Expected an exception.');
        } catch (\Exception $exception) {
            $this->assertSame(500, $exception->getCode());
        }
        $this->assertSame(['n' => 4], $api->get('stations'), 'errors are not cached');
        $this->assertCount(5, $this->history);
    }

    public function test_the_cache_key_depends_on_the_endpoint_base_uri_and_exact_bytes(): void
    {
        $cache = new CacheRepository(new ArrayStore());
        $one = new Client(['base_uri' => self::BASE, 'http_errors' => false, 'handler' => $this->stack(
            new Response(200, [], '{"payload":[1]}'),
            new Response(200, [], '{"payload":[2]}'),
            new Response(200, [], '{"payload":[3]}'),
            new Response(200, [], '{"payload":[4]}'),
        )]);
        $api = (new NSApi($one))->setCache($cache, 60);

        $this->assertSame([1], $api->get('stations'));
        $this->assertSame([2], $api->get('disruptions'));
        $this->assertSame([3], $api->get('stations', ['q' => "Utr\xe9cht"]));
        $this->assertSame([4], $api->get('stations', ['q' => "Zw\xf6lle"]));

        $other = new Client(['base_uri' => 'https://other.test/v2/', 'http_errors' => false, 'handler' => $this->stack(
            new Response(200, [], '{"payload":[5]}'),
        )]);
        $this->assertSame([5], (new NSApi($other))->setCache($cache, 60)->get('stations'));
    }

    public function test_unexpected_responses_are_not_cached(): void
    {
        $client = new Client(['base_uri' => self::BASE, 'http_errors' => false, 'handler' => $this->stack(
            new Response(200, [], '<html>maintenance</html>'),
            new Response(200, [], '{"payload":[]}'),
        )]);
        $api = (new NSApi($client))->setCache(new CacheRepository(new ArrayStore()), 60);

        $this->assertSame('<html>maintenance</html>', $api->get('stations'));
        $this->assertSame([], $api->get('stations'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_empty_or_null_config_values_use_the_defaults(): void
    {
        eval('function config($key = null, $default = null) { return $key === "nsapi.timeout" ? "" : null; }');

        $client = (new \ReflectionProperty(NSApi::class, 'guzzle'))->getValue(new NSApi(null, 'secret'));
        $config = (new \ReflectionProperty(Client::class, 'config'))->getValue($client);

        $this->assertSame(self::BASE, (string) $config['base_uri']);
        $this->assertSame(10.0, $config['connect_timeout']);
        $this->assertSame(30.0, $config['timeout']);
    }

    public function test_it_keeps_a_query_string_in_the_uri(): void
    {
        $this->api([])->get('departures?station=UT');

        $this->assertSame(self::BASE . 'departures?station=UT', $this->uri());
    }

    public function test_it_sends_booleans_as_words(): void
    {
        $this->api([])->getDisruptions(['type' => 'maintenance', 'isActive' => true]);

        $this->assertSame('https://gateway.apiportal.ns.nl/disruptions/v3?type=maintenance&isActive=true', $this->uri());
    }

    public function test_it_accepts_disruption_types_as_returned_by_the_api(): void
    {
        $this->api([])->getDisruption('CALAMITY', 'abc');

        $this->assertSame('https://gateway.apiportal.ns.nl/disruptions/v3/calamity/abc', $this->uri());
    }

    public function test_it_rejects_unknown_disruption_types(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->api([])->getDisruption('strike', 'abc');
    }

    #[DataProvider('delays')]
    public function test_it_calculates_the_delay(string $actual, ?int $expected): void
    {
        $times = ['plannedDateTime' => '2026-12-17T10:00:00+0100', 'actualDateTime' => "2026-12-17T{$actual}+0100"];

        $this->assertSame($expected, (new Departure($times))->getDelay());
        $this->assertSame($expected, (new Arrival($times))->getDelay());
    }

    public static function delays(): array
    {
        return [
            'late' => ['10:05:30', 5],
            'under a minute' => ['10:00:30', null],
            'on time' => ['10:00:00', null],
            'early' => ['09:55:00', null],
        ];
    }

    #[DataProvider('unexpectedBodies')]
    public function test_it_throws_on_an_unexpected_response(string $method, string $body): void
    {
        $this->expectException(FailedActionException::class);

        $this->apiWith(new Response(200, [], $body))->{$method}('1');
    }

    public static function unexpectedBodies(): array
    {
        return [
            ['getStations', '<html></html>'],
            ['getDeparturesByStationCode', '<html></html>'],
            ['getDeparturesByStationCode', '{"payload":{}}'],
            ['getArrivalsByStationCode', '{"payload":null}'],
        ];
    }

    public function test_failed_requests_expose_the_status_and_message(): void
    {
        $cases = [
            [429, '{"message":"slow down"}', FailedActionException::class, 429, 'slow down'],
            [400, '{"errors":[{"message":"bad type","code":400}]}', FailedActionException::class, 400, 'bad type'],
            [401, '{"message":"no key"}', \Exception::class, 401, 'no key'],
            [503, '', \Exception::class, 503, 'Request failed with status code 503.'],
            [500, 'oops', \Exception::class, 500, 'oops'],
            [404, '{"message":["odd"]}', NotFoundException::class, 0, 'The resource you are looking for could not be found.'],
        ];

        foreach ($cases as [$status, $body, $class, $code, $message]) {
            try {
                $this->apiWith(new Response($status, [], $body))->get('stations');
                $this->fail("Expected an exception for status $status.");
            } catch (\Exception $exception) {
                $this->assertSame($class, get_class($exception));
                $this->assertSame($code, $exception->getCode());
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function test_validation_errors_may_be_a_string(): void
    {
        try {
            $this->apiWith(new Response(422, [], '{"errors":"invalid"}'))->get('stations');
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame(['invalid'], $exception->errors());
        }
    }

    public function test_guzzle_8_timeouts_become_timeout_exceptions(): void
    {
        if (!class_exists(NetworkTimeoutException::class)) {
            $this->markTestSkipped('Guzzle 7 reports timeouts as ConnectException.');
        }

        $this->expectException(TimeoutException::class);

        $this->apiWith(new NetworkTimeoutException('timed out', new Request('GET', 'stations')))->get('stations');
    }

    #[DataProvider('bodyMethods')]
    public function test_an_explicit_body_wins_over_the_payload(string $method): void
    {
        $this->api([])->{$method}('x', ['a' => 'b'], ['json' => ['c' => 'd']]);
        $this->assertSame('{"c":"d"}', (string) end($this->history)['request']->getBody());

        $this->api([])->{$method}('x', ['a' => 'b'], ['body' => 'raw']);
        $this->assertSame('raw', (string) end($this->history)['request']->getBody());

        $this->api([])->{$method}('x', ['a' => 'b'], ['multipart' => [['name' => 'f', 'contents' => 'v']]]);
        $request = end($this->history)['request'];
        $this->assertStringStartsWith('multipart/form-data', $request->getHeaderLine('Content-Type'));
        $this->assertStringNotContainsString('a=b', (string) $request->getBody());
    }

    public static function bodyMethods(): array
    {
        return [['post'], ['put'], ['delete']];
    }

    public function test_the_default_client_is_authenticated_and_keeps_the_api_version(): void
    {
        foreach (['https://example.test/api/v2', 'https://example.test/api/v2/'] as $url) {
            $client = (new \ReflectionProperty(NSApi::class, 'guzzle'))->getValue(new NSApi(null, 'secret', $url));
            $config = (new \ReflectionProperty(Client::class, 'config'))->getValue($client);

            $this->assertSame('https://example.test/api/v2/', (string) $config['base_uri']);
            $this->assertSame('secret', $config['headers']['Ocp-Apim-Subscription-Key']);
            $this->assertSame(10.0, $config['connect_timeout']);
            $this->assertSame(30.0, $config['timeout']);
        }
    }

    private function api(array $body): NSApi
    {
        return $this->apiWith(new Response(200, [], json_encode($body)));
    }

    /**
     * @param Response|\Throwable $result
     */
    private function apiWith($result): NSApi
    {
        return new NSApi(new Client([
            'base_uri' => self::BASE,
            'handler' => $this->stack($result),
            'http_errors' => false,
        ]));
    }

    /**
     * @param Response|\Throwable ...$results
     */
    private function stack(...$results): HandlerStack
    {
        $stack = HandlerStack::create(new MockHandler($results));
        $stack->push(Middleware::history($this->history));

        return $stack;
    }

    private function uri(): string
    {
        return (string) end($this->history)['request']->getUri();
    }
}
