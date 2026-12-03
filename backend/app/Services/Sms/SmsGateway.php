<?php

namespace App\Services\Sms;

interface SmsGateway
{
    /** Send an OTP to a normalised Indian number (e.g. 919876543210). Throws on provider failure. */
    public function sendOtp(string $phone, string $code): void;
}
