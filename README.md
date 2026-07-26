# Laravel Exception Notifications

An easy way to send emails with stack trace whenever an exception occurs on the server for Laravel applications.

![sneaker example image](sneaker.png?raw=true "Sneaker")

## Install

### Install via Composer

#### For Laravel 7.x, please use the [v7 branch](https://github.com/squareboat/sneaker/tree/v7)!
#### For Laravel 8.x and up, please use the [main branch](https://github.com/squareboat/sneaker)!

```
$ composer require squareboat/sneaker
```

### Add Sneaker's Exception Capturing
#### For Laravel < 11
Add exception capturing to `app/Exceptions/Handler.php`:

```php
public function report(Exception $exception)
{
    app('sneaker')->captureException($exception);

    parent::report($exception);
}
```

#### For Laravel 11.x
Add exception capturing to `bootstrap/app.php`:

```php
return Application::configure(basePath: dirname(__DIR__))
    
    (...)
    
    ->withExceptions(function (Exceptions $exceptions) {

        $exceptions->report(function (\Throwable $e){
            app('sneaker')->captureException($e);
        });
        
    })->create();
```



### Configuration File

Create the Sneaker configuration file  with this command:

```bash
$ php artisan vendor:publish --provider="SquareBoat\Sneaker\SneakerServiceProvider"
```

The config file will be published in  `config/sneaker.php`

Following are the configuration attributes used for the Sneaker.

#### silent

The package comes with `'silent' => true,` configuration by default, since you probably don't want error emailing enabled on your development environment. Especially if you've set `'debug' => true,`.

```php
'silent' => env('SNEAKER_SILENT', true),
```

For sending emails when an exception occurs set `SNEAKER_SILENT=false` in your `.env` file.


#### capture

It contains the list of the exception types that should be captured. You can add your exceptions here for which you want to send error emails.

By default, the package has included `Symfony\Component\Debug\Exception\FatalErrorException::class`.

```php
'capture' => [
    Symfony\Component\Debug\Exception\FatalErrorException::class,
],
```

You can also use `'*'` in the `$capture` array which will in turn captures every exception.

```php
'capture' => [
    '*'
],
```

To use this feature you should add the following code in `app/Exceptions/Handler.php`:

```php
public function report(Exception $exception)
{
    if ($this->shouldReport($exception)) {
        app('sneaker')->captureException($exception);
    }

    parent::report($exception);
}
```

#### to

This is the list of recipients of error emails. Set it in `SNEAKER_TO=` in your `.env` file.
Multiple addresses can be added as a comma-separated list.

```php
'to' => explode(',', env('SNEAKER_TO', '')),
```

#### ignored_bots

This is the list of bots for which we should NOT send error emails.

```php
'ignored_bots' => [
    'googlebot',        // Googlebot
    'bingbot',          // Microsoft Bingbot
    'slurp',            // Yahoo! Slurp
    'ia_archiver',      // Alexa
],
```

#### throttle

Without this, one broken line of code on a busy server sends one email per request. At 10,000 requests a second that is 400,000 identical emails before you have finished reading the first one.

Sneaker counts every occurrence in the cache but only emails when the count crosses a **milestone** — the 1st, 2nd, 5th, 10th, 50th, 100th and so on. The same incident arrives as about a dozen emails, each one telling you how bad it is getting:

```
[Sneaker] | Error | Server - api.example.com | Environment - production | Occurrence #1
[Sneaker] | Error | Server - api.example.com | Environment - production | Occurrence #2
[Sneaker] | Error | Server - api.example.com | Environment - production | Occurrence #5
...
[Sneaker] | Error | Server - api.example.com | Environment - production | Occurrence #100,000
```

Counters are kept **per error**, so a brand new problem is never hidden behind a noisy old one, and they expire after the window, so an error that comes back tomorrow notifies again from the first occurrence.

```php
'throttle' => [
    'enabled' => env('SNEAKER_THROTTLE', true),
    'ttl' => (int) env('SNEAKER_THROTTLE_TTL', 60),
    'store' => env('SNEAKER_CACHE_STORE', 'file'),
    'milestones' => [1, 2, 5, 10, 50, 100, 500, 1000, 5000, 10000, 50000, 100000, 500000, 1000000],
    'max_per_window' => (int) env('SNEAKER_THROTTLE_MAX', 50),
    'fingerprint' => ['class', 'file', 'line', 'message'],
    'prefix' => env('SNEAKER_THROTTLE_PREFIX', 'sneaker:'),
],
```

