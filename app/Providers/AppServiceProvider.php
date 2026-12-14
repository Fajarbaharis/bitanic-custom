<?php

namespace App\Providers;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Device;
use App\Models\IrrigationSchedule;
use App\Models\Media;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SoilType;
use App\Models\StudentReport;
use App\Models\TrainerKitInventory;
use App\Policies\ActivitySchedulePolicy;
use App\Policies\ClassroomPolicy;
use App\Policies\CropTypePolicy;
use App\Policies\DevicePolicy;
use App\Policies\IrrigationPolicy;
use App\Policies\ModulePracticumPolicy;
use App\Policies\PlantingMediaPolicy;
use App\Policies\SchoolLicensePolicy;
use App\Policies\SchoolPolicy;
use App\Policies\SoilTypePolicy;
use App\Policies\StudentReportPolicy;
use App\Policies\TrainerKitInventoryPolicy;
use App\Services\System\PlatformBrandingService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::policy(Classroom::class, ClassroomPolicy::class);
        Gate::policy(StudentReport::class, StudentReportPolicy::class);
        Gate::policy(ActivitySchedule::class, ActivitySchedulePolicy::class);
        Gate::policy(Media::class, PlantingMediaPolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(School::class, SchoolPolicy::class);
        Gate::policy(TrainerKitInventory::class, TrainerKitInventoryPolicy::class);
        Gate::policy(SchoolLicense::class, SchoolLicensePolicy::class);
        Gate::policy(ModulePracticum::class, ModulePracticumPolicy::class);
        Gate::policy(CropType::class, CropTypePolicy::class);
        Gate::policy(SoilType::class, SoilTypePolicy::class);
        Gate::policy(IrrigationSchedule::class, IrrigationPolicy::class);

        RateLimiter::for('device-ingest', static fn (Request $request) => Limit::perMinute(60)->by(
            optional($request->attributes->get('device'))->id ?? $request->ip()
        ));
        RateLimiter::for('webhook', static fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('kiosk', static function (Request $request): Limit {
            $deviceRoute = $request->route('device');
            $deviceCode = $deviceRoute instanceof Device
                ? $deviceRoute->code
                : (is_string($deviceRoute) && $deviceRoute !== '' ? $deviceRoute : 'global');

            return Limit::perMinute(120)->by($request->ip().'|'.$deviceCode);
        });
        RateLimiter::for('kit-spec', static fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        View::composer(['auth.login', 'layouts.app', 'components.sidebar'], function ($view): void {
            $view->with('platformBranding', app(PlatformBrandingService::class)->get());
        });
    }
}
