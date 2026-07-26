<?php

namespace SquareBoat\Sneaker;

/**
 * The result of recording one occurrence of an error.
 */
class Occurrence
{
    /**
     * Whether this occurrence should be emailed.
     *
     * @var bool
     */
    private bool $notify;

    /**
     * How many times this error has been seen inside the current window, or
     * null when the count could not be established.
     *
     * @var int|null
     */
    private ?int $count;

    /**
     * Create a new occurrence instance.
     *
     * @param  bool  $notify
     * @param  int|null  $count
     * @return void
     */
    public function __construct(bool $notify, ?int $count = null)
    {
        $this->notify = $notify;

        $this->count = $count;
    }

    /**
     * An occurrence that should be emailed.
     *
     * @param  int|null  $count
     * @return static
     */
    public static function notify(?int $count = null): self
    {
        return new self(true, $count);
    }

    /**
     * An occurrence that should stay quiet.
     *
     * @param  int|null  $count
     * @return static
     */
    public static function suppress(?int $count = null): self
    {
        return new self(false, $count);
    }

    /**
     * Determine whether this occurrence should be emailed.
     *
     * @return bool
     */
    public function shouldNotify(): bool
    {
        return $this->notify;
    }

    /**
     * How many times this error has been seen, if known.
     *
     * @return int|null
     */
    public function count(): ?int
    {
        return $this->count;
    }
}
