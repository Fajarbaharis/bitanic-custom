<?php

use App\Http\Controllers\Academic\ActivityScheduleController;
use App\Http\Controllers\Academic\ClassroomController;
use App\Http\Controllers\Academic\ModulePracticumController;
use App\Http\Controllers\Academic\PracticumReportController;
use App\Http\Controllers\Academic\SchoolContextController;
use App\Http\Controllers\Academic\StudentMasterController;
use App\Http\Controllers\Academic\TeacherMasterController;
use App\Http\Controllers\Academic\UserDirectoryController;
use App\Http\Controllers\Admin\CropTypeMasterController;
use App\Http\Controllers\Admin\MasterLicenseController;
use App\Http\Controllers\Admin\MasterTrainerKitController;
use App\Http\Controllers\Admin\RegionMasterController;
use App\Http\Controllers\Admin\SchoolLicenseController;
use App\Http\Controllers\Admin\SchoolMasterController;
use App\Http\Controllers\Admin\SettingsAuditController;
use App\Http\Controllers\Admin\SoilTypeMasterController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\Agronomy\AnalyticsController;
use App\Http\Controllers\Agronomy\PlantingMediaController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\FirstPasswordChangeController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IoT\DeviceKioskDisplayController;
use App\Http\Controllers\IoT\IotMonitoringController;
use App\Http\Controllers\IoT\IrrigationController;
use App\Http\Controllers\IoT\SerialDebuggerController;
use App\Http\Controllers\IoT\TelemetryHistoryController;
use App\Http\Controllers\IoT\TrainerKitManagerController;
use App\Http\Controllers\IoT\TrainerKitSpecificationController;
// LEGACY-01: SubscriptionCheckoutController import disabled — routes retired (BR-504)
// use App\Http\Controllers\SubscriptionCheckoutController;
use Illuminate\Support\Facades\Route;

// Authentication portal
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// First Login Initial Password Change Lifecycle
Route::middleware('auth')->group(function () {
    Route::get('/password/change-initial', [FirstPasswordChangeController::class, 'edit'])->name('password.first_change');
    Route::post('/password/change-initial', [FirstPasswordChangeController::class, 'update'])->name('password.first_change.update');

    // Self-service Profile & Password Settings
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
});

// 1. Pusat Kendali Laboratorium Vokasi IoT (Dashboard Utama)
Route::get('/', [DashboardController::class, 'index'])
    ->middleware('auth')
    ->name('dashboard');

// 2. Monitoring Stasiun Meja Praktik 7-in-1 Modbus & Kontrol Relai
Route::get('/iot-monitoring', [IotMonitoringController::class, 'index'])
    ->middleware('auth')
    ->name('iot.index');
Route::get('/iot-monitoring/live', [IotMonitoringController::class, 'liveTelemetry'])
    ->middleware('auth')
    ->name('iot.live');
Route::get('/iot-monitoring/chart-range', [IotMonitoringController::class, 'chartRange'])
    ->middleware('auth')
    ->name('iot.chart-range');
Route::post('/iot-monitoring/active-slot', [IotMonitoringController::class, 'switchActiveSlot'])
    ->middleware('auth')
    ->name('iot.active-slot');
Route::get('/iot', [IotMonitoringController::class, 'index'])
    ->middleware('auth')
    ->name('iot-monitoring.index');

// 3. Analitik Agronomi & Dinamika Lahan (Korelasi pH-EC & Suhu-Lengas)
Route::get('/analytics', [AnalyticsController::class, 'index'])
    ->middleware('auth')
    ->name('analytics.index');
Route::redirect('/telemetry/charts', '/analytics')
    ->middleware('auth')
    ->name('telemetry.charts');

// 4. Riwayat Log Telemetri & Anomaly Alert Hub
Route::get('/telemetry/history', [TelemetryHistoryController::class, 'index'])
    ->middleware('auth')
    ->name('telemetry.history');
Route::get('/telemetry/history/export', [TelemetryHistoryController::class, 'exportCsv'])
    ->middleware('auth')
    ->name('telemetry.history.export');
Route::post('/telemetry/history/simulate', [TelemetryHistoryController::class, 'simulate'])
    ->middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])
    ->name('telemetry.history.simulate');

