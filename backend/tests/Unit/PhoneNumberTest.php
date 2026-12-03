<?php

namespace Tests\Unit;

use App\Services\Auth\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_normalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public static function cases(): array
    {
        return [
            ['9876543210', '919876543210'],
            ['+91 98765 43210', '919876543210'],
            ['919876543210', '919876543210'],
            ['09876543210', '919876543210'],
            ['5876543210', null],   // Indian mobiles start with 6-9
            ['98765', null],
            ['', null],
            [null, null],
            ['+1 415 555 0100', null],
        ];
    }
}
