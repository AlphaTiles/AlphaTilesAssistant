<?php

namespace Tests\Unit;

use App\Services\AndroidGamesFormat;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class AndroidGamesFormatTest extends TestCase
{
    public function test_converts_exported_games_for_version_four(): void
    {
        $input = "header\n1\tBrazil\t1\t2\tX\t0\tT\t-\tFriendly name\t15\t0.85\t25\t\n";
        $result = (new AndroidGamesFormat())->convert($input);
        $this->assertStringContainsString("1\tBrazil\t1\t2\tX\t0\tT\t-\t15\t85\t25\t\n", $result);
    }

    public function test_rejects_invalid_games_data(): void
    {
        $this->expectException(RuntimeException::class);
        (new AndroidGamesFormat())->convert("header\n1\tBrazil\n");
    }
}
