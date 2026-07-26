<?php

use Symfony\Component\ErrorHandler\Error\FatalError;

return [

    /*
    |--------------------------------------------------------------------------
    | Sends an email on Exception or be silent
    |--------------------------------------------------------------------------
    |
    | Should we email error traces?
    |
    */
    'silent' => env('SNEAKER_SILENT', true),

    /*
    |--------------------------------------------------------------------------
    | A list of the exception types that should be captured.
    |--------------------------------------------------------------------------
    |
    | For which exception class emails should be sent?
    |
    | You can also use '*' in the array which will in turn captures every
    | exception.
    |
    */
    'capture' => [
        FatalError::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Error email recipients
    |--------------------------------------------------------------------------
    |
    | Email stack traces to these addresses.
    |
    */

    'to' => explode(',', env('SNEAKER_TO', '')),

    /*
    |--------------------------------------------------------------------------
    | Ignore Crawler Bots
    |--------------------------------------------------------------------------
    |
    | For which bots should we NOT send error emails?
    |
    */
    'ignored_bots' => [
        'yandexbot',        // YandexBot
        'googlebot',        // Googlebot
        'bingbot',          // Microsoft Bingbot
        'slurp',            // Yahoo! Slurp
        'ia_archiver',      // Alexa
    ],

    /*
    |--------------------------------------------------------------------------
    | Error throttling
    |--------------------------------------------------------------------------
    |
    | One broken line of code on a busy server throws on every request that
    | touches it, which is how a single mistake turns into hundreds of
    | thousands of identical emails in a few minutes.
    |
    | Sneaker counts every occurrence in the cache but only emails when the
    | count crosses a milestone: the 1st, 2nd, 5th, 10th, 50th and so on. The
    | same incident then arrives as a dozen emails that tell you how bad it is
    | getting, instead of one per request. Counters are kept per error, so a
    | brand new problem is never hidden behind a noisy old one.
    |
    */
    'throttle' => [

        /*
        | Turn throttling on or off. With it off you get one email per
        | captured exception, which is what earlier versions did.
        */
        'enabled' => env('SNEAKER_THROTTLE', true),

        /*
        | How many minutes an error is counted for. When the window passes
        | without the error happening again its counter is dropped, so if it
        | comes back later it notifies from the first occurrence again. Use 0
        | to count forever, though then you only hear about each error once.
        */
        'ttl' => (int) env('SNEAKER_THROTTLE_TTL', 60),

        /*
        | Which cache store holds the counters. It has to survive between
        | requests, so the "array" store will not work, and it should be
        | shared by every server behind your load balancer - "file" counts
        | per machine. Redis is the right answer under real traffic. Set this
        | to null to use your application's default cache store.
        */
        'store' => env('SNEAKER_CACHE_STORE', 'file'),

        /*
        | Which occurrence counts are worth an email. The defaults give you
        | roughly a dozen emails no matter how large the incident gets, and
        | each one carries the occurrence number so you can see the shape of
        | it. Nothing is sent past the last milestone until the window resets.
        */
        'milestones' => [
            1, 2, 5, 10, 50, 100, 500, 1000, 5000, 10000, 50000, 100000, 500000, 1000000,
        ],

        /*
        | The most emails Sneaker will send in one window, counting every
        | error together. This is the backstop: errors whose message carries a
        | changing value - an id, a url, a timestamp - get a counter each and
        | would otherwise still fill your inbox. Set 0 to remove the cap.
        */
        'max_per_window' => (int) env('SNEAKER_THROTTLE_MAX', 50),

        /*
        | What makes two errors "the same". Drop 'message' from this list if
        | your error messages carry changing values, so that "User 12 not
        | found" and "User 88 not found" count as one error rather than two.
        |
        | Supported: class, file, line, message, code
        */
        'fingerprint' => ['class', 'file', 'line', 'message'],

        /*
        | The prefix every Sneaker cache key carries.
        */
        'prefix' => env('SNEAKER_THROTTLE_PREFIX', 'sneaker:'),
    ],
];
