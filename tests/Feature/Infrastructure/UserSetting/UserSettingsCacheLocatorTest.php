<?php

namespace Tests\Feature\Infrastructure\UserSetting;

use App\Domain\UserSetting\Contracts\UserSettingsLocator;
use App\Enums\settings\UserColorMode;
use App\Enums\settings\UserFontSize;
use App\Enums\settings\UserThemeMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserSettingsCacheLocatorTest extends TestCase
{
    use RefreshDatabase;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        // serialise cached values, as Redis does
        config(['cache.stores.array.serialize' => true]);
        Cache::purge('array');

        $this->userId = User::factory()->create()->user_id;
    }

    private function locator(): UserSettingsLocator
    {
        return app(UserSettingsLocator::class);
    }

    public function test_a_user_without_settings_gets_saved_defaults(): void
    {
        $settings = $this->locator()->forUser($this->userId);

        $this->assertSame(UserColorMode::ORANGE, $settings->getColorMode());
        $this->assertSame(UserFontSize::_16, $settings->getFontSize());
        $this->assertSame(UserThemeMode::DARK, $settings->getThemeMode());
        $this->assertDatabaseHas('user_settings', ['user_id' => $this->userId]);
    }

    public function test_settings_read_from_the_cache_can_be_updated(): void
    {
        $this->locator()->forUser($this->userId);

        $cached = $this->locator()->forUser($this->userId);
        $cached->setColorMode(UserColorMode::LIME);
        $this->locator()->commit($cached);

        $this->assertDatabaseCount('user_settings', 1);
        $this->assertDatabaseHas('user_settings', [
            'user_id' => $this->userId,
            'user_color_mode' => UserColorMode::LIME->value,
        ]);
    }

    public function test_commit_replaces_the_cached_value(): void
    {
        $settings = $this->locator()->forUser($this->userId);
        $settings->setColorMode(UserColorMode::TEAL);
        $this->locator()->commit($settings);

        DB::enableQueryLog();
        $fresh = $this->locator()->forUser($this->userId);

        $this->assertSame(UserColorMode::TEAL, $fresh->getColorMode());
        $this->assertSame([], DB::getQueryLog());
    }
}