// 4b. Debugger Serial Modbus RS485 RTU (Simulator & Register Inspector)
Route::middleware(['auth', 'role:superuser'])->prefix('serial-debugger')->name('serial-debugger.')->group(function () {
    Route::get('/', [SerialDebuggerController::class, 'index'])->name('index');
    Route::post('/simulate', [SerialDebuggerController::class, 'simulate'])->name('simulate');
    Route::post('/decode', [SerialDebuggerController::class, 'decode'])->name('decode');
    Route::delete('/clear', [SerialDebuggerController::class, 'clear'])->name('clear');
});

// 5. Kurikulum 12 Modul Praktikum Kurikulum Merdeka & Penilaian LKS
Route::get('/modules', [ModulePracticumController::class, 'index'])
    ->middleware('auth')
    ->name('modules.index');
Route::get('/modules/create', [ModulePracticumController::class, 'create'])
    ->middleware('auth')
    ->name('modules.create');
Route::post('/modules', [ModulePracticumController::class, 'store'])
    ->middleware('auth')
    ->name('modules.store');
Route::get('/modules/{id}', [ModulePracticumController::class, 'show'])
    ->middleware('auth')
    ->name('modules.show');
Route::get('/modules/{id}/edit', [ModulePracticumController::class, 'edit'])
    ->middleware('auth')
    ->name('modules.edit');
Route::put('/modules/{id}', [ModulePracticumController::class, 'update'])
    ->middleware('auth')
    ->name('modules.update');
Route::delete('/modules/{id}', [ModulePracticumController::class, 'destroy'])
    ->middleware('auth')
    ->name('modules.destroy');
Route::post('/modules/{id}/clone', [ModulePracticumController::class, 'clone'])
    ->middleware('auth')
    ->name('modules.clone');
Route::post('/modules/{id}/submit-lks', [ModulePracticumController::class, 'submitLks'])
    ->middleware(['auth', 'role:siswa'])
    ->name('modules.submit-lks');
Route::post('/modules/{id}/submit-report', [ModulePracticumController::class, 'submitLks'])
    ->middleware(['auth', 'role:siswa'])
    ->name('modules.submit-report');
Route::post('/modules/reports/{id}/grade', [ModulePracticumController::class, 'grade'])
    ->middleware(['auth', 'role:guru,superuser'])
    ->name('modules.grade-report');
Route::post('/modules/reports/{id}/request-revision', [ModulePracticumController::class, 'requestRevision'])
    ->middleware(['auth', 'role:guru,superuser'])
    ->name('modules.request-revision');

// 6. Manajemen Jadwal Praktikum & Alokasi Meja Trainer Kit
Route::get('/schedules', [ActivityScheduleController::class, 'index'])
    ->middleware('auth')
    ->name('schedules.index');
Route::get('/schedules/availability', [ActivityScheduleController::class, 'availability'])
    ->middleware('auth')
    ->name('schedules.availability');
Route::post('/schedules', [ActivityScheduleController::class, 'store'])
    ->middleware(['auth', 'role:guru'])
    ->name('schedules.store');
Route::put('/schedules/{id}', [ActivityScheduleController::class, 'update'])
    ->middleware(['auth', 'role:guru'])
    ->name('schedules.update');
Route::delete('/schedules/{id}', [ActivityScheduleController::class, 'destroy'])
    ->middleware(['auth', 'role:guru'])
    ->name('schedules.destroy');

// 7. Hub Laporan Praktikum
Route::get('/reports', [PracticumReportController::class, 'index'])
    ->middleware('auth')
    ->name('reports.index');
Route::get('/reports/export', [PracticumReportController::class, 'exportCsv'])
    ->middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])
    ->name('reports.export');
Route::get('/reports/{report}', [PracticumReportController::class, 'show'])
    ->whereNumber('report')
    ->middleware('auth')
    ->name('reports.show');
Route::post('/reports/{report}/grade', [PracticumReportController::class, 'grade'])
    ->whereNumber('report')
    ->middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])
    ->name('reports.grade');
Route::post('/reports/{report}/request-revision', [PracticumReportController::class, 'requestRevision'])
    ->whereNumber('report')
    ->middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])
    ->name('reports.request-revision');

