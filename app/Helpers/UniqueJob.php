<?php

namespace App\Helpers;

use Illuminate\Contracts\Queue\ShouldBeUnique;

abstract class UniqueJob extends Job implements ShouldBeUnique
{
    public abstract function uniqueId(): string;
    public int $uniqueFor = 60;
}
