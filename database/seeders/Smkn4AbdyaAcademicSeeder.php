<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Smkn4AbdyaAcademicSeeder extends Seeder
{
    /**
     * Seed 3 agricultural departments, 3 teachers (2 classes each),
     * 6 classrooms, 12 student groups, and 60 students (5 per group / 10 per class)
     * for SMK Negeri 4 Aceh Barat Daya.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Smkn4AbdyaAcademicSeeder dilewati pada environment production demi keamanan kredensial.');

            return;
        }

        $school = School::where('name', 'ilike', '%Aceh Barat Daya%')->firstOrFail();
        $defaultPassword = Hash::make('Bitanic@2026');

        $curriculum = [
            [
                'code' => 'ATPH',
                'name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
                'description' => 'Program keahlian budidaya tanaman pangan, sayuran hortikultura, pemupukan presisi, dan pengelolaan lahan terpadu.',
                'teacher' => [
                    'name' => 'Cut Putri Maulida, S.P.',
                    'email' => 'cut.maulida@smkn4abdya.sch.id',
                    'nip' => '198904122015032004',
                    'gender' => 'P',
                    'phone' => '081269110101',
                    'specialization' => 'Hortikultura & Pemupukan Presisi',
                ],
                'classes' => [
                    [
                        'name' => 'XI ATPH 1',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Muhammad Farhan Alfarizi', 'gender' => 'L'],
                                ['name' => 'Siti Aisyah Humaira', 'gender' => 'P'],
                                ['name' => 'Rizki Maulana Putra', 'gender' => 'L'],
                                ['name' => 'Nurul Hikmah Safitri', 'gender' => 'P'],
                                ['name' => 'Fajar Ramadhan', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Putri Nabila Azzahra', 'gender' => 'P'],
                                ['name' => 'Teuku Alif Hidayat', 'gender' => 'L'],
                                ['name' => 'Dinda Rahma Aulia', 'gender' => 'P'],
                                ['name' => 'Ilham Syahputra', 'gender' => 'L'],
                                ['name' => 'Salsabila Fitria', 'gender' => 'P'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'XI ATPH 2',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Ahmad Zaki Mubarrak', 'gender' => 'L'],
                                ['name' => 'Cut Intan Permata', 'gender' => 'P'],
                                ['name' => 'Bagas Prakoso', 'gender' => 'L'],
                                ['name' => 'Rani Kusuma Dewi', 'gender' => 'P'],
                                ['name' => 'Hafizul Akbar', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Meutia Zahra', 'gender' => 'P'],
                                ['name' => 'Dedi Kurniawan', 'gender' => 'L'],
                                ['name' => 'Nadia Khairunnisa', 'gender' => 'P'],
                                ['name' => 'Bayu Pratama', 'gender' => 'L'],
                                ['name' => 'Tiara Wulandari', 'gender' => 'P'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'ATP',
                'name' => 'Agribisnis Tanaman Perkebunan',
                'description' => 'Program keahlian pembibitan, pemeliharaan, dan pengelolaan kesuburan tanah tanaman perkebunan unggulan.',
                'teacher' => [
                    'name' => 'Teuku Rizky Pratama, S.P.',
                    'email' => 'teuku.pratama@smkn4abdya.sch.id',
                    'nip' => '198708232014021002',
                    'gender' => 'L',
                    'phone' => '081269110102',
                    'specialization' => 'Agronomi Tanaman Perkebunan',
                ],
                'classes' => [
                    [
                        'name' => 'XI ATP 1',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Arif Rahman Hakim', 'gender' => 'L'],
                                ['name' => 'Fauziah Rahmi', 'gender' => 'P'],
                                ['name' => 'Dimas Setiawan', 'gender' => 'L'],
                                ['name' => 'Laila Maghfirah', 'gender' => 'P'],
                                ['name' => 'Yoga Aditya', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Syifa Azzahra', 'gender' => 'P'],
                                ['name' => 'Rendi Saputra', 'gender' => 'L'],
                                ['name' => 'Anisa Maharani', 'gender' => 'P'],
                                ['name' => 'Faris Al-Ghifari', 'gender' => 'L'],
                                ['name' => 'Rahma Hidayati', 'gender' => 'P'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'XI ATP 2',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Iqbal Maulana', 'gender' => 'L'],
                                ['name' => 'Mawar Lestari', 'gender' => 'P'],
                                ['name' => 'Reza Pahlevi', 'gender' => 'L'],
                                ['name' => 'Intan Sari Dewi', 'gender' => 'P'],
                                ['name' => 'Galih Permana', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Yulia Kartika', 'gender' => 'P'],
                                ['name' => 'Fikri Haikal', 'gender' => 'L'],
                                ['name' => 'Zulfa Azizah', 'gender' => 'P'],
                                ['name' => 'Agung Nugroho', 'gender' => 'L'],
                                ['name' => 'Fitriani Hasanah', 'gender' => 'P'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'code' => 'APT',
                'name' => 'Agribisnis Perbenihan Tanaman',
                'description' => 'Program keahlian pemuliaan benih, uji mutu kecambah, dan pengendalian lingkungan tumbuh berbasis sensor.',
                'teacher' => [
                    'name' => 'Nadia Rahmawati, S.P.',
                    'email' => 'nadia.rahmawati@smkn4abdya.sch.id',
                    'nip' => '199105192019032007',
                    'gender' => 'P',
                    'phone' => '081269110103',
                    'specialization' => 'Teknologi Benih & Kultur Jaringan',
                ],
                'classes' => [
                    [
                        'name' => 'XI APT 1',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Naufal Azmi', 'gender' => 'L'],
                                ['name' => 'Khadijah Nurul Husna', 'gender' => 'P'],
                                ['name' => 'Bima Sakti Wijaya', 'gender' => 'L'],
                                ['name' => 'Alya Puspita Sari', 'gender' => 'P'],
                                ['name' => 'Rasyid Ridha', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Zahratul Jannah', 'gender' => 'P'],
                                ['name' => 'Aditya Nugraha', 'gender' => 'L'],
                                ['name' => 'Hana Salsabila', 'gender' => 'P'],
                                ['name' => 'Wahyu Firmansyah', 'gender' => 'L'],
                                ['name' => 'Citra Melati', 'gender' => 'P'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'XI APT 2',
                        'groups' => [
                            'Kelompok 1' => [
                                ['name' => 'Danang Prasetyo', 'gender' => 'L'],
                                ['name' => 'Riska Amalia', 'gender' => 'P'],
                                ['name' => 'Zulfikar Ali', 'gender' => 'L'],
                                ['name' => 'Silvia Anggraini', 'gender' => 'P'],
                                ['name' => 'Kurnia Sandi', 'gender' => 'L'],
                            ],
                            'Kelompok 2' => [
                                ['name' => 'Maulida Husna', 'gender' => 'P'],
                                ['name' => 'Eko Susanto', 'gender' => 'L'],
                                ['name' => 'Dewi Sartika', 'gender' => 'P'],
                                ['name' => 'Rafly Kurniawan', 'gender' => 'L'],
                                ['name' => 'Nisa Ulfa', 'gender' => 'P'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        DB::transaction(function () use ($school, $curriculum, $defaultPassword): void {
            $studentSequence = 1;

            foreach ($curriculum as $deptData) {
                $department = Department::updateOrCreate(
                    [
                        'school_id' => $school->id,
                        'code' => $deptData['code'],
                    ],
                    [
                        'name' => $deptData['name'],
                        'description' => $deptData['description'],
                        'is_active' => true,
                    ]
                );

                $teacherData = $deptData['teacher'];
                $teacher = User::updateOrCreate(
                    ['email' => $teacherData['email']],
                    [
                        'school_id' => $school->id,
                        'name' => $teacherData['name'],
                        'password' => $defaultPassword,
                        'role' => User::ROLE_GURU,
                        'is_active' => true,
                        'must_change_password' => false,
                    ]
                );

                UserProfile::updateOrCreate(
                    ['user_id' => $teacher->id],
                    [
                        'type' => 'guru',
                        'identifier_number' => $teacherData['nip'],
                        'department' => $department->name,
                        'specialization' => $teacherData['specialization'],
                        'phone' => $teacherData['phone'],
                        'gender' => $teacherData['gender'],
                        'trainer_certified' => true,
                    ]
                );

                foreach ($deptData['classes'] as $classData) {
                    $classroom = Classroom::updateOrCreate(
                        [
                            'school_id' => $school->id,
                            'name' => $classData['name'],
                        ],
                        [
                            'department_id' => $department->id,
                            'department' => $department->name,
                            'academic_year' => '2025/2026',
                            'homeroom_teacher_id' => $teacher->id,
                            'description' => "Kelas praktikum {$department->name} diampu oleh {$teacher->name}.",
                        ]
                    );

                    foreach ($classData['groups'] as $groupName => $students) {
                        $group = StudentGroup::updateOrCreate(
                            [
                                'school_id' => $school->id,
                                'classroom_id' => $classroom->id,
                                'name' => $groupName,
                            ],
                            [
                                'notes' => "{$groupName} - {$classroom->name}",
                            ]
                        );

                        $leaderId = null;

                        foreach ($students as $index => $studentData) {
                            $slug = Str::slug($studentData['name'], '.');
                            $email = "{$slug}@smkn4abdya.sch.id";
                            $nis = sprintf('2025%04d', $studentSequence++);

                            $student = User::updateOrCreate(
                                ['email' => $email],
                                [
                                    'school_id' => $school->id,
                                    'name' => $studentData['name'],
                                    'password' => $defaultPassword,
                                    'role' => User::ROLE_SISWA,
                                    'is_active' => true,
                                    'must_change_password' => false,
                                ]
                            );

                            if ($index === 0) {
                                $leaderId = $student->id;
                            }

                            UserProfile::updateOrCreate(
                                ['user_id' => $student->id],
                                [
                                    'type' => 'siswa',
                                    'identifier_number' => $nis,
                                    'department' => $department->name,
                                    'class_grade' => 'XI',
                                    'classroom_id' => $classroom->id,
                                    'student_group_id' => $group->id,
                                    'group_name' => $group->name,
                                    'gender' => $studentData['gender'],
                                    'semester' => 3,
                                    'attendance_percent' => 95,
                                ]
                            );
                        }

                        if ($leaderId !== null && $group->leader_id !== $leaderId) {
                            $group->update(['leader_id' => $leaderId]);
                        }
                    }
                }
            }
        });
    }
}