// 8. Master Data Pengguna (Guru & Siswa) - Khusus Admin Sekolah & Superuser
Route::middleware(['auth', 'role:admin,admin_sekolah,superuser'])->group(function () {
    // Master Guru
    Route::get('/master-data/guru', [TeacherMasterController::class, 'index'])->name('master.teachers.index');
    Route::post('/master-data/guru', [TeacherMasterController::class, 'store'])->name('master.teachers.store');
    Route::put('/master-data/guru/{user}', [TeacherMasterController::class, 'update'])->name('master.teachers.update');
    Route::match(['PATCH', 'POST'], '/master-data/guru/{user}/toggle-status', [TeacherMasterController::class, 'toggleStatus'])->name('master.teachers.toggle-status');
    Route::post('/master-data/guru/{user}/reset-password', [TeacherMasterController::class, 'resetPassword'])->name('master.teachers.reset-password');
    Route::post('/master-data/guru/export-pending-credentials', [TeacherMasterController::class, 'exportPendingCredentials'])->name('master.teachers.export-pending-credentials');
    Route::delete('/master-data/guru/{user}', [TeacherMasterController::class, 'destroy'])->name('master.teachers.destroy');

    // Master Siswa
    Route::get('/master-data/siswa', [StudentMasterController::class, 'index'])->name('master.students.index');
    Route::post('/master-data/siswa', [StudentMasterController::class, 'store'])->name('master.students.store');
    Route::put('/master-data/siswa/{user}', [StudentMasterController::class, 'update'])->name('master.students.update');
    Route::match(['PATCH', 'POST'], '/master-data/siswa/{user}/toggle-status', [StudentMasterController::class, 'toggleStatus'])->name('master.students.toggle-status');
    Route::post('/master-data/siswa/{user}/reset-password', [StudentMasterController::class, 'resetPassword'])->name('master.students.reset-password');
    Route::post('/master-data/siswa/export-pending-credentials', [StudentMasterController::class, 'exportPendingCredentials'])->name('master.students.export-pending-credentials');
    Route::delete('/master-data/siswa/{user}', [StudentMasterController::class, 'destroy'])->name('master.students.destroy');
});

// 10. Direktori Pengguna & Import (Kompatibilitas Layanan)
Route::get('/users-data', [UserDirectoryController::class, 'index'])
    ->middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])
    ->name('users.index');

