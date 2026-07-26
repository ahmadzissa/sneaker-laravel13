<?php

namespace SquareBoat\Sneaker\Commands;

use Illuminate\Console\Command;
use SquareBoat\Sneaker\ErrorThrottle;

class Forget extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'sneaker:forget';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset the error counters so every error starts notifying again.';

    /**
     * Execute the console command.
     *
     * @param  \SquareBoat\Sneaker\ErrorThrottle $throttle
     * @return int
     */
    public function handle(ErrorThrottle $throttle): int
    {
        if ($throttle->forget()) {
            $this->info('Sneaker error counters reset, the next occurrence of any error will be emailed ✅');

            return self::SUCCESS;
        }

        $this->error('Sneaker could not reset its counters, its cache store is unavailable. Check the log for details.');

        return self::FAILURE;
    }
}
