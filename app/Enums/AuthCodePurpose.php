<?php

namespace App\Enums;

enum AuthCodePurpose: string
{
    case EmailVerification = 'email_verification';
    case PasswordReset = 'password_reset';
}
