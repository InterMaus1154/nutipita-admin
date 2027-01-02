<?php

namespace App\Domain\UserSetting\Entities;

use App\Enums\settings\UserColorMode;
use App\Enums\settings\UserFontSize;
use App\Enums\settings\UserThemeMode;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    protected $table = 'user_settings';
    protected $guarded = [];
    public $timestamps = false;
    protected $primaryKey = 'user_id';
    public $incrementing = false;

    /**
     * @return BelongsTo<User>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    protected function casts(): array
    {
        return [
            'user_color_mode' => UserColorMode::class,
            'user_theme_mode' => UserThemeMode::class,
            'user_font_size' => UserFontSize::class
        ];
    }

    public static function default(int $userId): UserSetting
    {
        $setting = new UserSetting();
        $setting->forceFill([
           'user_id' => $userId,
           'user_color_mode' => UserColorMode::ORANGE->value,
           'user_font_size' => UserFontSize::_16->value,
           'user_theme_mode' => UserThemeMode::DARK->value,
        ]);

        return $setting;
    }

    public function getColorMode(): UserColorMode
    {
        return $this->getAttribute('user_color_mode');
    }

    public function getThemeMode(): UserThemeMode
    {
        return $this->getAttribute('user_theme_mode');
    }

    public function getFontSize(): UserFontSize
    {
        return $this->getAttribute('user_font_size');
    }

    public function setColorMode(UserColorMode $colorMode): void
    {
        $this->setAttribute('user_color_mode', $colorMode);
    }

    public function setThemeMode(UserThemeMode $themeMode): void
    {
        $this->setAttribute('user_theme_mode', $themeMode);
    }

    public function setFontSize(UserFontSize $fontSize): void
    {
        $this->setAttribute('user_font_size', $fontSize);
    }

    public function getUserId(): int
    {
        return $this->getAttribute('user_id');
    }
}
