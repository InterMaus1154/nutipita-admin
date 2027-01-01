<?php

namespace App\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class Job implements ShouldQueue
{
    use Queueable;
}
