<?php

namespace App\Enums;

/**
 * Regions of Amazon SES that accept SMTP connections on
 * email-smtp.<region>.amazonaws.com.
 */
enum SesRegion: string
{
    case EuCentral1 = 'eu-central-1';
    case EuWest1 = 'eu-west-1';
    case EuWest2 = 'eu-west-2';
    case EuWest3 = 'eu-west-3';
    case EuNorth1 = 'eu-north-1';
    case EuSouth1 = 'eu-south-1';
    case UsEast1 = 'us-east-1';
    case UsEast2 = 'us-east-2';
    case UsWest2 = 'us-west-2';
}
