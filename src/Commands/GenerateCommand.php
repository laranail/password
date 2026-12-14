<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Commands;

use Simtabi\Laranail\Password\PasswordManager;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Password\Domain\Exceptions\PasswordException;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Generate passwords or passphrases.
 *
 * Writes them to stdout, one per line, so the output can be piped. That is the point of
 * the command and also its one hazard, so the help text says plainly that a terminal
 * scrollback is not a vault.
 */
final class GenerateCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::password.generate
        {--length=20 : Characters, for a password}
        {--words=6 : Words, for a passphrase}
        {--count=1 : How many to generate}
        {--passphrase : Generate a passphrase instead of a password}
        {--separator=- : Word separator, for a passphrase}
        {--capitalize : Capitalize each word, for a passphrase}
        {--no-symbols : Letters and digits only, for a password}
        {--readable : Drop characters that are hard to tell apart, for a password}
        {--min-score= : Refuse anything scoring below this (0-4)}';

    protected $description = 'Generate random passwords or passphrases. Printed to stdout — not a vault.';

    public function handle(PasswordManager $password): int
    {
        $count = (int) $this->option('count');

        if ($count < 1 || $count > 1000) {
            $this->error('--count must be between 1 and 1000.');

            return self::FAILURE;
        }

        // Every "bad input" path through the builders is a typed exception carrying the
        // explanation, so the command reports it instead of letting an uncaught
        // InvalidArgumentException print a stack trace at somebody who typed --words=2.
        // The version this replaces caught none of them.
        try {
            $generated = $this->option('passphrase')
                ? $this->passphrases($password, $count)
                : $this->passwords($password, $count);
        } catch (PasswordException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($generated as $value) {
            $this->line($value);
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function passwords(PasswordManager $password, int $count): array
    {
        $builder = $password->make()->length((int) $this->option('length'));

        if ($this->option('no-symbols') === true) {
            $builder = $builder->withoutSymbols();
        }

        if ($this->option('readable') === true) {
            $builder = $builder->dropAmbiguous();
        }

        $minimum = $this->option('min-score');

        if (is_numeric($minimum)) {
            $builder = $builder->atLeast((int) $minimum);
        }

        return $builder->generateMany($count);
    }

    /** @return list<string> */
    private function passphrases(PasswordManager $password, int $count): array
    {
        $separator = $this->option('separator');

        $builder = $password->passphrase()
            ->words((int) $this->option('words'))
            ->separator(is_string($separator) ? $separator : '-')
            ->capitalize($this->option('capitalize') === true);

        return $builder->generateMany($count);
    }
}
