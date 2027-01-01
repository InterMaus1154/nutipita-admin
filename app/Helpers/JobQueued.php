<?php

namespace App\Helpers;
use Illuminate\Queue\Events\JobQueued as IlluminateJobQueued;

class JobQueued extends Event
{
    public function __construct(public IlluminateJobQueued $originalEvent)
    {
    }
}
