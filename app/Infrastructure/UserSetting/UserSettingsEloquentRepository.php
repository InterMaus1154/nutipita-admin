<?php

namespace App\Infrastructure\UserSetting;

use App\Domain\UserSetting\Contracts\UserSettingsRepository;
use App\Domain\UserSetting\Entities\UserSetting;
use Illuminate\Database\Eloquent\Builder;

class UserSettingsEloquentRepository implements UserSettingsRepository
{
    /**
     * @return Builder<UserSetting>
     */
    private function query(): Builder
    {
        return UserSetting::query();
    }

    public function forUser(int $userId): ?UserSetting
    {
        return $this->query()->where('user_id', $userId)->first();
    }

    public function commit(UserSetting $setting): UserSetting
    {
        return tap($setting)->save();
    }
}
