<?php

namespace SquareBoat\Sneaker;

use Psr\Log\LoggerInterface;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Config\Repository;
use Throwable;

class Sneaker
{
    /**
     * The config implementation.
     *
     * @var \Illuminate\Config\Repository
     */
    private Repository $config;

    /**
     * The exception handler implementation.
     *
     * @var \SquareBoat\Sneaker\ErrorHandler
     */
    private ErrorHandler $handler;

    /**
     * The error throttle implementation.
     *
     * @var \SquareBoat\Sneaker\ErrorThrottle
     */
    private ErrorThrottle $throttle;

    /**
     * The mailer instance.
     *
     * @var \Illuminate\Contracts\Mail\Mailer
     */
    private Mailer $mailer;

    /**
     * The log writer implementation.
     *
     * @var \Psr\Log\LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * Create a new sneaker instance.
     *
     * @param  \Illuminate\Config\Repository $config
     * @param  \SquareBoat\Sneaker\ErrorHandler $handler
     * @param  \SquareBoat\Sneaker\ErrorThrottle $throttle
     * @param  \Illuminate\Contracts\Mail\Mailer $mailer
     * @param  \Psr\Log\LoggerInterface $logger
     * @return void
     */
    public function __construct(Repository $config,
                                ErrorHandler $handler,
                                ErrorThrottle $throttle,
                                Mailer $mailer,
                                LoggerInterface $logger)
    {
        $this->config = $config;

        $this->handler = $handler;

        $this->throttle = $throttle;

        $this->mailer = $mailer;

        $this->logger = $logger;
    }

    /**
     * Checks an exception which should be tracked and captures it if applicable.
     *
     * @param  Throwable|\Exception  $exception
     * @param  boolean  $sneaking
     * @return void
     */
    public function captureException(Throwable|\Exception $exception, $sneaking = false): void
    {
        try {
            if ($this->isSilent()) {
                return;
            }

            if ($this->isExceptionFromBot()) {
                return;
            }

            if (! $this->shouldCapture($exception)) {
                return;
            }

            // One broken line of code on a busy server throws on every request
            // that touches it. Count the occurrence and only email when the
            // count crosses a milestone. The sneak command skips the throttle
            // so that testing the integration always sends.
            $occurrence = $sneaking
                        ? Occurrence::notify()
                        : $this->throttle->record($exception);

            if (! $occurrence->shouldNotify()) {
                return;
            }

            $this->capture($exception, $occurrence->count());
        } catch (Throwable $e) {
            $this->report($e, $sneaking);
        }
    }

    /**
     * Capture an exception.
     *
     * @param  Throwable|\Exception  $exception
     * @param  int|null  $occurrences
     * @return void
     */
    private function capture(Throwable|\Exception $exception, ?int $occurrences = null): void
    {
        $recipients = $this->config->get('sneaker.to');

        $subject = $this->handler->convertExceptionToString($exception, $occurrences);

        $body = $this->handler->convertExceptionToHtml($exception, $occurrences);

        $this->mailer->to($recipients)->send(new ErrorMailer($subject, $body));
    }

    /**
     * Log a failure inside Sneaker itself.
     *
     * @param  \Throwable  $exception
     * @param  boolean  $sneaking
     * @return void
     */
    private function report(Throwable $exception, bool $sneaking): void
    {
        try {
            $this->logger->error(sprintf(
                'Exception thrown in Sneaker when capturing an exception (%s: %s)',
                get_class($exception), $exception->getMessage()
            ));

            $this->logger->error($exception);
        } catch (Throwable $e) {
            // The log channel is broken too, most likely because it shares the
            // dependency that is failing. Reporting an error must not become
            // an error of its own, so there is nothing left to do here.
        }

        if ($sneaking) {
            throw $exception;
        }
    }

    /**
     * Checks if sneaker is silent.
     *
     * @return boolean
     */
    private function isSilent(): bool
    {
        return $this->config->get('sneaker.silent', false);
    }

    /**
     * Determine if the exception is in the "capture" list.
     *
     * @param  Throwable|\Exception  $exception
     * @return boolean
     */
    private function shouldCapture(Throwable|\Exception $exception): bool
    {
        $capture = $this->config->get('sneaker.capture');

        if (! is_array($capture)) {
            return false;
        }

        if (in_array('*', $capture)) {
            return true;
        }

        foreach ($capture as $type) {
            if ($exception instanceof $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the exception is from the bot.
     *
     * @return boolean
     */
    private function isExceptionFromBot(): bool
    {
        $ignored_bots = $this->config->get('sneaker.ignored_bots');

        $agent = array_key_exists('HTTP_USER_AGENT', $_SERVER)
                    ? strtolower($_SERVER['HTTP_USER_AGENT'])
                    : null;

        if (is_null($agent)) {
            return false;
        }

        foreach ($ignored_bots as $bot) {
            if ((strpos($agent, $bot) !== false)) {
                return true;
            }
        }

        return false;
    }
}
