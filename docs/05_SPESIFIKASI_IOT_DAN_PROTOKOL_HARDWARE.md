# Spesifikasi IoT & Protokol Hardware Bitanic

Dokumen ini menjelaskan arsitektur fisik meja Trainer Kit, protokol komunikasi Modbus RS485 RTU, spesifikasi sensor 7-in-1, aktuator relai, kalibrasi software, dan kontrak API Ingestion pada platform **Bitanic**.

---

## 1. Armada Meja Trainer Kit (Hardware Fleet)

Platform Bitanic mengelola armada stasiun laboratorium meja Trainer Kit yang dirancang untuk mensimulasikan berbagai ekosistem budidaya pertanian modern:

| Kode Meja | Nama Stasiun Meja | Tipe Media Tanam & Ekosistem | Target Komoditas |
|---|---|---|---|
| **`BITANIC-TK-01`** | Meja Praktik 01 | Tanah Terbuka (*Open Soil Bed*) | Bedengan Tomat Ceri |
| **`BITANIC-TK-02`** | Meja Praktik 02 | Polybag Media Campuran (Tanah + Kompos) | Cabai Rawit Hibrida |
| **`BITANIC-TK-03`** | Meja Praktik 03 | Hidroponik Substrat Fertigasi Presisi | Melon Eksklusif / Rockmelon |
| **`BITANIC-TK-04`** | Meja Praktik 04 | Media Gambut & Cocopeat Terkendali | Tanaman Sayuran Daun |
| **`BITANIC-TK-05`** | Meja Praktik 05 | Nursery & Pembibitan Tertutup | Selada Romaine (*Lactuca sativa*) |
| **`BITANIC-TK-06`** | Meja Praktik 06 | Aeroponik Pengkabutan Bertekanan Tinggi | Tanaman Hias & Herbal Bernilai Tinggi |

Setiap unit meja kit dilengkapi mikrokontroler industri (ESP32-based atau Industrial Gateway), modul transceiver MAX485 / SP3485, modul 4-channel relay berisolasi optocoupler, power supply industri 12V/24V DC, dan probe sensor 7-in-1.

---

## 2. Sensor Tanah 7-in-1 Modbus RS485

Sensor yang digunakan adalah sensor terintegrasi 7-in-1 dengan probe stainless steel 316 yang berkomunikasi melalui bus kabel differential **RS485 half-duplex** menggunakan protokol industri **Modbus RTU**.

### 2.1 Peta Parameter Agronomi & Ambang Batas Ideal

| Parameter | Simbol | Satuan | Rentang Ideal | Rentang Sensor | Keterangan Agronomi |
|---|:---:|:---:|:---:|:---:|---|
| **Derajat Keasaman** | **pH** | — | `6.0 – 7.0` | 0.0 – 14.0 | Ketersediaan unsur hara optimal pada pH netral. |
| **Konduktivitas Listrik** | **EC** | µS/cm | `1000 – 2500` | 0 – 20000 | Mengukur kepekatan garam pupuk/nutrisi larutan. |
| **Kelembapan (Lengas)** | **Moisture** | % RH | `60% – 80%` | 0 – 100% | Dinamika air kapiler; acuan otomasi irigasi. |
| **Suhu Tanah** | **Temp** | °C | `22°C – 28°C` | -40 – 80°C | Aktivitas perakaran dan respirasi mikrobiologi tanah. |
| **Nitrogen Tanah** | **N** | mg/kg | `50 – 150` | 0 – 1999 | Unsur hara makro primer untuk pertumbuhan vegetatif daun. |
| **Fosfor Tanah** | **P** | mg/kg | `30 – 100` | 0 – 1999 | Unsur hara makro primer untuk pembentukan akar & bunga. |
| **Kalium Tanah** | **K** | mg/kg | `100 – 250` | 0 – 1999 | Unsur hara makro primer untuk translokasi pati & ketahanan hama. |

### 2.2 Peta Register Modbus RTU (Holding Registers)
Sensor beroperasi pada baud rate default `9600 bps`, format `8 data bits, no parity, 1 stop bit (8-N-1)`, Slave ID `0x01`.

| Alamat Register (Hex) | Deskripsi Pembacaan | Faktor Pengali (*Scale Factor*) | Tipe Data |
|:---:|---|:---:|:---:|
| `0x0000` | Kelembapan Tanah (Humidity) | $0.1$ (Nilai / 10 = %) | 16-bit Unsigned Int |
| `0x0001` | Suhu Tanah (Temperature) | $0.1$ (Nilai / 10 = °C) | 16-bit Signed Int |
| `0x0002` | Konduktivitas Listrik (EC) | $1.0$ (µS/cm) | 16-bit Unsigned Int |
| `0x0003` | Derajat Keasaman (pH) | $0.1$ (Nilai / 10 = pH) | 16-bit Unsigned Int |
| `0x0004` | Kandungan Nitrogen (N) | $1.0$ (mg/kg) | 16-bit Unsigned Int |
| `0x0005` | Kandungan Fosfor (P) | $1.0$ (mg/kg) | 16-bit Unsigned Int |
| `0x0006` | Kandungan Kalium (K) | $1.0$ (mg/kg) | 16-bit Unsigned Int |

Contoh frame request pembacaan 7 parameter (14 bytes data):
`01 03 00 00 00 07 04 08` (Slave 1, Read Holding Registers 0 s/d 6 + CRC16).

---

## 3. Aktuator Relai & Kebijakan Keamanan Perangkat (*Safety Gate*)

