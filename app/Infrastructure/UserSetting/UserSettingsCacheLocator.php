<?php

namespace App\Infrastructure\UserSetting;

use App\Domain\UserSetting\Contracts\UserSettingsLocator;
use App\Domain\UserSetting\Contracts\UserSettingsRepository;
use App\Domain\UserSetting\Entities\UserSetting;
use Psr\SimpleCache\CacheInterface;

class UserSettingsCacheLocator implements UserSettingsLocator
{

    public function __construct(
        private UserSettingsRepository $userSettings,
        private CacheInterface $cache,
    )
    {
    }

    public function forUser(int $userId): UserSetting
    {
        if($setting = $this->cache->get($this->key($userId))) {
            return $setting;
        }

        $setting = $this->userSettings->forUser($userId);

        if(is_null($setting)) {
            return $this->makeDefault($userId);
        }

        return $this->cacheIt($setting);
    }

    public function commit(UserSetting $setting): UserSetting
    {
        $this->cache->delete($this->key($setting->getUserId()));

        $new = $this->userSettings->commit($setting);

        return $this->cacheIt($new);
    }

    private function key(int $userId): string
    {
        return sprintf('user-settings-#%s', $userId);
    }

    private function makeDefault(int $userId): UserSetting
    {
        return $this->commit(UserSetting::default($userId));
    }

    private function cacheIt(UserSetting $setting): UserSetting
    {
        $this->cache->set($this->key($setting->getUserId()), $setting, \DateInterval::createFromDateString('1 month'));
        return $setting;
    }
}
