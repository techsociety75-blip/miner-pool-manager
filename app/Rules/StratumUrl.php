<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only stratum+tcp://host:port or stratum+ssl://host:port.
 * Host = hostname or IPv4. No credentials, path, query or fragment,
 * so nothing unexpected can be smuggled to the miner firmware.
 */
class StratumUrl implements ValidationRule
{
    private const PATTERN = '~^stratum\+(tcp|ssl)://'
        .'((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}|(?:\d{1,3}\.){3}\d{1,3})'
        .':(\d{1,5})$~i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 255 || ! preg_match(self::PATTERN, $value, $m)) {
            $fail('The :attribute must look like stratum+tcp://pool.example.com:3333 or stratum+ssl://pool.example.com:443.');

            return;
        }

        $port = (int) $m[3];
        if ($port < 1 || $port > 65535) {
            $fail('The :attribute port must be between 1 and 65535.');

            return;
        }

        if (preg_match('~^(?:\d{1,3}\.){3}\d{1,3}$~', $m[2]) && filter_var($m[2], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $fail('The :attribute contains an invalid IP address.');
        }
    }
}
