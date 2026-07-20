<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SlidingWindowRateLimiter;
use Illuminate\Redis\Connections\Connection;
use PHPUnit\Framework\TestCase;

final class SlidingWindowRateLimiterTest extends TestCase
{
    public function test_allows_requests_within_limit(): void
    {
        $redis = $this->createMock(Connection::class);
        $redis->expects(self::once())
            ->method('eval')
            ->willReturn([1, 3, 60_000]);

        $limiter = new SlidingWindowRateLimiter($redis);
        $result = $limiter->hit('user:42', 30, 60_000);

        self::assertTrue($result['allowed']);
        self::assertSame(3, $result['count']);
    }

    public function test_blocks_requests_past_the_limit(): void
    {
        $redis = $this->createMock(Connection::class);
        $redis->method('eval')->willReturn([0, 30, 12_345]);

        $limiter = new SlidingWindowRateLimiter($redis);
        $result = $limiter->hit('user:42', 30, 60_000);

        self::assertFalse($result['allowed']);
        self::assertSame(30, $result['count']);
        self::assertSame(12_345, $result['retry_after_ms']);
    }
}
