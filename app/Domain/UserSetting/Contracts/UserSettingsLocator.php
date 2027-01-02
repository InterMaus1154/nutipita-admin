<?php

namespace App\Domain\UserSetting\Contracts;

use App\Domain\UserSetting\Entities\UserSetting;

interface UserSettingsLocator
{
    public function forUser(int $userId): UserSetting;

    public function commit(UserSetting $setting): UserSetting;
}