| Key | What it does |
| --- | --- |
| `enabled` | Set `SNEAKER_THROTTLE=false` to go back to one email per captured exception. |
| `ttl` | Minutes an error is counted for. Once a window passes without the error happening, its counter is dropped and it notifies from the first occurrence again. Use `0` to count forever — though then you only hear about each error once. |
| `store` | Which cache store holds the counters. **It has to survive between requests, so the `array` store will not work**, and it should be shared by every server behind your load balancer — `file` counts per machine, so three servers means three times the emails. Under real traffic use `redis`. Set to `null` to use your application's default store. |
| `milestones` | Which occurrence counts are worth an email. The defaults cap you at about a dozen emails no matter how large the incident gets; nothing further is sent until the window resets. |
| `max_per_window` | The most emails Sneaker will send in one window, counting every error together. This is the backstop for errors that refuse to group — see `fingerprint` below. Set `0` to remove the cap. |
| `fingerprint` | What makes two errors "the same". Supported parts: `class`, `file`, `line`, `message`, `code`. |
| `prefix` | The prefix every Sneaker cache key carries. |

##### A note on `fingerprint`

If your error messages carry a changing value — an id, a url, a timestamp — then `'message'` splits one problem into thousands of separate errors, each with its own counter, each notifying at *its* first occurrence. `ModelNotFoundException: No query results for model [User] 12` and `... [User] 88` are the same bug from the same line, but not the same fingerprint.

Drop `'message'` and they group by throw site instead:

```php
'fingerprint' => ['class', 'file', 'line'],
```

`max_per_window` is what saves you if you get this wrong.

##### Safety

Throttling never swallows an error report. If the cache store is unreachable, misconfigured, or cannot count, Sneaker logs a warning and sends the email anyway — a missed error is worse than a repeated one.

Each errored request costs about four cache operations, so during a flood the throttle is doing 4× your error rate. That is nothing for Redis and quite a lot for the `file` store.

## Customize

If you need to customize the subject and body of email, run following command:

```bash
$ php artisan vendor:publish --provider="SquareBoat\Sneaker\SneakerServiceProvider"
```

> Note - Don't run this command again if you have run it already.

Now the email's subject and body view are located in the `resources/views/vendor/sneaker` directory.

We have passed the thrown exception object `$exception` in the view which you can use to customize the view to fit your needs. Alongside it you get `$occurrences` — how many times this error has happened in the current window, or `null` when the count is not known:

```blade
@if(($occurrences ?? null) > 1)
    This error has now happened {{ number_format($occurrences) }} times.
@endif
```

> If you published these views before upgrading, your copies will not show the occurrence count until you add that snippet — the package's own copies already have it.

## Sneak
### Test your integration
To verify that Sneaker is configured correctly and our integration is working, use `sneaker:sneak` Artisan command:

```bash
$ php artisan sneaker:sneak
```

A `SquareBoat\Sneaker\Exceptions\DummyException` class will be thrown and captured by Sneaker. The captured exception will appear in your configured email immediately.

This command bypasses [throttling](#throttle), so you can run it as many times as you like and always get an email.

### Reset the counters
To start every error counting from scratch — after deploying a fix, say, so the next occurrence emails you straight away instead of waiting for the next milestone:

```bash
$ php artisan sneaker:forget
```

It exits non-zero if the cache store is unavailable, so it is safe to chain in a deploy script.

## Security

If you discover any security related issues, please email akaamitgupta@gmail.com instead of using the issue tracker.

## Credits

- [Amit Gupta](https://github.com/akaamitgupta)
- [All Contributors](../../contributors)

## About SquareBoat

[SquareBoat](https://squareboat.com) is a startup focused, product development company based in Gurgaon, India. You'll find an overview of all our open source projects [on GitHub](https://github.com/squareboat).

# License

The MIT License. Please see [License File](LICENSE.md) for more information. Copyright © 2020 [SquareBoat](https://squareboat.com)
