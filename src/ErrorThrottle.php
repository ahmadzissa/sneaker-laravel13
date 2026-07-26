<?php

namespace SquareBoat\Sneaker;

use Illuminate\Cache\ArrayStore;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts how often each error happens and only lets a handful of them through
 * as email.
 *
 * One broken line of code on a busy server can throw hundreds of thousands of
 * times in a few minutes. Every occurrence is counted in the cache, but an
 * email only goes out when the count crosses a milestone: the 1st, 2nd, 5th,
 * 10th, 50th, 100th and so on. A 400,000 hit incident therefore arrives as a
 * dozen emails that read "occurrence #50,000" rather than 400,000 identical
 * ones, and you still see how bad it is getting.
 *
 * Counters are per error, so a brand new error is never hidden behind a noisy
 * old one. They expire after the configured window, so an error that comes
 * back tomorrow starts counting - and notifying - again.
 */
class ErrorThrottle
{
    /**
     * The parts of an exception used to build a fingerprint when none are
     * configured.
     *
     * @var array<int, string>
     */
    private const DEFAULT_FINGERPRINT = ['class', 'file', 'line', 'message'];

    /**
     * The occurrence counts that trigger an email when none are configured.
     *
     * @var array<int, int>
     */
    private const DEFAULT_MILESTONES = [
        1, 2, 5, 10, 50, 100, 500, 1000, 5000, 10000, 50000, 100000, 500000, 1000000,
    ];

    /**
     * The config implementation.
     *
     * @var \Illuminate\Config\Repository
     */
    private Repository $config;

    /**
     * The cache factory implementation.
     *
     * @var \Illuminate\Contracts\Cache\Factory
     */
    private CacheFactory $cache;

    /**
     * The log writer implementation.
     *
     * @var \Psr\Log\LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * The current counter generation, bumped by sneaker:forget.
     *
     * @var int|null
     */
    private ?int $generation = null;

    /**
     * Whether a throttle problem has already been reported this request.
     *
     * @var bool
     */
    private bool $warned = false;

    /**
     * Create a new error throttle instance.
     *
     * @param  \Illuminate\Config\Repository $config
     * @param  \Illuminate\Contracts\Cache\Factory $cache
     * @param  \Psr\Log\LoggerInterface $logger
     * @return void
     */
    public function __construct(Repository $config,
                                CacheFactory $cache,
                                LoggerInterface $logger)
    {
        $this->config = $config;

        $this->cache = $cache;

        $this->logger = $logger;
    }

    /**
     * Record one occurrence of the given exception and decide whether it is
     * worth an email.
     *
     * @param  \Throwable  $exception
     * @return \SquareBoat\Sneaker\Occurrence
     */
    public function record(Throwable $exception): Occurrence
    {
        if (! $this->enabled()) {
            return Occurrence::notify();
        }

        try {
            $cache = $this->store();

            if (is_null($cache)) {
                return Occurrence::notify();
            }

            $ttl = $this->ttl();

            $key = $this->key($exception);

            // Create the counter with an expiry before touching it. On several
            // drivers increment() on a missing key writes it with no expiry at
            // all, which would leave the count stuck for good.
            $cache->add($key, 0, $ttl);

            $count = $cache->increment($key);

            // A driver that cannot count. Keep notifying rather than going
            // quiet, since a missed error is worse than a repeated one.
            if (! is_int($count) || $count < 1) {
                return Occurrence::notify();
            }

            $milestone = $this->milestoneReached($count);

            if (is_null($milestone)) {
                return Occurrence::suppress($count);
            }

            // Two requests can come away with the same count on drivers whose
            // increment is not atomic, and a lost update can skip a milestone
            // entirely. Claiming the milestone with add(), which is atomic
            // everywhere, settles both: exactly one request sends, and it
            // sends for the highest milestone the count has passed.
            if (! $cache->add($key . ':sent:' . $milestone, 1, $ttl)) {
                return Occurrence::suppress($count);
            }

            if ($this->overallLimitReached($cache, $ttl)) {
                return Occurrence::suppress($count);
            }

            return Occurrence::notify($count);
        } catch (Throwable $e) {
            // Throttling must never swallow an error report. If the cache is
            // unreachable we fall back to emailing.
            $this->warn(sprintf(
                'Sneaker could not reach its throttle cache (%s: %s), sending the email anyway.',
                get_class($e), $e->getMessage()
            ));

            return Occurrence::notify();
        }
    }

    /**
     * Reset every counter so errors start notifying from scratch.
     *
     * Counter keys are per error and cannot be listed on most drivers, so
     * rather than hunting them down the generation is bumped and the old keys
     * are left to expire on their own.
     *
     * @return boolean
     */
    public function forget(): bool
    {
        try {
            $cache = $this->store();

            if (is_null($cache)) {
                return false;
            }

            $next = $this->generation() + 1;

            $cache->forever($this->prefix() . 'generation', $next);

            $this->generation = $next;

            return true;
        } catch (Throwable $e) {
            $this->warn(sprintf(
                'Sneaker could not reset its throttle cache (%s: %s).',
                get_class($e), $e->getMessage()
            ));

            return false;
        }
    }

