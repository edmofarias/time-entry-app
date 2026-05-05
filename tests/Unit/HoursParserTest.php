<?php

namespace Tests\Unit;

use App\Services\HoursParser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class HoursParserTest extends TestCase
{
    private HoursParser $parser;

    protected function setUp(): void
    {
        $this->parser = new HoursParser();
    }

    public function test_parses_standard_format(): void
    {
        $this->assertSame(60, $this->parser->parse('1:00'));
    }

    public function test_parses_hours_and_minutes(): void
    {
        $this->assertSame(510, $this->parser->parse('8:30'));
    }

    public function test_parses_max_value(): void
    {
        $this->assertSame(1440, $this->parser->parse('24:00'));
    }

    public function test_parses_minimum_value(): void
    {
        $this->assertSame(1, $this->parser->parse('0:01'));
    }

    public function test_parses_single_digit_hours_with_single_digit_minutes(): void
    {
        $this->assertSame(8 * 60 + 3, $this->parser->parse('8:3'));
    }

    public function test_rejects_zero_duration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse('0:00');
    }

    public function test_rejects_above_max_value(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse('24:01');
    }

    public function test_rejects_invalid_minutes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse('1:60');
    }

    public function test_rejects_empty_string(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse('');
    }

    public function test_rejects_garbage_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse('abc');
    }

    public function test_trims_whitespace(): void
    {
        $this->assertSame(90, $this->parser->parse('  1:30  '));
    }

    public function test_format_returns_padded_string(): void
    {
        $this->assertSame('01:00', $this->parser->format(60));
        $this->assertSame('08:30', $this->parser->format(510));
        $this->assertSame('24:00', $this->parser->format(1440));
    }
}