Route::middleware(['auth', 'role:admin,admin_sekolah,superuser'])->group(function () {
    Route::post('/users', [UserDirectoryController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserDirectoryController::class, 'update'])->name('users.update');
    Route::match(['PATCH', 'POST'], '/users/{user}/toggle-status', [UserDirectoryController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::delete('/users/{user}', [UserDirectoryController::class, 'destroy'])->name('users.destroy');
    Route::get('/users/import/template', [UserImportController::class, 'template'])->name('users.import.template');
    Route::post('/users/import/preview', [UserImportController::class, 'preview'])->name('users.import.preview');
    Route::post('/users/import/execute', [UserImportController::class, 'execute'])->name('users.import.execute');
    Route::get('/users/import/credentials/{token}', [UserImportController::class, 'downloadCredentials'])->name('users.import.credentials');
});

Route::middleware(['auth', 'role:siswa,guru,admin_sekolah,admin,superuser'])->group(function () {
    Route::get('/classes', [ClassroomController::class, 'index'])->name('classes.index');
    Route::get('/classes/{classroom}', [ClassroomController::class, 'show'])->name('classes.show');
});

Route::middleware(['auth', 'role:guru,admin_sekolah,admin,superuser'])->group(function () {
    Route::post('/classes', [ClassroomController::class, 'store'])->name('classes.store');
    Route::put('/classes/{classroom}', [ClassroomController::class, 'update'])->name('classes.update');
    Route::delete('/classes/{classroom}', [ClassroomController::class, 'destroy'])->name('classes.destroy');
    Route::post('/classes/{classroom}/homeroom', [ClassroomController::class, 'updateHomeroom'])->name('classes.homeroom.update');
    Route::post('/classes/{classroom}/students', [ClassroomController::class, 'storeStudentDirect'])->name('classes.students.storeDirect');
    Route::delete('/classes/{classroom}/students/{student}', [ClassroomController::class, 'removeStudentFromClass'])->name('classes.students.remove');
    Route::post('/classes/{classroom}/groups', [ClassroomController::class, 'storeGroup'])->name('classes.groups.store');
    Route::post('/classes/{classroom}/groups/{group}/bulk-allocate', [ClassroomController::class, 'bulkAllocateStudentsToGroup'])->name('classes.groups.bulk-allocate');
    Route::put('/groups/{group}', [ClassroomController::class, 'updateGroup'])->name('groups.update');
    Route::patch('/groups/{group}/leader', [ClassroomController::class, 'updateGroupLeader'])->name('groups.leader.update');
    Route::delete('/groups/{group}', [ClassroomController::class, 'destroyGroup'])->name('groups.destroy');
    Route::post('/students/{student}/allocation', [ClassroomController::class, 'allocateStudent'])->name('students.allocate');
    Route::post('/students/{student}/unassign-group', [ClassroomController::class, 'unassignStudentGroup'])->name('students.unassign-group');
    Route::post('/classes/academic-year', [ClassroomController::class, 'updateAcademicSettings'])->name('classes.academic-year.update');
    Route::post('/classes/departments', [ClassroomController::class, 'storeDepartment'])->name('classes.departments.store');
    Route::put('/classes/departments/{department}', [ClassroomController::class, 'updateDepartment'])->name('classes.departments.update');
    Route::delete('/classes/departments/{department}', [ClassroomController::class, 'destroyDepartment'])->name('classes.departments.destroy');
});

// 10. Manajemen Armada Trainer Kit Hardware & Kalibrasi Sensor
Route::get('/trainer-kits', [TrainerKitManagerController::class, 'index'])
    ->middleware('auth')
    ->name('kits.index');
Route::post('/trainer-kits/workstations', [TrainerKitManagerController::class, 'storeWorkstation'])
    ->middleware(['auth', 'role:admin,superuser'])
    ->name('kits.workstations.store');
Route::put('/trainer-kits/{device}', [TrainerKitManagerController::class, 'updateWorkstation'])
    ->middleware(['auth', 'role:admin,superuser'])
    ->name('kits.workstations.update');
Route::post('/trainer-kits/{device}/reboot', [TrainerKitManagerController::class, 'reboot'])
    ->middleware(['auth', 'role:guru,admin,superuser'])
    ->name('kits.reboot');
Route::post('/trainer-kits/{device}/calibration', [TrainerKitManagerController::class, 'updateCalibration'])
    ->middleware(['auth', 'role:guru,admin,superuser'])
    ->name('kits.calibration');
Route::post('/trainer-kits/{device}/bind-inventory', [TrainerKitManagerController::class, 'bindInventory'])
    ->middleware(['auth', 'role:admin,superuser'])
    ->name('kits.bind-inventory');
Route::post('/trainer-kits/{device}/api-key/rotate', [TrainerKitManagerController::class, 'rotateApiKey'])
    ->middleware(['auth', 'role:superuser'])
    ->name('kits.api-key.rotate');
Route::post('/trainer-kits/{device}/kiosk-token', [TrainerKitManagerController::class, 'rotateKioskToken'])
    ->middleware(['auth', 'role:superuser,admin,admin_sekolah,guru'])
    ->name('kits.kiosk-token.rotate');

// 10b. Layar Kiosk Mini PC (Read-Only Telemetri Sensor, Tanpa Login & Bebas Lisensi LMS)
Route::middleware('throttle:kiosk')->group(function () {
    Route::get('/display/{device:code}', [DeviceKioskDisplayController::class, 'show'])->name('display.kiosk');
    Route::get('/display/{device:code}/telemetry', [DeviceKioskDisplayController::class, 'telemetry'])->name('display.kiosk.telemetry');
    Route::get('/display/{device:code}/drawers', [DeviceKioskDisplayController::class, 'drawers'])->name('display.kiosk.drawers');
    Route::post('/display/{device:code}/drawers/unlock', [DeviceKioskDisplayController::class, 'unlockDrawers'])
        ->middleware('throttle:5,1')
        ->name('display.kiosk.drawers.unlock');
    Route::post('/display/{device:code}/drawers/lock', [DeviceKioskDisplayController::class, 'lockDrawers'])->name('display.kiosk.drawers.lock');
    Route::post('/display/{device:code}/drawers/activate-slot', [DeviceKioskDisplayController::class, 'activateSlot'])->name('display.kiosk.drawers.activate-slot');
    Route::post('/display/{device:code}/drawers/assign', [DeviceKioskDisplayController::class, 'assignSlotMedia'])->name('display.kiosk.drawers.assign');
    Route::post('/display/{device:code}/drawers/harvest', [DeviceKioskDisplayController::class, 'harvestSlotMedia'])->name('display.kiosk.drawers.harvest');
});

// 10c. Kartu Spesifikasi Publik Unit Trainer Kit (Hasil Scan QR Fisik, Read-Only)
Route::middleware('throttle:kit-spec')->group(function () {
    Route::get('/unit/{serial}', [TrainerKitSpecificationController::class, 'show'])
        ->where('serial', '[^/]+')
        ->name('kit.spec');
});

// 11. Pengaturan Laboratorium & Log Aktivitas (Audit Trail)
Route::get('/settings', [SettingsAuditController::class, 'index'])
    ->middleware(['auth', 'role:superuser,admin'])
    ->name('settings.index');
Route::post('/settings/school', [SettingsAuditController::class, 'updateSchool'])
    ->middleware(['auth', 'role:superuser,admin'])
    ->name('settings.update');
Route::post('/settings/branding', [SettingsAuditController::class, 'updateBranding'])
    ->middleware(['auth', 'role:superuser'])
    ->name('settings.branding.update');
Route::post('/settings/trainer-kit-config', [SettingsAuditController::class, 'updateTrainerKitConfig'])
    ->middleware(['auth', 'role:superuser'])
    ->name('settings.trainer-kit-config.update');
Route::post('/settings/clear-cache', [SettingsAuditController::class, 'clearCache'])
    ->middleware(['auth', 'role:superuser'])
    ->name('settings.clear-cache');
Route::post('/settings/simulation-mode', [SettingsAuditController::class, 'toggleSimulationMode'])
    ->middleware(['auth', 'role:superuser'])
    ->name('settings.simulation.toggle');
Route::get('/settings/audit-export', [SettingsAuditController::class, 'exportAudit'])
    ->middleware(['auth', 'role:superuser'])
    ->name('settings.audit.export');

// Manajemen Media Tanam (Null-Safe & Tenant-Isolated)
Route::middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])->group(function () {
    Route::post('/media/recipes', [PlantingMediaController::class, 'storeRecipe'])->name('media.recipes.store');
    Route::put('/media/recipes/{recipe}', [PlantingMediaController::class, 'updateRecipe'])->name('media.recipes.update');
    Route::delete('/media/recipes/{recipe}', [PlantingMediaController::class, 'destroyRecipe'])->name('media.recipes.destroy');
    Route::post('/media/slots/assign', [PlantingMediaController::class, 'assignSlot'])->name('media.slots.assign');
    Route::post('/media/slots/unassign', [PlantingMediaController::class, 'unassignSlot'])->name('media.slots.unassign');
    Route::post('/media/slots/activate-sensor', [PlantingMediaController::class, 'activateSensorSlot'])->name('media.slots.activate-sensor');
    Route::post('/media/{medium}/harvest', [PlantingMediaController::class, 'harvest'])->name('media.harvest');
    Route::resource('media', PlantingMediaController::class)->except(['show']);
});

