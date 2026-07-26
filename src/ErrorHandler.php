<?php

namespace SquareBoat\Sneaker;

use Illuminate\View\Factory;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\ErrorHandler\Exception\FlattenException;


class ErrorHandler
{
    /**
     * The view factory implementation.
     *
     * @var \Illuminate\View\Factory
     */
    private Factory $view;

    /**
     * Create a new exception handler instance.
     *
     * @param  \Illuminate\View\Factory $view
     * @return void
     */
    public function __construct(Factory $view)
    {
        $this->view = $view;
    }

    /**
     * Create a string for the given exception.
     *
     * @param  \Exception $exception
     * @param  int|null $occurrences
     * @return string
     */
    public function convertExceptionToString($exception, ?int $occurrences = null): string
    {
        return $this->view->make('sneaker::email.subject', compact('exception', 'occurrences'))->render();
    }

    /**
     * Create a html for the given exception.
     *
     * @param  \Exception  $exception
     * @param  int|null $occurrences
     * @return string
     */
    public function convertExceptionToHtml(\Throwable $exception, ?int $occurrences = null): string
    {
        $flat = $this->getFlattenedException($exception);

        $renderer = new HtmlErrorRenderer(true);

        return $this->decorate($renderer->getBody($flat), $renderer->getStylesheet($flat), $flat, $occurrences);

    }

    /**
     * Converts the Exception in a PHP Exception to be able to serialize it.
     *
     * @param $exception
     * @return FlattenException
     */
    private function getFlattenedException($exception): FlattenException
    {
        if (!$exception instanceof FlattenException) {
            $exception = FlattenException::createFromThrowable($exception);
        }

        return $exception;
    }

    /**
     * Get the html response content.
     *
     * @param  string  $content
     * @param  string  $css
     * @param  mixed  $exception
     * @param  int|null  $occurrences
     * @return string
     */
    private function decorate(string $content, string $css, $exception, ?int $occurrences = null): string
    {
        $content = $this->removeTitle($content);

        return $this->view->make('sneaker::email.body', compact('content', 'css', 'exception', 'occurrences'))->render();
    }

    /**
     * Removes title from content as it is same for all exceptions and has no real value.
     *
     * @param  string  $content
     * @return string
     */
    private function removeTitle(string $content): string
    {
        $titles = [
            'Whoops, looks like something went wrong.',
            'Sorry, the page you are looking for could not be found.',
        ];

        foreach ($titles as $title) {
            $content = str_replace("<h1>{$title}</h1>", '', $content);
        }

        return $content;
    }
}
