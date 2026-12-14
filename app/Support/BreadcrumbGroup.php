<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

class BreadcrumbGroup
{
    public static function for(string $domain): string
    {
        $user = Auth::user();
        $isSuperuser = $user?->isSuperuser() ?? false;
        $isSchoolAdmin = $user?->isSchoolAdmin() ?? false;

        return match ($domain) {
            'dashboard' => 'Platform Pusat',
            'partnership' => 'Kemitraan & Wilayah',
            'licenses' => $isSuperuser
                ? 'Lisensi & Aset Kit'
                : ($isSchoolAdmin ? 'Administrasi & Lisensi' : 'Sistem & Lisensi'),
            'kits' => $isSuperuser
                ? 'Lisensi & Aset Kit'
                : ($isSchoolAdmin ? 'Sarpras Lab & IoT' : 'Laboratorium & IoT'),
            'iot' => $isSuperuser
                ? 'Pemantauan & Diagnostik IoT'
                : ($isSchoolAdmin ? 'Sarpras Lab & IoT' : 'Laboratorium & IoT'),
            'modules' => $isSuperuser ? 'Kurikulum Vokasi' : 'Akademik',
            'academic' => 'Akademik',
            'classes' => $isSchoolAdmin ? 'Master Data' : 'Akademik',
            'agronomy' => 'Standar Agronomi',
            'users' => $isSuperuser
                ? 'Tata Kelola Sistem'
                : ($isSchoolAdmin ? 'Master Data' : 'Akademik'),
            'settings' => $isSuperuser
                ? 'Tata Kelola Sistem'
                : ($isSchoolAdmin ? 'Administrasi & Lisensi' : 'Sistem & Lisensi'),
            default => 'Platform Pusat',
        };
    }
}
