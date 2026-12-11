<?php

namespace App\Providers;

use App\Models\Announcement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function (\Illuminate\View\View $view): void {
            $popupAnnouncements = collect();
            $bannerAnnouncements = collect();

            if (Auth::check() && Schema::hasTable('announcements')) {
                $dismissedIds = session('dismissed_announcement_ids', []);
                if (!is_array($dismissedIds)) {
                    $dismissedIds = [];
                }

                $active = Announcement::activeForUserSession(Auth::user(), $dismissedIds);
                $popupAnnouncements = $active->where('is_popup', true)->values();
                $bannerAnnouncements = $active->where('is_popup', false)->values();
            }

            $view->with('activePopupAnnouncements', $popupAnnouncements)
                ->with('activeBannerAnnouncements', $bannerAnnouncements);
        });
    }
}