// Penyiraman Otomatis & Manual per Laci Trainer Kit (Tenant-Isolated)
Route::middleware(['auth', 'role:guru,admin,admin_sekolah,superuser'])->prefix('irrigation')->name('irrigation.')->group(function () {
    Route::get('/', [IrrigationController::class, 'index'])->name('index');
    Route::get('/simulator', [IrrigationController::class, 'simulator'])->name('simulator');
    Route::get('/status', [IrrigationController::class, 'status'])->name('status');
    Route::post('/manual', [IrrigationController::class, 'toggleManual'])->name('manual');
    Route::post('/schedules', [IrrigationController::class, 'storeSchedule'])->name('schedules.store');
    Route::put('/schedules/{schedule}', [IrrigationController::class, 'updateSchedule'])->name('schedules.update');
    Route::post('/schedules/{schedule}/toggle', [IrrigationController::class, 'toggleSchedule'])->name('schedules.toggle');
    Route::delete('/schedules/{schedule}', [IrrigationController::class, 'destroySchedule'])->name('schedules.destroy');
    Route::post('/switch-mode', [IrrigationController::class, 'updateSwitchMode'])->name('switch-mode');
});

// 13. Superuser Platform Data Master (MASTER-03-01 & MASTER-03-02)
Route::middleware(['auth', 'role:superuser'])->prefix('master')->name('master.')->group(function () {
    // Master Wilayah (MASTER-03-01)
    Route::get('/regions', [RegionMasterController::class, 'index'])->name('regions.index');
    Route::post('/regions/sync', [RegionMasterController::class, 'sync'])->name('regions.sync');

    // Master Sekolah (MASTER-03-02)
    Route::get('/schools', [SchoolMasterController::class, 'index'])->name('schools.index');
    Route::get('/schools/create', [SchoolMasterController::class, 'create'])->name('schools.create');
    Route::post('/schools', [SchoolMasterController::class, 'store'])->name('schools.store');
    Route::get('/schools/{school}', [SchoolMasterController::class, 'show'])->name('schools.show');
    Route::get('/schools/{school}/edit', [SchoolMasterController::class, 'edit'])->name('schools.edit');
    Route::put('/schools/{school}', [SchoolMasterController::class, 'update'])->name('schools.update');
    Route::match(['PATCH', 'POST'], '/schools/{school}/toggle-status', [SchoolMasterController::class, 'toggleStatus'])->name('schools.toggle-status');
    Route::post('/schools/{school}/verify-coordinates', [SchoolMasterController::class, 'verifyCoordinates'])->name('schools.verify-coordinates');
    Route::post('/schools/{school}/unverify-coordinates', [SchoolMasterController::class, 'unverifyCoordinates'])->name('schools.unverify-coordinates');
    Route::post('/schools/{school}/admins', [SchoolMasterController::class, 'storeAdmin'])->name('schools.admins.store');
    Route::delete('/schools/{school}', [SchoolMasterController::class, 'destroy'])->name('schools.destroy');

    // Master Trainer Kit Inventory & Activation (DEVICE-04-01 & DEVICE-04-02)
    Route::get('/trainer-kits', [MasterTrainerKitController::class, 'index'])->name('trainer-kits.index');
    Route::post('/trainer-kits', [MasterTrainerKitController::class, 'store'])->name('trainer-kits.store');
    Route::post('/trainer-kits/settings', [MasterTrainerKitController::class, 'updateConfig'])->name('trainer-kits.settings.update');
    Route::post('/trainer-kits/batch-register', [MasterTrainerKitController::class, 'storeBatch'])->name('trainer-kits.batch-register');
    Route::get('/trainer-kits/scanner', [MasterTrainerKitController::class, 'scanner'])->name('trainer-kits.scanner');
    Route::post('/trainer-kits/scanner/lookup', [MasterTrainerKitController::class, 'scannerLookup'])->name('trainer-kits.scanner.lookup');
    Route::post('/trainer-kits/scanner/register', [MasterTrainerKitController::class, 'scannerRegister'])->name('trainer-kits.scanner.register');
    Route::post('/trainer-kits/batch-manual-register', [MasterTrainerKitController::class, 'batchManualRegister'])->name('trainer-kits.batch-manual-register');
    Route::get('/trainer-kits/{inventory}', [MasterTrainerKitController::class, 'show'])->name('trainer-kits.show');
    Route::post('/trainer-kits/{inventory}/manual-register', [MasterTrainerKitController::class, 'manualRegister'])->name('trainer-kits.manual-register');
    Route::put('/trainer-kits/{inventory}', [MasterTrainerKitController::class, 'update'])->name('trainer-kits.update');
    Route::post('/trainer-kits/{inventory}/sale', [MasterTrainerKitController::class, 'recordSale'])->name('trainer-kits.sale');
    Route::post('/trainer-kits/batch-sale', [MasterTrainerKitController::class, 'recordBatchSale'])->name('trainer-kits.batch-sale');
    Route::post('/trainer-kits/{inventory}/assign', [MasterTrainerKitController::class, 'assignDevice'])->name('trainer-kits.assign');
    Route::post('/trainer-kits/{inventory}/activate', [MasterTrainerKitController::class, 'activate'])->name('trainer-kits.activate');
    Route::post('/trainer-kits/{inventory}/handover', [MasterTrainerKitController::class, 'recordHandover'])->name('trainer-kits.handover');
    Route::post('/trainer-kits/batch-handover', [MasterTrainerKitController::class, 'recordBatchHandover'])->name('trainer-kits.batch-handover');
    Route::post('/trainer-kits/{inventory}/warranty/correct', [MasterTrainerKitController::class, 'correctWarranty'])->name('trainer-kits.warranty.correct');
    Route::delete('/trainer-kits/{inventory}', [MasterTrainerKitController::class, 'destroy'])->name('trainer-kits.destroy');

    // Master Lisensi LMS Sekolah (LICENSE-05-01 & LICENSE-05-02)
    Route::get('/licenses', [MasterLicenseController::class, 'index'])->name('licenses.index');
    Route::post('/licenses', [MasterLicenseController::class, 'store'])->name('licenses.store');
    Route::get('/licenses/{license}', [MasterLicenseController::class, 'show'])->name('licenses.show');
    Route::post('/licenses/{license}/activate', [MasterLicenseController::class, 'activate'])->name('licenses.activate');
    Route::post('/licenses/{license}/renew', [MasterLicenseController::class, 'renew'])->name('licenses.renew');
    Route::post('/licenses/{license}/correct', [MasterLicenseController::class, 'correct'])->name('licenses.correct');
});

