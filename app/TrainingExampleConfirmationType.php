<?php

namespace App;

enum TrainingExampleConfirmationType: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Corrected = 'corrected';
}
