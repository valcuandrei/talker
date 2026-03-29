<?php

namespace App;

enum SpeakerType: string
{
    case User = 'user';
    case Other = 'other';
    case Unknown = 'unknown';
}
