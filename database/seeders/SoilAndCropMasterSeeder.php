<?php

namespace Database\Seeders;

use App\Models\CropType;
use App\Models\SoilType;
use Illuminate\Database\Seeder;

class SoilAndCropMasterSeeder extends Seeder
{
    /**
     * Run the database seeds for vocational Soil Types and Crop Types master data.
     * Standar Nasional Kurikulum Merdeka SMK Pertanian / ATPH 4.0.
     */
    public function run(): void
    {
        $soilTypes = [
            [
                'name' => 'Tanah Lempung Berpasir (Sandy Loam)',
                'code' => 'SOIL-SL-01',
                'description' => 'Media tanam presisi standar praktikum ATPH 4.0 pada meja laboratorium Bitanic. Memiliki drainase dan aerasi ideal untuk integrasi fertigasi otomatis.',
                'characteristics' => 'Tekstur remah, permeabilitas sedang-tinggi, kapasitas tukar kation seimbang, mudah ditembus perakaran tanaman semusim.',
                'ideal_ph_min' => 6.00,
                'ideal_ph_max' => 6.80,
                'ideal_ec_min' => 600.00,
                'ideal_ec_max' => 2000.00,
                'ideal_moisture_min' => 50.00,
                'ideal_moisture_max' => 70.00,
            ],
            [
                'name' => 'Tanah Andosol (Vulkanik Subur)',
                'code' => 'SOIL-AND-02',
                'description' => 'Tanah vulkanik subur yang kaya akan bahan organik dan mineral amorf (alofan). Sentra utama komoditas hortikultura dataran tinggi.',
                'characteristics' => 'Warna hitam/coklat tua, gembur, porositas tinggi, retensi air tinggi namun retensi fosfat kuat sehingga butuh monitoring P berkala.',
                'ideal_ph_min' => 5.50,
                'ideal_ph_max' => 6.50,
                'ideal_ec_min' => 500.00,
                'ideal_ec_max' => 1800.00,
                'ideal_moisture_min' => 55.00,
                'ideal_moisture_max' => 75.00,
            ],
            [
                'name' => 'Tanah Latosol / Inceptisol (Lempung Merah)',
                'code' => 'SOIL-LAT-03',
                'description' => 'Tanah lempung kemerahan hasil pelapukan intensif iklim tropis basah. Banyak digunakan untuk budidaya sayuran dataran menengah.',
                'characteristics' => 'Struktur gumpal remah, solum tebal, drainase baik, tahan erosi, pH cenderung agak masam sehingga perlu perlakuan dolomit.',
                'ideal_ph_min' => 5.50,
                'ideal_ph_max' => 6.50,
                'ideal_ec_min' => 450.00,
                'ideal_ec_max' => 1600.00,
                'ideal_moisture_min' => 45.00,
                'ideal_moisture_max' => 65.00,
            ],
            [
                'name' => 'Tanah Aluvial (Endapan Lumpur)',
                'code' => 'SOIL-ALU-04',
                'description' => 'Tanah endapan lumpur sungai di dataran rendah yang subur, gembur, dan kaya hara mineral.',
                'characteristics' => 'Tekstur lempung berdebu, kaya hara makro terlarut, kapasitas penyerapan air tinggi, cocok untuk palawija dan sayuran.',
                'ideal_ph_min' => 5.80,
                'ideal_ph_max' => 7.00,
                'ideal_ec_min' => 600.00,
                'ideal_ec_max' => 2000.00,
                'ideal_moisture_min' => 55.00,
                'ideal_moisture_max' => 75.00,
            ],
            [
                'name' => 'Tanah Regosol / Pasiran (Pesisir & Vulkan)',
                'code' => 'SOIL-REG-05',
                'description' => 'Tanah berbutir kasar dengan kandungan pasir dominan, umum di pesisir pantai atau lereng bawah gunung berapi.',
                'characteristics' => 'Sangat cepat meloloskan air, aerasi tinggi, retensi hara rendah, sangat responsif terhadap fertigasi tetes presisi berkala.',
                'ideal_ph_min' => 6.00,
                'ideal_ph_max' => 7.00,
                'ideal_ec_min' => 400.00,
                'ideal_ec_max' => 1500.00,
                'ideal_moisture_min' => 35.00,
                'ideal_moisture_max' => 55.00,
            ],
            [
                'name' => 'Tanah Gambut / Organosol Terkondisi',
                'code' => 'SOIL-GAM-06',
                'description' => 'Tanah organik hasil dekomposisi vegetasi rawa. Digunakan pada praktikum penanganan tanah masam dan pengapuran.',
                'characteristics' => 'Kandungan bahan organik >30%, warna coklat kehitaman, daya serap air sangat tinggi, pH alami masam sehingga membutuhkan ameliorasi kapur.',
                'ideal_ph_min' => 5.00,
                'ideal_ph_max' => 6.00,
                'ideal_ec_min' => 400.00,
                'ideal_ec_max' => 1500.00,
                'ideal_moisture_min' => 60.00,
                'ideal_moisture_max' => 80.00,
            ],
            [
                'name' => 'Tanah Humus (Topsoil Kompos Organik)',
                'code' => 'SOIL-HUM-07',
                'description' => 'Lapisan atas tanah yang kaya bahan organik matang hasil dekomposisi daun dan mikroba, ideal sebagai campuran pot praktikum.',
                'characteristics' => 'Sangat remah, warna gelap, daya ikat hara tinggi, kaya mikroorganisme aerobik yang menjaga kesehatan rizosfer.',
                'ideal_ph_min' => 6.20,
                'ideal_ph_max' => 7.00,
                'ideal_ec_min' => 800.00,
                'ideal_ec_max' => 2400.00,
                'ideal_moisture_min' => 50.00,
                'ideal_moisture_max' => 70.00,
            ],
            [
                'name' => 'Tanah Grumusol / Vertisol (Lempung Hitam)',
                'code' => 'SOIL-GRM-08',
                'description' => 'Tanah lempung berat montmorilonit yang memiliki sifat mengembang saat basah dan retak-retak dalam saat musim kering.',
                'characteristics' => 'Tekstur liat berat, drainase lambat, pH agak basa, kaya kalsium dan magnesium, memerlukan penambahan bahan organik.',
                'ideal_ph_min' => 6.50,
                'ideal_ph_max' => 7.80,
                'ideal_ec_min' => 500.00,
                'ideal_ec_max' => 1600.00,
                'ideal_moisture_min' => 40.00,
                'ideal_moisture_max' => 60.00,
            ],
            [
                'name' => 'Tanah Podsolik Merah Kuning (PMK / Ultisol)',
                'code' => 'SOIL-PMK-09',
                'description' => 'Tanah bertekstur lempung dengan kejenuhan basa rendah yang mendominasi daratan luar Jawa, sering dijumpai pada praktikum remediasi lahan masam.',
                'characteristics' => 'Kandungan aluminium tinggi pada lapisan bawah, peka erosi, memerlukan pupuk fosfat dan pupuk kandang intensif.',
                'ideal_ph_min' => 5.00,
                'ideal_ph_max' => 6.00,
                'ideal_ec_min' => 400.00,
                'ideal_ec_max' => 1400.00,
                'ideal_moisture_min' => 45.00,
                'ideal_moisture_max' => 65.00,
            ],
            [
                'name' => 'Tanah Mediteran / Alfisol (Kapur Terlapuk)',
                'code' => 'SOIL-MED-10',
                'description' => 'Tanah hasil pelapukan batuan kapur (limestone) dan sedimen, banyak dijumpai di perbukitan karst.',
                'characteristics' => 'Warna merah kecoklatan, agregat gumpal, kadar kalsium tinggi, pH netral hingga agak alkalin, cocok untuk hortikultura semusim toleran kapur.',
                'ideal_ph_min' => 6.50,
                'ideal_ph_max' => 7.50,
                'ideal_ec_min' => 500.00,
                'ideal_ec_max' => 1800.00,
                'ideal_moisture_min' => 45.00,
                'ideal_moisture_max' => 65.00,
            ],
            [
                'name' => 'Substrat Presisi (Cocopeat + Sekam Bakar)',
                'code' => 'SOIL-SUB-11',
                'description' => 'Formula substrat soilless paling populer di Smart Greenhouse SMK Pertanian. Sangat bersih, steril, dan bebas patogen tanah tular-akar.',
                'characteristics' => 'Porositas 70-80%, aerasi oksigen sempurna, kapasitas memegang air sangat baik, mengharuskan nutrisi disuplai 100% via fertigasi tetes.',
                'ideal_ph_min' => 5.80,
                'ideal_ph_max' => 6.50,
                'ideal_ec_min' => 1500.00,
                'ideal_ec_max' => 2800.00,
                'ideal_moisture_min' => 60.00,
                'ideal_moisture_max' => 85.00,
            ],
        ];

        foreach ($soilTypes as $soil) {
            SoilType::updateOrCreate(
                ['code' => $soil['code']],
                array_merge($soil, ['is_global' => true, 'school_id' => null])
            );
        }

        $cropTypes = [
            [
                'name' => 'Hortikultura — Sayuran Daun',
                'scientific_name' => 'Horticultura (Foliis oleribus)',
                'category' => 'Sayuran Daun',
                'description' => 'Kelompok tanaman hortikultura sayuran yang dipanen bagian daun atau batangnya (misal: selada, pakcoy, bayam, kangkung, sawi, kailan, seledri). Membutuhkan nitrogen tinggi dan kelembapan stabil.',
                'growing_days' => 35,
                'optimal_ph_min' => 6.00,
                'optimal_ph_max' => 6.80,
                'optimal_ec_min' => 1200.00,
                'optimal_ec_max' => 1800.00,
                'optimal_temp_min' => 20.00,
                'optimal_temp_max' => 28.00,
                'optimal_moisture_min' => 65.00,
                'optimal_moisture_max' => 80.00,
                'optimal_n_min' => 90.00,
                'optimal_n_max' => 160.00,
                'optimal_p_min' => 25.00,
                'optimal_p_max' => 50.00,
                'optimal_k_min' => 80.00,
                'optimal_k_max' => 150.00,
            ],
            [
                'name' => 'Hortikultura — Sayuran Buah',
                'scientific_name' => 'Horticultura (Fructus oleribus)',
                'category' => 'Sayuran Buah',
                'description' => 'Kelompok tanaman hortikultura sayuran yang dipanen buahnya (misal: cabai merah, cabai rawit, tomat, terung, mentimun, paprika). Membutuhkan nutrisi seimbang dengan rasio kalium dan kalsium tinggi saat fase generatif.',
                'growing_days' => 90,
                'optimal_ph_min' => 6.00,
                'optimal_ph_max' => 6.80,
                'optimal_ec_min' => 1600.00,
                'optimal_ec_max' => 2600.00,
                'optimal_temp_min' => 22.00,
                'optimal_temp_max' => 30.00,
                'optimal_moisture_min' => 55.00,
                'optimal_moisture_max' => 75.00,
                'optimal_n_min' => 80.00,
                'optimal_n_max' => 150.00,
                'optimal_p_min' => 30.00,
                'optimal_p_max' => 60.00,
                'optimal_k_min' => 120.00,
                'optimal_k_max' => 220.00,
            ],
            [
                'name' => 'Hortikultura — Buah Semusim',
                'scientific_name' => 'Horticultura (Fructus annui)',
                'category' => 'Buah Semusim',
                'description' => 'Kelompok buah semusim merambat berumur pendek (misal: melon golden/rock, semangka, blewah, stroberi). Memerlukan intensitas cahaya tinggi, EC terukur bertahap, dan penurunan kelembapan menjelang panen untuk akumulasi brix gula.',
                'growing_days' => 75,
                'optimal_ph_min' => 6.00,
                'optimal_ph_max' => 7.00,
                'optimal_ec_min' => 1500.00,
                'optimal_ec_max' => 2500.00,
                'optimal_temp_min' => 24.00,
                'optimal_temp_max' => 32.00,
                'optimal_moisture_min' => 50.00,
                'optimal_moisture_max' => 70.00,
                'optimal_n_min' => 70.00,
                'optimal_n_max' => 140.00,
                'optimal_p_min' => 35.00,
                'optimal_p_max' => 70.00,
                'optimal_k_min' => 140.00,
                'optimal_k_max' => 250.00,
            ],
            [
                'name' => 'Tanaman Pangan — Serealia & Biji',
                'scientific_name' => 'Gramineae & Fabaceae (Frumentum)',
                'category' => 'Tanaman Pangan',
                'description' => 'Kelompok tanaman pangan penghasil biji sumber karbohidrat dan protein nabati (misal: jagung, kedelai, padi gogo/sawah, sorgum, kacang hijau). Responsif terhadap penyinaran matahari penuh dan aerasi perakaran.',
                'growing_days' => 85,
                'optimal_ph_min' => 5.80,
                'optimal_ph_max' => 7.00,
                'optimal_ec_min' => 1000.00,
                'optimal_ec_max' => 2000.00,
                'optimal_temp_min' => 22.00,
                'optimal_temp_max' => 32.00,
                'optimal_moisture_min' => 55.00,
                'optimal_moisture_max' => 75.00,
                'optimal_n_min' => 90.00,
                'optimal_n_max' => 160.00,
                'optimal_p_min' => 30.00,
                'optimal_p_max' => 60.00,
                'optimal_k_min' => 70.00,
                'optimal_k_max' => 140.00,
            ],
            [
                'name' => 'Tanaman Pangan — Umbi-umbian',
                'scientific_name' => 'Tubera (Radices & Rhizomata)',
                'category' => 'Tanaman Pangan',
                'description' => 'Kelompok tanaman pangan dan hortikultura penghasil umbi batang, akar, atau lapis (misal: kentang, ubi jalar, singkong, talas, wortel, bawang merah, bawang putih). Menghendaki media gembur poros dengan drainase bebas genangan.',
                'growing_days' => 90,
                'optimal_ph_min' => 5.50,
                'optimal_ph_max' => 6.80,
                'optimal_ec_min' => 1000.00,
                'optimal_ec_max' => 1800.00,
                'optimal_temp_min' => 18.00,
                'optimal_temp_max' => 28.00,
                'optimal_moisture_min' => 45.00,
                'optimal_moisture_max' => 65.00,
                'optimal_n_min' => 60.00,
                'optimal_n_max' => 120.00,
                'optimal_p_min' => 35.00,
                'optimal_p_max' => 70.00,
                'optimal_k_min' => 120.00,
                'optimal_k_max' => 220.00,
            ],
            [
                'name' => 'Tanaman Biofarmaka (Obat & Rempah)',
                'scientific_name' => 'Plantae Medicinales & Aromaticae',
                'category' => 'Tanaman Biofarmaka',
                'description' => 'Kelompok tanaman obat, rimpang, dan rempah aromatik (misal: jahe merah, kunyit, temulawak, kencur, serai wangi, kapulaga). Menuntut tanah kaya bahan organik dengan kelembapan terkontrol untuk mencegah busuk rimpang.',
                'growing_days' => 240,
                'optimal_ph_min' => 5.50,
                'optimal_ph_max' => 6.80,
                'optimal_ec_min' => 1000.00,
                'optimal_ec_max' => 1800.00,
                'optimal_temp_min' => 22.00,
                'optimal_temp_max' => 30.00,
                'optimal_moisture_min' => 50.00,
                'optimal_moisture_max' => 70.00,
                'optimal_n_min' => 60.00,
                'optimal_n_max' => 120.00,
                'optimal_p_min' => 25.00,
                'optimal_p_max' => 50.00,
                'optimal_k_min' => 90.00,
                'optimal_k_max' => 180.00,
            ],
            [
                'name' => 'Tanaman Hias & Florikultura',
                'scientific_name' => 'Plantae Ornamentales',
                'category' => 'Tanaman Hias',
                'description' => 'Kelompok tanaman hias daun dan bunga komersial (misal: anggrek, lidah buaya, sansevieria, aglonema, krisan, mawar). Memerlukan mikroklimat teduh, kelembapan relatif tinggi, dan EC larutan nutrisi yang relatif lembut.',
                'growing_days' => 120,
                'optimal_ph_min' => 5.80,
                'optimal_ph_max' => 6.50,
                'optimal_ec_min' => 800.00,
                'optimal_ec_max' => 1600.00,
                'optimal_temp_min' => 20.00,
                'optimal_temp_max' => 28.00,
                'optimal_moisture_min' => 55.00,
                'optimal_moisture_max' => 75.00,
                'optimal_n_min' => 70.00,
                'optimal_n_max' => 130.00,
                'optimal_p_min' => 30.00,
                'optimal_p_max' => 60.00,
                'optimal_k_min' => 80.00,
                'optimal_k_max' => 160.00,
            ],
        ];

        $groupTargetNames = array_column($cropTypes, 'name');
        $groupsByName = [];

        foreach ($cropTypes as $crop) {
            $groupModel = CropType::updateOrCreate(
                ['name' => $crop['name']],
                array_merge($crop, ['parent_id' => null, 'is_global' => true, 'school_id' => null])
            );
            $groupsByName[$crop['name']] = $groupModel;
        }

        // Level-2: Tanaman / Komoditas Spesifik di bawah masing-masing Kelompok Induk
        $varietiesByGroup = [
            'Hortikultura — Sayuran Daun' => [
                ['name' => 'Selada Keriting', 'scientific_name' => 'Lactuca sativa', 'growing_days' => 35, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.6, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1600, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 65, 'optimal_moisture_max' => 80],
                ['name' => 'Pakcoy Hidroponik', 'scientific_name' => 'Brassica rapa subsp. chinensis', 'growing_days' => 30, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 65, 'optimal_moisture_max' => 85],
                ['name' => 'Bayam Hijau', 'scientific_name' => 'Amaranthus hybridus', 'growing_days' => 25, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 78],
                ['name' => 'Kangkung Darat', 'scientific_name' => 'Ipomoea reptans', 'growing_days' => 25, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1100, 'optimal_ec_max' => 1700, 'optimal_temp_min' => 22, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 65, 'optimal_moisture_max' => 85],
                ['name' => 'Sawi Caisim', 'scientific_name' => 'Brassica juncea', 'growing_days' => 35, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1300, 'optimal_ec_max' => 1900, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 80],
                ['name' => 'Sawi Putih', 'scientific_name' => 'Brassica rapa subsp. pekinensis', 'growing_days' => 55, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1300, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 65, 'optimal_moisture_max' => 80],
                ['name' => 'Kailan', 'scientific_name' => 'Brassica oleracea var. alboglabra', 'growing_days' => 45, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1400, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 80],
                ['name' => 'Kemangi', 'scientific_name' => 'Ocimum × africanum', 'growing_days' => 35, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1600, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Seledri', 'scientific_name' => 'Apium graveolens', 'growing_days' => 60, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1400, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 18, 'optimal_temp_max' => 25, 'optimal_moisture_min' => 65, 'optimal_moisture_max' => 80],
                ['name' => 'Bawang Daun / Prei', 'scientific_name' => 'Allium fistulosum', 'growing_days' => 60, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 75],
                ['name' => 'Bawang Merah', 'scientific_name' => 'Allium cepa var. aggregatum', 'growing_days' => 65, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 24, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
            ],
            'Hortikultura — Sayuran Buah' => [
                ['name' => 'Cabai Merah Keriting', 'scientific_name' => 'Capsicum annuum', 'growing_days' => 90, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1600, 'optimal_ec_max' => 2400, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Cabai Rawit', 'scientific_name' => 'Capsicum frutescens', 'growing_days' => 95, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1600, 'optimal_ec_max' => 2500, 'optimal_temp_min' => 23, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Tomat Cherry', 'scientific_name' => 'Solanum lycopersicum var. cerasiforme', 'growing_days' => 75, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.6, 'optimal_ec_min' => 1800, 'optimal_ec_max' => 2800, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 78],
                ['name' => 'Tomat Sayur', 'scientific_name' => 'Solanum lycopersicum', 'growing_days' => 80, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1800, 'optimal_ec_max' => 2600, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 58, 'optimal_moisture_max' => 75],
                ['name' => 'Mentimun Hibrida', 'scientific_name' => 'Cucumis sativus', 'growing_days' => 50, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1600, 'optimal_ec_max' => 2400, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 80],
                ['name' => 'Terung Ungu', 'scientific_name' => 'Solanum melongena', 'growing_days' => 75, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1600, 'optimal_ec_max' => 2500, 'optimal_temp_min' => 22, 'optimal_temp_max' => 31, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Paprika', 'scientific_name' => 'Capsicum annuum Grossum Group', 'growing_days' => 85, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.5, 'optimal_ec_min' => 1800, 'optimal_ec_max' => 2600, 'optimal_temp_min' => 19, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 75],
                ['name' => 'Buncis', 'scientific_name' => 'Phaseolus vulgaris', 'growing_days' => 55, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Kacang Panjang', 'scientific_name' => 'Vigna unguiculata subsp. sesquipedalis', 'growing_days' => 55, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 22, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Okra', 'scientific_name' => 'Abelmoschus esculentus', 'growing_days' => 60, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1400, 'optimal_ec_max' => 2200, 'optimal_temp_min' => 24, 'optimal_temp_max' => 33, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
            ],
            'Hortikultura — Buah Semusim' => [
                ['name' => 'Melon Golden', 'scientific_name' => 'Cucumis melo', 'growing_days' => 70, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1800, 'optimal_ec_max' => 2600, 'optimal_temp_min' => 24, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
                ['name' => 'Semangka Merah', 'scientific_name' => 'Citrullus lanatus', 'growing_days' => 75, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1500, 'optimal_ec_max' => 2300, 'optimal_temp_min' => 25, 'optimal_temp_max' => 33, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 68],
                ['name' => 'Blewah', 'scientific_name' => 'Cucumis melo var. cantalupensis', 'growing_days' => 65, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1600, 'optimal_ec_max' => 2400, 'optimal_temp_min' => 24, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
                ['name' => 'Stroberi', 'scientific_name' => 'Fragaria × ananassa', 'growing_days' => 90, 'optimal_ph_min' => 5.5, 'optimal_ph_max' => 6.4, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1600, 'optimal_temp_min' => 17, 'optimal_temp_max' => 25, 'optimal_moisture_min' => 60, 'optimal_moisture_max' => 75],
            ],
            'Tanaman Pangan — Serealia & Biji' => [
                ['name' => 'Jagung Manis', 'scientific_name' => 'Zea mays saccharata', 'growing_days' => 75, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 22, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Kedelai', 'scientific_name' => 'Glycine max', 'growing_days' => 85, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 23, 'optimal_temp_max' => 31, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 72],
                ['name' => 'Kacang Hijau', 'scientific_name' => 'Vigna radiata', 'growing_days' => 65, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1700, 'optimal_temp_min' => 24, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
                ['name' => 'Kacang Tanah', 'scientific_name' => 'Arachis hypogaea', 'growing_days' => 90, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1700, 'optimal_temp_min' => 24, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 68],
            ],
            'Tanaman Pangan — Umbi-umbian' => [
                ['name' => 'Kentang Granola', 'scientific_name' => 'Solanum tuberosum', 'growing_days' => 95, 'optimal_ph_min' => 5.2, 'optimal_ph_max' => 6.2, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 2000, 'optimal_temp_min' => 16, 'optimal_temp_max' => 22, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 72],
                ['name' => 'Wortel', 'scientific_name' => 'Daucus carota', 'growing_days' => 85, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1700, 'optimal_temp_min' => 16, 'optimal_temp_max' => 24, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 70],
                ['name' => 'Ubi Jalar', 'scientific_name' => 'Ipomoea batatas', 'growing_days' => 110, 'optimal_ph_min' => 5.5, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1700, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 45, 'optimal_moisture_max' => 65],
            ],
            'Tanaman Biofarmaka (Obat & Rempah)' => [
                ['name' => 'Jahe Merah', 'scientific_name' => 'Zingiber officinale var. rubrum', 'growing_days' => 240, 'optimal_ph_min' => 5.5, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
                ['name' => 'Kunyit', 'scientific_name' => 'Curcuma longa', 'growing_days' => 240, 'optimal_ph_min' => 5.5, 'optimal_ph_max' => 6.8, 'optimal_ec_min' => 1000, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 22, 'optimal_temp_max' => 30, 'optimal_moisture_min' => 50, 'optimal_moisture_max' => 70],
            ],
            'Tanaman Hias & Florikultura' => [
                ['name' => 'Anggrek Bulan', 'scientific_name' => 'Phalaenopsis amabilis', 'growing_days' => 180, 'optimal_ph_min' => 5.5, 'optimal_ph_max' => 6.5, 'optimal_ec_min' => 600, 'optimal_ec_max' => 1200, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Aglonema', 'scientific_name' => 'Aglaonema commutatum', 'growing_days' => 120, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.6, 'optimal_ec_min' => 800, 'optimal_ec_max' => 1500, 'optimal_temp_min' => 20, 'optimal_temp_max' => 28, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Krisan', 'scientific_name' => 'Chrysanthemum morifolium', 'growing_days' => 90, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.5, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 1800, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 75],
                ['name' => 'Mawar Potong', 'scientific_name' => 'Rosa hybrida', 'growing_days' => 120, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 6.5, 'optimal_ec_min' => 1200, 'optimal_ec_max' => 1900, 'optimal_temp_min' => 18, 'optimal_temp_max' => 26, 'optimal_moisture_min' => 55, 'optimal_moisture_max' => 72],
                ['name' => 'Lidah Buaya (Aloe Vera)', 'scientific_name' => 'Aloe vera', 'growing_days' => 150, 'optimal_ph_min' => 6.0, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 800, 'optimal_ec_max' => 1500, 'optimal_temp_min' => 22, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 35, 'optimal_moisture_max' => 55],
                ['name' => 'Sansevieria (Lidah Mertua)', 'scientific_name' => 'Dracaena trifasciata', 'growing_days' => 150, 'optimal_ph_min' => 5.8, 'optimal_ph_max' => 7.0, 'optimal_ec_min' => 600, 'optimal_ec_max' => 1300, 'optimal_temp_min' => 20, 'optimal_temp_max' => 32, 'optimal_moisture_min' => 30, 'optimal_moisture_max' => 50],
            ],
        ];

        $allSeededNames = $groupTargetNames;

        foreach ($varietiesByGroup as $groupName => $items) {
            $parent = $groupsByName[$groupName] ?? null;
            if (! $parent) {
                continue;
            }

            foreach ($items as $variety) {
                $allSeededNames[] = $variety['name'];
                CropType::updateOrCreate(
                    ['name' => $variety['name']],
                    [
                        'parent_id' => $parent->id,
                        'is_global' => true,
                        'school_id' => null,
                        'scientific_name' => $variety['scientific_name'],
                        'category' => $parent->category,
                        'description' => "Komoditas {$variety['name']} dalam kelompok {$parent->name}.",
                        'growing_days' => $variety['growing_days'],
                        'optimal_ph_min' => $variety['optimal_ph_min'],
                        'optimal_ph_max' => $variety['optimal_ph_max'],
                        'optimal_ec_min' => $variety['optimal_ec_min'],
                        'optimal_ec_max' => $variety['optimal_ec_max'],
                        'optimal_temp_min' => $variety['optimal_temp_min'],
                        'optimal_temp_max' => $variety['optimal_temp_max'],
                        'optimal_moisture_min' => $variety['optimal_moisture_min'],
                        'optimal_moisture_max' => $variety['optimal_moisture_max'],
                        'optimal_n_min' => $variety['optimal_n_min'] ?? $parent->optimal_n_min,
                        'optimal_n_max' => $variety['optimal_n_max'] ?? $parent->optimal_n_max,
                        'optimal_p_min' => $variety['optimal_p_min'] ?? $parent->optimal_p_min,
                        'optimal_p_max' => $variety['optimal_p_max'] ?? $parent->optimal_p_max,
                        'optimal_k_min' => $variety['optimal_k_min'] ?? $parent->optimal_k_min,
                        'optimal_k_max' => $variety['optimal_k_max'] ?? $parent->optimal_k_max,
                    ]
                );
            }
        }

        CropType::where('is_global', true)->whereNotIn('name', $allSeededNames)->delete();
    }
}
