<?php

namespace Tests\Unit;

use App\Support\EmailAddress;
use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

class ContactNormalizationTest extends TestCase
{
    public function test_email_addresses_are_trimmed_and_lowercased(): void
    {
        $this->assertSame('ana@example.test', EmailAddress::normalize('  Ana@Example.TEST '));
        $this->assertNull(EmailAddress::normalize('   '));
        $this->assertNull(EmailAddress::normalize(null));
    }

    public function test_phone_numbers_are_stored_in_e164_form(): void
    {
        $this->assertSame('+13055550134', PhoneNumber::normalize('(305) 555-0134'));
        $this->assertSame('+13055550134', PhoneNumber::normalize('1-305-555-0134'));
        $this->assertSame('+13055550134', PhoneNumber::normalize('+1 305 555 0134'));
        $this->assertSame('+34600000000', PhoneNumber::normalize('+34 600 000 000'));
        $this->assertNull(PhoneNumber::normalize('   '));
        $this->assertNull(PhoneNumber::normalize(null));
    }

    public function test_a_number_that_cannot_be_normalized_keeps_its_digits(): void
    {
        $this->assertSame('12345', PhoneNumber::normalize('12345'));
        $this->assertSame('23055550134', PhoneNumber::normalize('23055550134'));
    }
}