    /**
     * Build the fingerprint identifying the given exception.
     *
     * @param  \Throwable  $exception
     * @return string
     */
    public function fingerprint(Throwable $exception): string
    {
        $parts = $this->config->get('sneaker.throttle.fingerprint', self::DEFAULT_FINGERPRINT);

        if (is_array($parts)) {
            $parts = array_filter($parts, 'is_string');
        }

        if (! is_array($parts) || empty($parts)) {
            $parts = self::DEFAULT_FINGERPRINT;
        }

        $available = [
            'class' => get_class($exception),
            'file' => $exception->getFile(),
            'line' => (string) $exception->getLine(),
            'message' => $exception->getMessage(),
            'code' => (string) $exception->getCode(),
        ];

        $values = [];

        foreach ($parts as $part) {
            $values[] = $available[$part] ?? '';
        }

        return sha1(implode('|', $values));
    }

    /**
     * The highest configured milestone the given count has reached, if any.
     *
     * @param  int  $count
     * @return int|null
     */
    private function milestoneReached(int $count): ?int
    {
        $reached = null;

        foreach ($this->milestones() as $milestone) {
            if ($count >= $milestone && ($reached === null || $milestone > $reached)) {
                $reached = $milestone;
            }
        }

        return $reached;
    }

    /**
     * The occurrence counts that are worth an email.
     *
     * @return array<int, int>
     */
    private function milestones(): array
    {
        $milestones = $this->config->get('sneaker.throttle.milestones', self::DEFAULT_MILESTONES);

        if (! is_array($milestones)) {
            return self::DEFAULT_MILESTONES;
        }

        $milestones = array_map('intval', array_filter($milestones, 'is_numeric'));

        $milestones = array_filter($milestones, function ($milestone) {
            return $milestone > 0;
        });

        return empty($milestones) ? self::DEFAULT_MILESTONES : $milestones;
    }

    /**
     * Determine whether this window has already sent as many emails as it is
     * allowed to, counting every error together.
     *
     * This is the backstop. Counters are per error, so an error whose message
     * carries a changing value - an id, a url, a timestamp - produces a fresh
     * counter every time and would still flood the inbox. The overall limit
     * caps the damage no matter how the fingerprints fall.
     *
     * @param  \Illuminate\Contracts\Cache\Repository  $cache
     * @param  int|null  $ttl
     * @return boolean
     */
    private function overallLimitReached(Cache $cache, ?int $ttl): bool
    {
        $limit = (int) $this->config->get('sneaker.throttle.max_per_window', 50);

        if ($limit < 1) {
            return false;
        }

        $key = $this->prefix() . $this->generation() . ':sent-total';

        $cache->add($key, 0, $ttl);

        $sent = $cache->increment($key);

        if (! is_int($sent) || $sent <= $limit) {
            return false;
        }

        $this->warn(sprintf(
            'Sneaker has already sent %d error emails in this window and is holding the rest back. '
            . 'Raise sneaker.throttle.max_per_window if you want more, or drop "message" from '
            . 'sneaker.throttle.fingerprint so errors group together instead of splitting apart.',
            $limit
        ));

        return true;
    }

    /**
     * Checks if error throttling is enabled.
     *
     * @return boolean
     */
    private function enabled(): bool
    {
        return (bool) $this->config->get('sneaker.throttle.enabled', true);
    }

    /**
     * Resolve the cache store holding the counters.
     *
     * @return \Illuminate\Contracts\Cache\Repository|null
     */
    private function store(): ?Cache
    {
        $name = $this->config->get('sneaker.throttle.store', 'file');

        $cache = $this->cache->store($name ?: null);

        $driver = method_exists($cache, 'getStore') ? $cache->getStore() : null;

        // The array store lives inside a single request, so every count would
        // restart at one and every request would email. Better to say so out
        // loud than to pretend the throttle is working.
        if ($driver instanceof ArrayStore) {
            $this->warn(
                'Sneaker cannot throttle errors: the "' . ($name ?: 'default') . '" cache store keeps nothing '
                . 'between requests. Set SNEAKER_CACHE_STORE to a persistent store such as redis, file or database.'
            );

            return null;
        }

        return $cache;
    }

    /**
     * The cache key counting occurrences of the given exception.
     *
     * @param  \Throwable  $exception
     * @return string
     */
    private function key(Throwable $exception): string
    {
        return $this->prefix() . $this->generation() . ':' . $this->fingerprint($exception);
    }

    /**
     * The prefix every Sneaker cache key carries.
     *
     * @return string
     */
    private function prefix(): string
    {
        return (string) $this->config->get('sneaker.throttle.prefix', 'sneaker:');
    }

    /**
     * The current counter generation.
     *
     * @return int
     */
    private function generation(): int
    {
        if (! is_null($this->generation)) {
            return $this->generation;
        }

        $cache = $this->store();

        $value = is_null($cache) ? null : $cache->get($this->prefix() . 'generation');

        return $this->generation = is_numeric($value) ? (int) $value : 0;
    }

    /**
     * How long counters are kept, in seconds.
     *
     * @return int|null
     */
    private function ttl(): ?int
    {
        $minutes = (int) $this->config->get('sneaker.throttle.ttl', 60);

        return $minutes > 0 ? $minutes * 60 : null;
    }

    /**
     * Report a throttle problem, at most once per request.
     *
     * @param  string  $message
     * @return void
     */
    private function warn(string $message): void
    {
        if ($this->warned) {
            return;
        }

        $this->warned = true;

        try {
            $this->logger->warning($message);
        } catch (Throwable $e) {
            // A logger that throws while we are already reporting an error
            // must not turn into a fatal. There is nowhere left to complain.
        }
    }
}