Trainer Kit dilengkapi 4 buah relai industri untuk pengendalian peralatan mekanik dan hidrolik laboratorium:
1. **Relai 1**: Pompa Irigasi Utama / Sirkulasi Fertigasi.
2. **Relai 2**: Kipas Ventilasi / Pengkabutan Tekanan (*Mist Cooling*).
3. **Relai 3**: Katup Solenoid Injeksi Dosing Pupuk Pekat A.
4. **Relai 4**: Katup Solenoid Injeksi Dosing Pupuk Pekat B.

> [!IMPORTANT]
> **Doktrin Keamanan Hardware Bitanic**:
> Antarmuka web tidak boleh menampilkan konfirmasi aktuasi fisik sebagai "Berhasil Berjalan" tanpa adanya bukti penerimaan dan pengakuan balik (*Positive Acknowledgment / ACK*) dari firmware fisik mikrokontroler. Jika komunikasi downlink belum terverifikasi secara hardware-in-the-loop, tombol kontrol relai di antarmuka web tetap berstatus simulasi edukasi.

---

## 4. Protokol Telemetri Ingress HTTP REST

Mikrokontroler meja kit mengirimkan data sensor ke cloud Bitanic melalui endpoint API terenkripsi HTTPS:

### 4.1 Spesifikasi Endpoint Ingestion
- **URL**: `POST https://lms.bitanic.id/api/v1/telemetry/ingest`
- **Headers Wajib**:
  - `Content-Type: application/json`
  - `X-Device-Key: <plain_api_key_perangkat>`
- **Payload Request (JSON)**:
  ```json
  {
    "device_id": "BITANIC-TK-01",
    "soilrs485": {
      "Temperature": 26.4,
      "Humidity": 68.2,
      "Ph": 6.45,
      "Ec": 1820,
      "Nitrogen": 115,
      "Phosphorus": 48,
      "Potassium": 190
    },
    "recorded_at": "2026-11-18T10:30:00Z"
  }
  ```

### 4.2 Spesifikasi Respon API
- **HTTP 201 Created** (Sukses Ingest):
  ```json
  {
    "success": true,
    "message": "Telemetry reading successfully ingested and evaluated.",
    "data": {
      "id": 10452,
      "device_code": "BITANIC-TK-01",
      "recorded_at": "2026-11-18T10:30:00+00:00",
      "readings": {
        "nitrogen": 115.0,
        "phosphorus": 48.0,
        "potassium": 190.0,
        "ec": 1820.0,
        "ph": 6.45,
        "temperature": 26.4,
        "humidity": 68.2
      },
      "threshold_flags": {
        "ph": "normal",
        "ec": "normal",
        "humidity": "normal"
      }
    }
  }
  ```
- **HTTP 401 Unauthorized**: Header `X-Device-Key` tidak ada atau hash SHA-256 tidak cocok di database.
- **HTTP 403 Forbidden**: `device_id` di payload tidak cocok dengan identitas perangkat yang terikat pada API Key (*anti-spoofing protection*).
- **HTTP 422 Unprocessable Content**: Format payload tidak memiliki array `soilrs485` atau parameter numerik tidak valid.
- **HTTP 429 Too Many Requests**: Batas permintaan terlampaui (mis. melebihi 60 req/menit per `device_id` atau 30 kegagalan `401`/menit dari satu IP). Respons menyertakan header `Retry-After` (dalam detik).

### 4.3 Kebijakan Rate Limit & Rekomendasi Interval Pengiriman Lab (NAT)
Untuk mendukung 6 meja Trainer Kit (`BITANIC-TK-01`..`TK-06`) di balik **satu IP publik NAT jaringan sekolah**:
- **Kuota Ingest Per Perangkat (`device-ingest`)**: Maksimal **60 request/menit per `device_id`**. Permintaan valid dari beberapa perangkat berbeda di balik IP NAT yang sama **tidak** saling menghabiskan kuota.
- **Proteksi Kegagalan Autentikasi (`device-auth-fail`)**: Maksimal **30 respons gagal (`401`)/menit per IP**. Permintaan dengan `X-Device-Key` yang valid tidak dihitung ke kuota kegagalan ini.
- **Rekomendasi Interval Firmware**: Gunakan interval pengiriman minimal **5–10 detik per unit** (6–12 req/menit per device; jauh di bawah batas 60 req/menit) serta hormati header `Retry-After` dengan *exponential backoff* apabila menerima `429`.

---

## 5. Kalibrasi Sensor Multi-Parameter (Software Calibration)

Karena sifat kimia tanah dan keausan probe logam, sistem Bitanic menyediakan fitur kalibrasi kompensasi perangkat lunak (*software offset calibration*) tanpa perlu mem-flash ulang firmware mikro:

$$\text{Nilai Terkalibrasi} = \text{Nilai Mentah Sensor} + \text{Offset}$$

Offset disimpan dalam format JSONB pada tabel `devices.calibration_offsets`:
```json
{
  "phOffset": -0.15,
  "moistureOffset": 2.0,
  "ecOffset": 50.0,
  "temperature": -0.5
}
```
Ketika pembacaan baru di-ingest, [IngestTelemetryAction.php](file:///c:/Users/user/Nata/MAKERINDO/Bitanic/bitanic-app/app/Actions/Telemetry/IngestTelemetryAction.php) secara otomatis menerapkan offset tersebut, menyimpan nilai terkalibrasi ke kolom pembacaan, dan merekam data mentah asli ke dalam `raw_payload` serta mencatat `applied_offsets` untuk keperluan audit integritas data.