// Master Data Standar Agronomi (Read-Only untuk Siswa; Multi-Tenant CRUD untuk Superuser, Admin Sekolah, Guru)
Route::middleware(['auth', 'role:superuser,admin,admin_sekolah,guru,siswa'])->prefix('master')->name('master.')->group(function () {
    Route::get('/soil-types', [SoilTypeMasterController::class, 'index'])->name('soil-types.index');
    Route::get('/crop-types', [CropTypeMasterController::class, 'index'])->name('crop-types.index');
});

Route::middleware(['auth', 'role:superuser,admin,admin_sekolah'])->prefix('master')->name('master.')->group(function () {
    Route::post('/soil-types', [SoilTypeMasterController::class, 'store'])->name('soil-types.store');
    Route::put('/soil-types/{soilType}', [SoilTypeMasterController::class, 'update'])->name('soil-types.update');
    Route::delete('/soil-types/{soilType}', [SoilTypeMasterController::class, 'destroy'])->name('soil-types.destroy');

    Route::post('/crop-types', [CropTypeMasterController::class, 'store'])->name('crop-types.store');
    Route::post('/crop-types/{cropType}/category-photo', [CropTypeMasterController::class, 'updateCategoryPhoto'])->name('crop-types.category-photo');
    Route::put('/crop-types/{cropType}', [CropTypeMasterController::class, 'update'])->name('crop-types.update');
    Route::delete('/crop-types/{cropType}', [CropTypeMasterController::class, 'destroy'])->name('crop-types.destroy');
});

