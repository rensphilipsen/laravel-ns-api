<?php

namespace RensPhilipsen\NSApi;

use Exception;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Psr7\Query;
use Psr\Http\Message\ResponseInterface;
use RensPhilipsen\NSApi\Exceptions\TimeoutException;
use RensPhilipsen\NSApi\Exceptions\NotFoundException;
use RensPhilipsen\NSApi\Exceptions\ValidationException;
use RensPhilipsen\NSApi\Exceptions\FailedActionException;

/**
 * @property \GuzzleHttp\ClientInterface $guzzle

 */
trait MakesHttpRequests
{
    /**
     * Make a GET request to NS servers and return the response.
     *
     * @param string $uri
     * @return mixed
     * @throws FailedActionException
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function get(string $uri, array $query = [], array $headers = [])
    {
        $options = ['headers' => $headers];
        $query = $this->normalizeQuery($query);

        // Guzzle's query option, even when empty, replaces any query string in the URI.
        if ($query !== []) {
            $options['query'] = Query::build($query, PHP_QUERY_RFC3986, false);
        }

        if ($this->cache === null || $this->cacheTtl <= 0) {
            return $this->request('GET', $uri, $options);
        }

        $baseUri = method_exists($this->guzzle, 'getConfig') ? (string) $this->guzzle->getConfig('base_uri') : '';
        $key = 'nsapi:' . sha1(serialize([$baseUri, $uri, $options]));
        $cached = $this->cache->get($key);

        if ($cached !== null) {
            return $cached;
        }

        $data = $this->request('GET', $uri, $options);

        // Only cache JSON: anything else is an unexpected answer, such as an error page.
        if (is_array($data)) {
            $this->cache->put($key, $data, $this->cacheTtl);
        }

        return $data;
    }

    /**
     * Send booleans as true/false, lists as repeated keys (a=1&a=2), and leave out nulls.
     */
    private function normalizeQuery(array $query): array
    {
        $normalized = [];

        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (is_array($value)) {
                $value = array_values(array_filter($value, static fn ($item) => $item !== null));
                $value = array_map(static fn ($item) => is_bool($item) ? ($item ? 'true' : 'false') : $item, $value);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * Make a POST request to NS servers and return the response.
     *
     * @param string $uri
     * @param array $payload
     * @return mixed
     * @throws FailedActionException
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function post(string $uri, array $payload = [], array $options = [])
    {
        $options = $this->withFormPayload($payload, $options);

        return $this->request('POST', $uri, $options);
    }

    /**
     * Make a PUT request to NS servers and return the response.
     *
     * @param string $uri
     * @param array $payload
     * @return mixed
     * @throws FailedActionException
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function put(string $uri, array $payload = [], array $options = [])
    {
        $options = $this->withFormPayload($payload, $options);

        return $this->request('PUT', $uri, $options);
    }

    /**
     * Make a DELETE request to NS servers and return the response.
     *
     * @param string $uri
     * @param array $payload
     * @return mixed
     * @throws FailedActionException
     * @throws NotFoundException
     * @throws ValidationException
     */
    public function delete(string $uri, array $payload = [], array $options = [])
    {
        $options = $this->withFormPayload($payload, $options);

        return $this->request('DELETE', $uri, $options);
    }

    /**
     * Make a POST request with a JSON payload.
     */
    public function postJson(string $uri, array $payload = [], array $options = [])
    {
        $options['json'] = $payload;

        return $this->request('POST', $uri, $options);
    }

    /**
     * Make a multipart POST request.
     */
    public function postMultipart(string $uri, array $parts = [], array $options = [])
    {
        $options['multipart'] = $parts;

        return $this->request('POST', $uri, $options);
    }

    /**
     * Send the payload as form data, unless the options already contain a body.
     */
    private function withFormPayload(array $payload, array $options): array
    {
        $hasBody = isset($options['form_params'])
            || isset($options['json'])
            || isset($options['multipart'])
            || isset($options['body']);

        if ($payload !== [] && !$hasBody) {
            $options['form_params'] = $payload;
        }

        return $options;
    }

    /**
     * Make request to NS servers and return the response.
     *
     * @param string $verb
     * @param string $uri
     * @param array $options
     * @return mixed
     * @throws FailedActionException
     * @throws NotFoundException
     * @throws ValidationException
     */
    private function request(string $verb, string $uri, array $options = [])
    {
        $response = null;

        try {
            $response = $this->guzzle->request($verb, $uri, $options);
        } catch (ConnectException | NetworkException | ResponseTimeoutException $exception) {
            throw new TimeoutException([
                'message' => $exception->getMessage(),
            ]);
        } catch (BadResponseException $exception) {
            $this->handleRequestError($exception->getResponse());
        } catch (RequestException $exception) {
            throw new FailedActionException($exception->getMessage());
        } catch (GuzzleException $exception) {
            throw new FailedActionException($exception->getMessage());
        }

        if ($response === null) {
            throw new FailedActionException('The request did not return a response.');
        }

        if ($response->getStatusCode() >= 400) {
            $this->handleRequestError($response);
        }

        $data = $this->decodeResponseBody($response);

        if (is_array($data) && array_key_exists('payload', $data)) {
            return $data['payload'];
        }

        return $data;
    }

    /**
     * Decode the HTTP response body.
     *
     * @return mixed
     */
    private function decodeResponseBody(ResponseInterface $response)
    {
        $body = (string) $response->getBody();

        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $body;
        }

        return $decoded;
    }

    /**
     * @param ResponseInterface $response
     * @return void
     * @throws ValidationException
     * @throws NotFoundException
     * @throws FailedActionException
     * @throws Exception
     */
    private function handleRequestError(ResponseInterface $response)
    {
        $statusCode = $response->getStatusCode();
        $body = $this->decodeResponseBody($response);

        if ($statusCode === 422) {
            $errors = is_array($body) ? ($body['errors'] ?? $body) : [];

            throw new ValidationException(is_array($errors) ? $errors : [$errors]);
        }

        $message = $this->errorMessage($body);

        if ($statusCode === 404) {
            throw new NotFoundException($message);
        }

        $message ??= is_array($body) && $body !== [] ? json_encode($body) : null;
        $message ??= is_string($body) ? $body : null;
        $message = $message ?: sprintf('Request failed with status code %d.', $statusCode);

        if ($statusCode === 400 || $statusCode === 429) {
            throw new FailedActionException($message, $statusCode);
        }

        throw new Exception($message, $statusCode);
    }

    /**
     * Read the message from {"message": ...} or {"errors": [{"message": ...}]}.
     *
     * @param mixed $body
     */
    private function errorMessage($body): ?string
    {
        foreach ([$body['message'] ?? null, $body['errors'][0]['message'] ?? null] as $message) {
            if (is_string($message) && $message !== '') {
                return $message;
            }
        }

        return null;
    }

    /**
     * Retry the callback or fail after x seconds.
     *
     * @param integer $timeout
     * @param callable $callback
     * @param integer $sleep
     * @return mixed
     * @throws TimeoutException
     */
    public function retry($timeout, $callback, $sleep = 5)
    {
        $start = time();

        beginning:

        $output = $callback();

        if ($output !== false && $output !== null) {
            return $output;
        }

        if (time() - $start < $timeout) {
            sleep($sleep);

            goto beginning;
        }

        throw new TimeoutException($output);
    }
}
