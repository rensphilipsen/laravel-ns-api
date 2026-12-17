<?php

namespace RensPhilipsen\NSApi\Resources;

use Illuminate\Support\Carbon;

class Arrival
{

    /**
     * Origin of the arrival
     *
     * @var string
     */
    public $origin;

    /**
     * Name of the arrival
     *
     * @var string
     */
    public $name;

    /**
     * Planned date time of the arrival
     *
     * @var string
     */
    public $plannedDateTime;

    /**
     * Planned timezone offset of the arrival
     *
     * @var int
     */
    public $plannedTimeZoneOffset;

    /**
     * Actual date time of the arrival
     *
     * @var string
     */
    public $actualDateTime;

    /**
     * Actual timezone offset of the arrival
     *
     * @var int
     */
    public $actualTimeZoneOffset;

    /**
     * Planned track of the arrival
     *
     * @var string
     */
    public $plannedTrack;

    /**
     * Actual track of the arrival
     *
     * @var string
     */
    public $actualTrack;


    /**
     * Product of the arrival
     *
     * @var Product
     */
    public $product;

    /**
     * Train category of the arrival
     *
     * @var string
     */
    public $trainCategory;

    /**
     *  Is the arrival cancelled
     *
     * @var bool
     */
    public $cancelled;

    /**
     * Status of the arrival: ON_STATION, INCOMING, DEPARTED or UNKNOWN.
     * Cancellation is reported separately in $cancelled.
     *
     * @var string
     */
    public $status;

    /**
     * Messages about the journey, such as disruptions or maintenance, as returned by the API
     *
     * @var array
     */
    public $messages = [];

    /**
     * Reference to the journey details
     *
     * @var string|null
     */
    public $journeyDetailRef;

    public function __construct(array $attributes)
    {
        $this->fill($attributes);
        unset($this->attributes);
    }

    public function fill(array $attributes)
    {
        $this->origin = $attributes['origin'] ?? null;
        $this->name = $attributes['name'] ?? null;
        $this->plannedDateTime = $attributes['plannedDateTime'] ?? null;
        $this->plannedTimeZoneOffset = $attributes['plannedTimeZoneOffset'] ?? null;
        $this->actualDateTime = $attributes['actualDateTime'] ?? null;
        $this->actualTimeZoneOffset = $attributes['actualTimeZoneOffset'] ?? null;
        $this->plannedTrack = $attributes['plannedTrack'] ?? null;
        $this->actualTrack = $attributes['actualTrack'] ?? null;
        $this->product = isset($attributes['product']) && is_array($attributes['product']) ? new Product($attributes['product']) : null;
        $this->trainCategory = $attributes['trainCategory'] ?? null;
        $this->cancelled = $attributes['cancelled'] ?? null;
        $this->messages = $attributes['messages'] ?? [];
        $this->journeyDetailRef = $attributes['journeyDetailRef'] ?? null;
        $this->status = $attributes['arrivalStatus'] ?? null;
    }

    /**
     * Get the delay in whole minutes, or null when there is none.
     *
     * @return int|null
     */
    public function getDelay()
    {
        if ($this->plannedDateTime === null || $this->actualDateTime === null) {
            return null;
        }

        $plannedDateTime = Carbon::parse($this->plannedDateTime);
        $actualDateTime = Carbon::parse($this->actualDateTime);
        $difference = (int) $plannedDateTime->diffInMinutes($actualDateTime, false);

        return $difference > 0 ? $difference : null;
    }
}
