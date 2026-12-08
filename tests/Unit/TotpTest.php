<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    private function rfcSecret(): string
    {
        return Totp::base32Encode('12345678901234567890');
    }

    public function test_rfc_6238_vectors(): void
    {
        // RFC 6238 appendix B (SHA-1), last 6 digits of the 8-digit values
        $this->assertSame('287082', Totp::code($this->rfcSecret(), Totp::step(59)));
        $this->assertSame('081804', Totp::code($this->rfcSecret(), Totp::step(1111111109)));
        $this->assertSame('005924', Totp::code($this->rfcSecret(), Totp::step(1234567890)));
    }

    public function test_base32_round_trip(): void
    {
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $this->assertSame(32, strlen(Totp::generateSecret()));
    }

    public function test_verify_accepts_one_step_either_side(): void
    {
        $s = $this->rfcSecret();
        $t = 1_700_000_000;
        $now = Totp::step($t);
        $this->assertSame($now, Totp::verify($s, Totp::code($s, $now), 0, $t));
        $this->assertSame($now - 1, Totp::verify($s, Totp::code($s, $now - 1), 0, $t));
        $this->assertSame($now + 1, Totp::verify($s, Totp::code($s, $now + 1), 0, $t));
        $this->assertNull(Totp::verify($s, Totp::code($s, $now - 2), 0, $t));
        $this->assertSame($now, Totp::verify($s, substr(Totp::code($s, $now), 0, 3) . ' ' . substr(Totp::code($s, $now), 3), 0, $t));
    }

    public function test_verify_refuses_used_steps(): void
    {
        $s = $this->rfcSecret();
        $t = 1_700_000_000;
        $now = Totp::step($t);
        $this->assertNull(Totp::verify($s, Totp::code($s, $now), $now, $t));
        $this->assertNull(Totp::verify($s, '12345', 0, $t));
    }
}
