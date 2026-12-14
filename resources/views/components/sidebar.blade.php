@php
    $user = Auth::user();
    $role = $user?->role ?? '';

    $isSuperuser = $role === 'superuser';
    $isSuperSchoolAdmin = $role === 'super_admin_sekolah';
    $isGuru = $role === 'guru';
    $isSchoolAdmin = in_array($role, ['admin', 'admin_sekolah', 'super_admin_sekolah'], true);
    $isSiswa = $role === 'siswa';

    // Role-aware navigation visibility (mirrors route middleware & POV levels)
    $canViewDashboard = $user !== null;
    $canViewIoT = $user !== null && ! $isSuperuser; // Superuser accesses devices via Fleet Kit or School Hub
    $canViewAnalytics = $user !== null && ! $isSuperuser && ! $isSiswa && ! $isGuru;
    $canViewTelemetry = $user !== null && ! $isSuperuser && ! $isGuru && ! $isSiswa;
    $canViewSerialDebugger = $user && $isSuperuser;
    $canViewModules = $user !== null; // Vocational curriculum & student practicum activities
    $canViewTrainerKits = $user !== null && ! $isSuperuser && ! $isSiswa && ! $isGuru; // Lab kit manager for teachers & school admins
    $canViewSchoolLicense = $isSchoolAdmin; // Status Lisensi Sekolah (Admin Sekolah)

    $canViewSchedules = $user !== null && ! $isSuperuser && ! $isSiswa; // School lab schedules
    $canViewMedia = $user && in_array($role, ['guru', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true);
    $canViewReports = $user !== null && ! $isSuperuser; // Student practicum reports
    $canViewClasses = $user && in_array($role, ['siswa', 'guru', 'admin', 'admin_sekolah', 'super_admin_sekolah', 'superuser'], true);
    $canViewUsers = $user && $isSchoolAdmin;
    $canViewSettings = $user && $isSchoolAdmin;
    $canViewDataMaster = $user && $isSuperuser;
    $canViewAgronomicStandards = $user && ($isSchoolAdmin || $isSuperuser);

    // License-aware sidebar visibility for tenant users when enforcement is enabled
    if (config('license.enforcement_enabled', false) && $user !== null && ! $isSuperuser) {
        $sidebarLicenseStatus = $user->effectiveSchool()?->license?->computed_status;

        if ($sidebarLicenseStatus === null || $sidebarLicenseStatus === \App\Models\SchoolLicense::STATUS_PENDING) {
            $canViewDashboard = false;
            $canViewIoT = false;
            $canViewAnalytics = false;
            $canViewTelemetry = false;
            $canViewModules = false;
            $canViewTrainerKits = false;
            $canViewSchedules = false;
            $canViewMedia = false;
            $canViewReports = false;
            $canViewClasses = false;
            $canViewUsers = false;
            $canViewSettings = false;
            $canViewAgronomicStandards = false;
        } elseif ($sidebarLicenseStatus === \App\Models\SchoolLicense::STATUS_EXPIRED) {
            $canViewIoT = false;
        }
    }

    $currentRoute = Route::currentRouteName() ?? '';
    $userInitials = strtoupper(substr($user?->name ?? 'User', 0, 2));
    $userRoleLabel = match ($role) {
        'guru' => 'Guru Pembimbing',
        'superuser' => 'Superuser Platform',
        'super_admin_sekolah' => 'Super Admin Sekolah',
        'admin_sekolah', 'admin' => 'Admin Sekolah',
        'siswa' => 'Siswa Praktikan',
        default => 'Pengguna Bitanic',
    };
@endphp

<!-- Backdrop (mobile off-canvas only) -->
<div
    x-show="sidebarOpen"
    @click="sidebarOpen = false"
    x-transition:enter="transition-opacity ease-linear duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition-opacity ease-linear duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-30 lg:hidden"
    aria-hidden="true"
></div>

<!-- Floating Rounded Collapsible Sidebar -->
<aside
    id="app-sidebar"
    data-turbo-permanent
    :class="[
        sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
        sidebarCollapsed ? 'lg:w-20' : 'lg:w-64',
        'w-72'
    ]"
    class="fixed z-40 bg-white border-r border-slate-200/90 shadow-sm lg:shadow-none flex flex-col justify-between transition-[width] duration-200 ease-in-out
           inset-y-0 left-0 lg:top-0 lg:bottom-0 lg:left-0 lg:h-screen lg:rounded-none overflow-hidden"
    role="navigation"
    aria-label="Navigasi utama Bitanic"
    ref="sidebar"
