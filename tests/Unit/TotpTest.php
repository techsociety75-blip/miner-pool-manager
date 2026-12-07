<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // RFC 6238 Appendix B test secret ("12345678901234567890" in ASCII), base32.
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_matches_rfc_6238_test_vectors(): void
    {
        // RFC values are 8 digits; a 6-digit code is the last 6 of them.
        $this->assertSame('287082', Totp::code(self::RFC_SECRET, 59));          // 94287082
        $this->assertSame('081804', Totp::code(self::RFC_SECRET, 1111111109));  // 07081804
        $this->assertSame('050471', Totp::code(self::RFC_SECRET, 1111111111));  // 14050471
        $this->assertSame('005924', Totp::code(self::RFC_SECRET, 1234567890));  // 89005924
        $this->assertSame('279037', Totp::code(self::RFC_SECRET, 2000000000));  // 69279037
    }

    public function test_verify_allows_one_step_of_clock_drift_only(): void
    {
        $t = 1_700_000_000;
        $previous = Totp::code(self::RFC_SECRET, $t - 30);
        $tooOld = Totp::code(self::RFC_SECRET, $t - 90);

        $this->assertNotNull(Totp::verify(self::RFC_SECRET, $previous, $t));
        $this->assertNull(Totp::verify(self::RFC_SECRET, $tooOld, $t));
        $this->assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', $t));
    }

    public function test_base32_round_trip(): void
    {
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $this->assertSame(32, strlen(Totp::generateSecret()));
    }
}
