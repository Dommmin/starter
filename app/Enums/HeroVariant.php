<?php

namespace App\Enums;

enum HeroVariant: string
{
    case Split = 'split';
    case Overlay = 'overlay';
    case Portrait = 'portrait';
    case ImageLeft = 'image-left';
    case Text = 'text';
}