// 14. Lisensi LMS Sekolah (Read-Only Tenant Visibility & Expiration Notice)
Route::get('/school/license', [SchoolLicenseController::class, 'show'])
    ->middleware(['auth', 'role:superuser,admin'])
    ->name('school.license.show');
Route::get('/school/license-expired', [SchoolLicenseController::class, 'expired'])
    ->middleware('auth')
    ->name('school.license.expired');

// Active School Switcher (Khusus Super Admin Sekolah)
Route::post('/school-context/switch', [SchoolContextController::class, 'switch'])
    ->middleware(['auth', 'role:super_admin_sekolah'])
    ->name('school-context.switch');

// Cascading region options accessible to authenticated users (e.g. for dynamic form selects)
Route::middleware(['auth'])->prefix('api/regions')->name('api.regions.')->group(function () {
    Route::get('/provinces', [RegionMasterController::class, 'provinces'])->name('provinces');
    Route::get('/regencies', [RegionMasterController::class, 'regencies'])->name('regencies');
    Route::get('/districts', [RegionMasterController::class, 'districts'])->name('districts');
    Route::get('/search-locations', [RegionMasterController::class, 'searchLocations'])->name('search_locations');
    Route::get('/reverse-geocode', [RegionMasterController::class, 'reverseGeocode'])->name('reverse_geocode');
});

// LEGACY-01: Retired SaaS module — routes disabled, historic data preserved.
// Route::get('/subscription', [SubscriptionCheckoutController::class, 'index'])->name('subscription.index');
// Route::post('/subscription/checkout', [SubscriptionCheckoutController::class, 'checkout'])->name('subscription.checkout');
// Midtrans webhook callbacks in routes/api.php remain available to reconcile in-flight payments.