>
    <!-- Brand Header Area (Clean Centered Logo Composition, No Background Panel) -->
    <div class="px-3 py-1.5 border-b border-slate-100 shrink-0 relative">
        <!-- Mobile Drawer Close Button -->
        <button
            type="button"
            @click="sidebarOpen = false"
            class="lg:hidden absolute top-2 right-2 p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
            aria-label="Tutup navigasi"
        >
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>

        <!-- Expanded Desktop / Mobile Brand View (Centered) -->
        <div x-show="!sidebarCollapsed" class="relative flex flex-col items-center justify-center text-center px-2">
            <!-- Desktop Collapse Button (Only inside expanded view) -->
            <button
                type="button"
                @click="toggleSidebarCollapse()"
                class="hidden lg:flex absolute top-0 -right-1 p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
                title="Ciutkan navigasi"
                aria-label="Ciutkan navigasi"
            >
                <i data-lucide="chevron-left" class="w-4 h-4"></i>
            </button>

            <a href="{{ url('/') }}" class="inline-flex items-center justify-center" aria-label="Bitanic - Kembali ke dashboard">
                <img
                    src="{{ $platformBranding['logo_dark_url'] ?? asset('logo-dark.png') }}"
                    alt="Bitanic"
                    class="h-14 w-[204px] object-contain object-center"
                />
            </a>
        </div>

        <!-- Collapsed Desktop Brand View -->
        <div x-show="sidebarCollapsed" class="hidden lg:flex flex-col items-center gap-2 py-1">
            <a href="{{ url('/') }}" class="w-10 h-10 rounded-full flex items-center justify-center hover:opacity-90 transition-opacity" title="Bitanic - Kembali ke dashboard" aria-label="Bitanic - Kembali ke dashboard">
                <img
                    src="{{ asset('images/bitanic-icon.jpg') }}"
                    alt="Bitanic"
                    class="w-9 h-9 rounded-full object-cover object-center"
                />
            </a>
            <button
                type="button"
                @click="toggleSidebarCollapse()"
                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
                title="Perluas navigasi"
                aria-label="Perluas navigasi"
            >
                <i data-lucide="chevron-right" class="w-4 h-4"></i>
            </button>
        </div>
    </div>

    <!-- Navigation Links Container with Scroll Memory & Persistence -->
    <nav
        id="app-sidebar-nav"
        x-init="$nextTick(() => {
            const saved = sessionStorage.getItem('bitanic_sidebar_scroll_top');
            if (saved !== null && saved !== '') {
                const target = parseInt(saved, 10);
                if (!isNaN(target)) $el.scrollTop = target;
            } else {
                const active = $el.querySelector('a[aria-current=\'page\']');
                if (active) active.scrollIntoView({ block: 'nearest', behavior: 'auto' });
            }
        })"
        @scroll.passive="sessionStorage.setItem('bitanic_sidebar_scroll_top', String($el.scrollTop))"
        class="flex-1 overflow-y-auto px-3 py-3 space-y-4"
        role="list"
        aria-label="Menu navigasi"
    >
        @if($isSuperuser)
            {{-- ============================================================== --}}
            {{-- SUPERUSER PLATFORM NAVIGATION (HQ Macro View)                  --}}
            {{-- ============================================================== --}}
            <!-- Section 1: Platform Pusat -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Platform Pusat
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Dashboard -->
                <a
                    href="{{ url('/') }}"
                    title="Dashboard"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('/') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('/') ? 'page' : 'false' }}"
                >
                    <i data-lucide="layout-dashboard" class="w-4.5 h-4.5 shrink-0 {{ Request::is('/') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Dashboard</span>
                </a>
            </div>

            <!-- Section 2: Kemitraan & Wilayah -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Kemitraan &amp; Wilayah
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Sekolah Mitra -->
                <a
                    href="{{ route('master.schools.index') }}"
                    title="Sekolah Mitra"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ (Request::is('master/schools*') || Request::is('master/regions*')) ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ (Request::is('master/schools*') || Request::is('master/regions*')) ? 'page' : 'false' }}"
                >
                    <i data-lucide="building-2" class="w-4.5 h-4.5 shrink-0 {{ (Request::is('master/schools*') || Request::is('master/regions*')) ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Sekolah Mitra</span>
                </a>
            </div>

            <!-- Section 3: Lisensi & Aset Kit -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Lisensi &amp; Aset Kit
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Lisensi LMS -->
                <a
                    href="{{ route('master.licenses.index') }}"
                    title="Lisensi LMS"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('master/licenses*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('master/licenses*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="shield-check" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/licenses*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Lisensi LMS</span>
                </a>

                <!-- Inventaris Trainer Kit -->
                <a
                    href="{{ route('master.trainer-kits.index') }}"
                    title="Inventaris Trainer Kit"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('master/trainer-kits*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('master/trainer-kits*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="cpu" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/trainer-kits*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Inventaris Trainer Kit</span>
                </a>
            </div>

            <!-- Section 4: Kurikulum Vokasi -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Kurikulum Vokasi
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Modul Praktikum (Kurikulum 12 Modul Nasional & Kustom) -->
                <a
                    href="{{ url('/modules') }}"
                    title="Modul Praktikum"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('modules*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('modules*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="book-open" class="w-4.5 h-4.5 shrink-0 {{ Request::is('modules*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Modul Praktikum</span>
                </a>
            </div>

            <!-- Section 5: Standar Agronomi -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Standar Agronomi
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Jenis Tanaman -->
                <a
                    href="{{ route('master.crop-types.index') }}"
                    title="Jenis Tanaman"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('master/crop-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('master/crop-types*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="sprout" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/crop-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanaman</span>
                </a>

                <!-- Jenis Tanah -->
                <a
                    href="{{ route('master.soil-types.index') }}"
                    title="Jenis Tanah"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('master/soil-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('master/soil-types*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="layers" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/soil-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanah</span>
                </a>
            </div>

            <!-- Section 6: Pemantauan & Diagnostik IoT -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Pemantauan &amp; Diagnostik IoT
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Monitoring IoT -->
                <a
                    href="{{ url('/iot-monitoring') }}"
                    title="Monitoring IoT"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('iot*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('iot*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="gauge" class="w-4.5 h-4.5 shrink-0 {{ Request::is('iot*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Monitoring IoT</span>
                </a>

                <!-- Analitik Agronomi -->
                <a
                    href="{{ url('/analytics') }}"
                    title="Analitik Agronomi"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('analytics*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('analytics*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="line-chart" class="w-4.5 h-4.5 shrink-0 {{ Request::is('analytics*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Analitik Agronomi</span>
                </a>

                <!-- Riwayat Telemetri -->
                <a
                    href="{{ url('/telemetry/history') }}"
                    title="Riwayat Telemetri"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('telemetry/history*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('telemetry/history*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="database" class="w-4.5 h-4.5 shrink-0 {{ Request::is('telemetry/history*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Riwayat Telemetri</span>
                </a>

                <!-- Debugger Serial -->
                <a
                    href="{{ route('serial-debugger.index') }}"
                    title="Debugger Serial"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('serial-debugger*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('serial-debugger*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="terminal" class="w-4.5 h-4.5 shrink-0 {{ Request::is('serial-debugger*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Debugger Serial</span>
                </a>
            </div>

            <!-- Section 7: Tata Kelola Sistem -->
            <div class="space-y-1" role="listitem">
                <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                    Tata Kelola Sistem
                </p>
                <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                <!-- Pengaturan & Audit Trail -->
                <a
                    href="{{ url('/settings') }}"
                    title="Pengaturan &amp; Audit Trail"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('settings*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('settings*') ? 'page' : 'false' }}"
                >
                    <i data-lucide="settings" class="w-4.5 h-4.5 shrink-0 {{ Request::is('settings*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Pengaturan &amp; Audit</span>
                </a>
            </div>
        @else
            {{-- ============================================================== --}}
            {{-- SCHOOL OPERATIONAL & GUEST NAVIGATION                          --}}
            {{-- ============================================================== --}}

            <!-- Section 1: Utama -->
            <div class="space-y-1" role="listitem">
                <!-- Dashboard -->
                <a
                    href="{{ url('/') }}"
                    title="Dashboard"
                    :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                    class="flex items-center rounded-xl transition-colors group
                        {{ Request::is('/') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                    aria-current="{{ Request::is('/') ? 'page' : 'false' }}"
                >
                    <i data-lucide="layout-dashboard" class="w-4.5 h-4.5 shrink-0 {{ Request::is('/') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                    <span x-show="!sidebarCollapsed" class="text-sm truncate">Dashboard</span>
                </a>
            </div>

            @if($isSchoolAdmin)
                <!-- Section 2: Master Data Sekolah -->
                <div class="space-y-1" role="listitem">
                    <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                        Master Data
                    </p>
                    <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                    <!-- Manajemen Kelas -->
                    <a
                        href="{{ url('/classes') }}"
                        title="Manajemen Kelas"
                        :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                        class="flex items-center rounded-xl transition-colors group
                            {{ Request::is('classes*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                        aria-current="{{ Request::is('classes*') ? 'page' : 'false' }}"
                    >
                        <i data-lucide="school" class="w-4.5 h-4.5 shrink-0 {{ Request::is('classes*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                        <span x-show="!sidebarCollapsed" class="text-sm truncate">Manajemen Kelas</span>
                    </a>

                    <!-- Data Guru & Siswa -->
                    <a
                        href="{{ route('master.teachers.index') }}"
                        title="Data Guru &amp; Siswa"
                        :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                        class="flex items-center rounded-xl transition-colors group
                            {{ (Request::is('master-data/guru*') || Request::is('master-data/siswa*')) ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                        aria-current="{{ (Request::is('master-data/guru*') || Request::is('master-data/siswa*')) ? 'page' : 'false' }}"
                    >
                        <i data-lucide="users" class="w-4.5 h-4.5 shrink-0 {{ (Request::is('master-data/guru*') || Request::is('master-data/siswa*')) ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                        <span x-show="!sidebarCollapsed" class="text-sm truncate">Data Guru &amp; Siswa</span>
                    </a>
                </div>

                <!-- Section 3: Akademik & Pembelajaran (Admin Sekolah: Supervisi Pembelajaran) -->
                <div class="space-y-1" role="listitem">
                    <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                        Akademik
                    </p>
                    <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                    @if($canViewSchedules)
                        <!-- Jadwal Praktikum -->
                        <a
                            href="{{ url('/schedules') }}"
                            title="Jadwal Praktikum"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('schedules*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('schedules*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="calendar-clock" class="w-4.5 h-4.5 shrink-0 {{ Request::is('schedules*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Jadwal Praktikum</span>
                        </a>
                    @endif

                    @if($canViewModules)
                        <!-- Modul Praktikum -->
                        <a
                            href="{{ url('/modules') }}"
                            title="Modul Praktikum"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('modules*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('modules*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="book-open" class="w-4.5 h-4.5 shrink-0 {{ Request::is('modules*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Modul Praktikum</span>
                        </a>
                    @endif

                    @if($canViewReports)
                        <!-- Laporan Praktikum -->
                        <a
                            href="{{ url('/reports') }}"
                            title="Laporan Praktikum"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('reports*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('reports*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="file-check" class="w-4.5 h-4.5 shrink-0 {{ Request::is('reports*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Laporan Praktikum</span>
                        </a>
                    @endif
                </div>

                <!-- Section 4: Standar Agronomi (Admin Sekolah) -->
                @if($canViewMedia || $canViewAgronomicStandards)
                    <div class="space-y-1" role="listitem">
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                            Standar Agronomi
                        </p>
                        <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                        @if($canViewMedia)
                            <!-- Media Tanam -->
                            <a
                                href="{{ url('/media') }}"
                                title="Media Tanam"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('media*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('media*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="sprout" class="w-4.5 h-4.5 shrink-0 {{ Request::is('media*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Media Tanam</span>
                            </a>
                        @endif

                        @if($canViewAgronomicStandards)
                            <!-- Standar Agronomi: Jenis Tanaman -->
                            <a
                                href="{{ route('master.crop-types.index') }}"
                                title="Standar Jenis Tanaman"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('master/crop-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('master/crop-types*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="leaf" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/crop-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanaman</span>
                            </a>

                            <!-- Standar Agronomi: Jenis Tanah -->
                            <a
                                href="{{ route('master.soil-types.index') }}"
                                title="Standar Jenis Tanah"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('master/soil-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('master/soil-types*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="layers" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/soil-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanah</span>
                            </a>
                        @endif

                        @if($canViewMedia && ! $isGuru)
                            <!-- Penyiraman -->
                            <a
                                href="{{ url('/irrigation') }}"
                                title="Penyiraman"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('irrigation*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('irrigation*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="droplets" class="w-4.5 h-4.5 shrink-0 {{ Request::is('irrigation*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Penyiraman</span>
                            </a>
                        @endif
                    </div>
                @endif

                <!-- Section 5: Sarpras Lab & IoT (Admin Sekolah: Aset Laboratorium & Perangkat) -->
                @if($canViewTrainerKits || $canViewIoT || $canViewAnalytics || $canViewTelemetry)
                    <div class="space-y-1" role="listitem">
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                            Sarpras Lab &amp; IoT
                        </p>
                        <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                        @if($canViewTrainerKits)
                            <!-- Armada Trainer Kit -->
                            <a
                                href="{{ url('/trainer-kits') }}"
                                title="Armada Trainer Kit"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('trainer-kits*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('trainer-kits*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="cpu" class="w-4.5 h-4.5 shrink-0 {{ Request::is('trainer-kits*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Armada Trainer Kit</span>
                            </a>
                        @endif

                        @if($canViewIoT)
                            <!-- Monitoring IoT -->
                            <a
                                href="{{ url('/iot-monitoring') }}"
                                title="Monitoring IoT"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('iot*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('iot*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="gauge" class="w-4.5 h-4.5 shrink-0 {{ Request::is('iot*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Monitoring IoT</span>
                            </a>
                        @endif

                        @if($canViewAnalytics)
                            <!-- Analitik Agronomi -->
                            <a
                                href="{{ url('/analytics') }}"
                                title="Analitik Agronomi"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('analytics*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('analytics*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="line-chart" class="w-4.5 h-4.5 shrink-0 {{ Request::is('analytics*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Analitik Agronomi</span>
                            </a>
                        @endif

                        @if($canViewTelemetry)
                            <!-- Riwayat Telemetri -->
                            <a
                                href="{{ url('/telemetry/history') }}"
                                title="Riwayat Telemetri"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('telemetry/history*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('telemetry/history*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="database" class="w-4.5 h-4.5 shrink-0 {{ Request::is('telemetry/history*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Riwayat Telemetri</span>
                            </a>
                        @endif

                        @if($canViewSerialDebugger)
                            <!-- Debugger Serial -->
                            <a
                                href="{{ route('serial-debugger.index') }}"
                                title="Debugger Serial"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('serial-debugger*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('serial-debugger*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="terminal" class="w-4.5 h-4.5 shrink-0 {{ Request::is('serial-debugger*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Debugger Serial</span>
                            </a>
                        @endif
                    </div>
                @endif
            @else
                <!-- Section 2: Akademik (Guru, Siswa, Guest) -->
                @if($canViewClasses || $canViewSchedules || $canViewModules || $canViewReports)
                    <div class="space-y-1" role="listitem">
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                            Akademik
                        </p>
                        <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                        @if($canViewClasses)
                            @php $classesLabel = ($isGuru || $isSiswa) ? 'Kelas Saya' : 'Manajemen Kelas'; @endphp
                            <a
                                href="{{ url('/classes') }}"
                                title="{{ $classesLabel }}"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('classes*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('classes*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="school" class="w-4.5 h-4.5 shrink-0 {{ Request::is('classes*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">{{ $classesLabel }}</span>
                            </a>
                        @endif

                        @if($canViewSchedules)
                            <!-- Jadwal Praktikum -->
                            <a
                                href="{{ url('/schedules') }}"
                                title="Jadwal Praktikum"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('schedules*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('schedules*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="calendar" class="w-4.5 h-4.5 shrink-0 {{ Request::is('schedules*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Jadwal Praktikum</span>
                            </a>
                        @endif

                        @if($canViewModules)
                            @php $modulesLabel = $isSiswa ? 'Kegiatan Praktikum' : 'Modul Praktikum'; @endphp
                            <!-- Modul / Kegiatan Praktikum -->
                            <a
                                href="{{ url('/modules') }}"
                                title="{{ $modulesLabel }}"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('modules*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('modules*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="book-open" class="w-4.5 h-4.5 shrink-0 {{ Request::is('modules*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">{{ $modulesLabel }}</span>
                            </a>
                        @endif

                        @if($canViewReports)
                            <!-- Laporan Praktikum -->
                            <a
                                href="{{ url('/reports') }}"
                                title="{{ $isSiswa ? 'Laporan Praktikum Saya' : 'Laporan Praktikum' }}"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('reports*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('reports*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="file-check" class="w-4.5 h-4.5 shrink-0 {{ Request::is('reports*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">{{ $isSiswa ? 'Laporan Praktikum Saya' : 'Laporan Praktikum' }}</span>
                            </a>
                        @endif
                    </div>
                @endif

                <!-- Section 3: Laboratorium & IoT (Guru, Siswa, Guest) -->
                @if($canViewTrainerKits || $canViewIoT || $canViewAnalytics || $canViewTelemetry)
                    <div class="space-y-1" role="listitem">
                        <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                            Laboratorium &amp; IoT
                        </p>
                        <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                        @if($canViewTrainerKits)
                            <!-- Armada Trainer Kit -->
                            <a
                                href="{{ url('/trainer-kits') }}"
                                title="Armada Trainer Kit"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('trainer-kits*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('trainer-kits*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="cpu" class="w-4.5 h-4.5 shrink-0 {{ Request::is('trainer-kits*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Armada Trainer Kit</span>
                            </a>
                        @endif

                        @if($canViewIoT)
                            <!-- Monitoring IoT -->
                            <a
                                href="{{ url('/iot-monitoring') }}"
                                title="Monitoring IoT"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('iot*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('iot*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="gauge" class="w-4.5 h-4.5 shrink-0 {{ Request::is('iot*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Monitoring IoT</span>
                            </a>
                        @endif

                        @if($canViewAnalytics)
                            <!-- Analitik Agronomi -->
                            <a
                                href="{{ url('/analytics') }}"
                                title="Analitik Agronomi"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('analytics*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('analytics*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="line-chart" class="w-4.5 h-4.5 shrink-0 {{ Request::is('analytics*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Analitik Agronomi</span>
                            </a>
                        @endif

                        @if($canViewTelemetry)
                            <!-- Riwayat Telemetri -->
                            <a
                                href="{{ url('/telemetry/history') }}"
                                title="Riwayat Telemetri"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('telemetry/history*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('telemetry/history*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="database" class="w-4.5 h-4.5 shrink-0 {{ Request::is('telemetry/history*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Riwayat Telemetri</span>
                            </a>
                        @endif

                        @if($canViewSerialDebugger)
                            <!-- Debugger Serial -->
                            <a
                                href="{{ route('serial-debugger.index') }}"
                                title="Debugger Serial"
                                :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                                class="flex items-center rounded-xl transition-colors group
                                    {{ Request::is('serial-debugger*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                                aria-current="{{ Request::is('serial-debugger*') ? 'page' : 'false' }}"
                            >
                                <i data-lucide="terminal" class="w-4.5 h-4.5 shrink-0 {{ Request::is('serial-debugger*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                                <span x-show="!sidebarCollapsed" class="text-sm truncate">Debugger Serial</span>
                            </a>
                        @endif
                    </div>
                @endif
            @endif

            <!-- Section 4: Standar Agronomi -->
            @if(! $isSchoolAdmin && ($canViewMedia || $canViewAgronomicStandards))
                <div class="space-y-1" role="listitem">
                    <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                        Standar Agronomi
                    </p>
                    <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                    @if($canViewMedia)
                        <!-- Media Tanam -->
                        <a
                            href="{{ url('/media') }}"
                            title="Media Tanam"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('media*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('media*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="sprout" class="w-4.5 h-4.5 shrink-0 {{ Request::is('media*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Media Tanam</span>
                        </a>
                    @endif

                    @if($canViewAgronomicStandards)
                        <!-- Standar Agronomi: Jenis Tanaman -->
                        <a
                            href="{{ route('master.crop-types.index') }}"
                            title="Standar Jenis Tanaman"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('master/crop-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('master/crop-types*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="leaf" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/crop-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanaman</span>
                        </a>

                        <!-- Standar Agronomi: Jenis Tanah -->
                        <a
                            href="{{ route('master.soil-types.index') }}"
                            title="Standar Jenis Tanah"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('master/soil-types*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('master/soil-types*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="layers" class="w-4.5 h-4.5 shrink-0 {{ Request::is('master/soil-types*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Jenis Tanah</span>
                        </a>
                    @endif

                    @if($canViewMedia && ! $isGuru)
                        <!-- Penyiraman -->
                        <a
                            href="{{ url('/irrigation') }}"
                            title="Penyiraman"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('irrigation*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('irrigation*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="droplets" class="w-4.5 h-4.5 shrink-0 {{ Request::is('irrigation*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Penyiraman</span>
                        </a>
                    @endif
                </div>
            @endif

            <!-- Section 5: Administrasi & Lisensi -->
            @if($canViewSchoolLicense || $canViewSettings)
                <div class="space-y-1" role="listitem">
                    <p x-show="!sidebarCollapsed" class="px-3 text-[11px] font-semibold text-slate-400 uppercase tracking-wider" aria-hidden="true">
                        {{ $isSchoolAdmin ? 'Administrasi & Lisensi' : 'Sistem & Lisensi' }}
                    </p>
                    <div x-show="sidebarCollapsed" class="hidden lg:block w-8 h-px bg-slate-200 mx-auto my-2" aria-hidden="true"></div>

                    @if($canViewSchoolLicense)
                        <!-- Status Lisensi Sekolah -->
                        <a
                            href="{{ route('school.license.show') }}"
                            title="Status Lisensi Sekolah"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('school/license*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('school/license*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="shield-check" class="w-4.5 h-4.5 shrink-0 {{ Request::is('school/license*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Status Lisensi</span>
                        </a>
                    @endif

                    @if($canViewSettings)
                        <!-- Pengaturan Sekolah -->
                        <a
                            href="{{ url('/settings') }}"
                            title="Pengaturan"
                            :class="sidebarCollapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2.5'"
                            class="flex items-center rounded-xl transition-colors group
                                {{ Request::is('settings*') ? 'bg-[#0c3c26] text-white font-semibold shadow-xs shadow-[#0c3c26]/20' : 'text-slate-600 font-medium hover:bg-slate-100 hover:text-slate-900' }}"
                            aria-current="{{ Request::is('settings*') ? 'page' : 'false' }}"
                        >
                            <i data-lucide="settings" class="w-4.5 h-4.5 shrink-0 {{ Request::is('settings*') ? 'text-white' : 'text-slate-400 group-hover:text-slate-700' }}" aria-hidden="true"></i>
                            <span x-show="!sidebarCollapsed" class="text-sm truncate">Pengaturan</span>
                        </a>
                    @endif
                </div>
            @endif
        @endif
    </nav>

    <!-- Sidebar Footer: Profile & Logout -->
    <div class="p-3 border-t border-slate-100 bg-slate-50/70 shrink-0">
        <!-- Expanded Profile View -->
        <div x-show="!sidebarCollapsed" class="flex items-center justify-between gap-2">
            <a
                href="{{ route('profile.edit') }}"
                title="Pengaturan Profil"
                aria-label="Pengaturan Profil"
                aria-current="{{ Request::routeIs('profile.*') ? 'page' : 'false' }}"
                class="flex items-center gap-2.5 min-w-0 flex-1 rounded-xl p-1 -m-1 transition-colors group {{ Request::routeIs('profile.*') ? 'bg-emerald-50/90 ring-1 ring-emerald-200/80' : 'hover:bg-slate-100/80' }}"
            >
                <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-xs shrink-0">
                    {{ $userInitials }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold text-slate-900 truncate group-hover:text-[#0c3c26]">
                        {{ $user?->name ?? 'Pengguna Bitanic' }}
                    </p>
                    <p class="text-[11px] text-slate-500 truncate">
                        {{ $userRoleLabel }}
                    </p>
                </div>
                <i data-lucide="settings" class="w-3.5 h-3.5 shrink-0 mr-1 {{ Request::routeIs('profile.*') ? 'text-[#0c3c26]' : 'text-slate-400 group-hover:text-slate-600' }}" aria-hidden="true"></i>
            </a>

            <button
                type="button"
                @click.stop="showLogoutModal = true"
                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors shrink-0 cursor-pointer"
                title="Keluar"
                aria-label="Keluar dari Bitanic"
            >
                <i data-lucide="log-out" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Collapsed Profile View -->
        <div x-show="sidebarCollapsed" class="hidden lg:flex flex-col items-center gap-2">
            <a
                href="{{ route('profile.edit') }}"
                class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-xs shrink-0 transition-all hover:ring-2 hover:ring-emerald-400/60 {{ Request::routeIs('profile.*') ? 'ring-2 ring-[#0c3c26]' : '' }}"
                title="Pengaturan Profil — {{ $user?->name ?? 'Pengguna Bitanic' }} ({{ $userRoleLabel }})"
                aria-label="Pengaturan Profil"
                aria-current="{{ Request::routeIs('profile.*') ? 'page' : 'false' }}"
            >
                {{ $userInitials }}
            </a>

            <button
                type="button"
                @click.stop="showLogoutModal = true"
                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                title="Keluar"
                aria-label="Keluar dari Bitanic"
            >
                <i data-lucide="log-out" class="w-4 h-4"></i>
            </button>
        </div>
    </div>
</aside>

@auth
    <!-- Modal: Konfirmasi Keluar -->
    <div
        x-show="showLogoutModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
        role="dialog"
        aria-modal="true"
        aria-labelledby="logout-modal-title"
        x-effect="if (showLogoutModal) { $nextTick(() => { $refs.cancelButton?.focus(); if (window.createIcons && window.lucideIcons) window.createIcons({ icons: window.lucideIcons }); }); }"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div
            class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
        >
            <!-- Tombol Tutup (X) -->
            <button
                type="button"
                @click="showLogoutModal = false"
                class="absolute top-4 right-4 sm:top-5 sm:right-5 p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-slate-300"
                title="Tutup"
                aria-label="Tutup dialog konfirmasi"
            >
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>

            <!-- Header Konten: Ikon + Judul + Deskripsi -->
            <div class="flex items-start gap-4 pr-6 sm:pr-8">
                <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 border border-rose-100/80 shadow-2xs">
                    <i data-lucide="log-out" class="w-5 h-5"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 id="logout-modal-title" class="font-bold text-slate-900 text-base leading-snug">
                        Konfirmasi Keluar
                    </h3>
                    <p class="text-xs sm:text-[13px] text-slate-500 mt-1.5 leading-relaxed">
                        Apakah Anda yakin ingin keluar dari sistem Bitanic? Sesi aktif Anda akan diakhiri dan Anda perlu masuk kembali untuk mengakses stasiun kerja praktikum.
                    </p>
                </div>
            </div>

            <!-- Baris Tombol Aksi -->
            <div class="mt-6 flex items-center justify-end gap-3 sm:gap-3.5">
                <button
                    type="button"
                    x-ref="cancelButton"
                    @click="showLogoutModal = false"
                    class="min-h-[42px] px-4.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 active:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold transition-colors shadow-2xs focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer inline-flex items-center justify-center"
                >
                    Batal
                </button>
                <form method="POST" action="{{ route('logout') }}" class="inline-flex m-0 p-0" data-turbo="false">
                    @csrf
                    <button
                        type="submit"
                        class="min-h-[42px] px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold text-white bg-rose-600 hover:bg-rose-700 active:bg-rose-800 transition-colors shadow-2xs focus:outline-none focus:ring-2 focus:ring-rose-500/40 cursor-pointer inline-flex items-center justify-center gap-2"
                    >
                        <i data-lucide="log-out" class="w-4 h-4"></i>
                        <span>Ya, Keluar</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
@endauth
