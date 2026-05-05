<?php

namespace App\Services;

use InvalidArgumentException;

class HoursParser
{
    public function parse(string $input): int
    {
        $input = trim($input);

        if (! preg_match('/^(\d{1,2}):(\d{1,2})$/', $input, $matches)) {
            throw new InvalidArgumentException("Invalid hours format: \"{$input}\". Expected H:MM or HH:MM.");
        }

        $hours = (int) $matches[1];
        $mins = (int) $matches[2];

        if ($mins > 59) {
            throw new InvalidArgumentException("Minutes must be 0–59, got {$mins}.");
        }

        $total = $hours * 60 + $mins;

        if ($total < 1 || $total > 1440) {
            throw new InvalidArgumentException("Hours must be between 00:01 and 24:00, got \"{$input}\".");
        }

        return $total;
    }

    public function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
