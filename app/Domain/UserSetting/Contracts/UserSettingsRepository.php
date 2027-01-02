<?php

namespace App\Domain\UserSetting\Contracts;

use App\Domain\UserSetting\Entities\UserSetting;
use Illuminate\Database\Eloquent\Builder;

interface UserSettingsRepository
{
    public function forUser(int $userId): ?UserSetting;

    public function commit(UserSetting $setting): UserSetting;
}
