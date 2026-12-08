<?php

namespace App\Enums;

enum AuthCodeStatus: string
{
    case Ok = 'ok';
    case Invalid = 'invalid';
    case Exhausted = 'exhausted';
    case Expired = 'expired';
    case Rejected = 'rejected';
}
