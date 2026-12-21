<?php

namespace App\Enums;

enum WorkArrangement: string
{
    case OnSite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}