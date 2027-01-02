<?php

namespace App\Livewire\Setting;

use App\Domain\UserSetting\Contracts\UserSettingsLocator;
use App\Domain\UserSetting\Entities\UserSetting;
use App\Enums\settings\UserColorMode;
use App\Enums\settings\UserFontSize;
use App\Enums\settings\UserThemeMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Livewire\Component;

class AppearanceUpdateForm extends Component
{

    public int $colorMode;
    public int $themeMode;
    public int $fontSize;

    public function mount(): void
    {
        $settings = app(UserSettingsLocator::class)->forUser(auth()->user()->getId());
        $fontSize = $settings->getFontSize()->value;
        $colorMode = $settings->getColorMode()->value;
        $themeMode = $settings->getThemeMode()->value;

        $this->colorMode = $colorMode;
        $this->themeMode = $themeMode;
        $this->fontSize = $fontSize;
    }

    public function updated(): void
    {
        DB::beginTransaction();
        try{
            $setting = app(UserSettingsLocator::class)->forUser(auth()->user()->getId());
            $setting->setColorMode(UserColorMode::from($this->colorMode));
            $setting->setFontSize(UserFontSize::from($this->fontSize));
            $setting->setThemeMode(UserThemeMode::from($this->themeMode));
            app(UserSettingsLocator::class)->commit($setting);
            DB::commit();
        }catch (\Throwable $e){
            DB::rollBack();
            Log::error('Error updating user settings');
            Log::error($e->getMessage());
            session()->flash('error', 'Settings couldnt be updated');
        }

        $this->js('window.location.reload()');
    }

    public function render(): View
    {
        return view('livewire.setting.appearance-update-form');
    }
}
