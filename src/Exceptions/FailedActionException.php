<?php

namespace RensPhilipsen\NSApi\Exceptions;

use Exception;

class FailedActionException extends Exception
{
    /**
     * Create a new exception instance.
     *
     * @param $message
     * @param int $code The HTTP status code, or 0 when there was no response.
     */
    public function __construct($message, int $code = 0)
    {
        parent::__construct($message, $code);
    }
}