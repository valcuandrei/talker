<?php

namespace App;

enum SessionMode: string
{
    case Training = 'training';
    case Conversation = 'conversation';
}
