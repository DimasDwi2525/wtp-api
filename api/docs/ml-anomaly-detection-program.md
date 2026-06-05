# Machine Learning Program: Anomaly Detection

## Tujuan Program

Program **Anomaly Detection** dibuat untuk mendeteksi nilai kualitas air yang tidak wajar berdasarkan pola historis.

Program ini berbeda dari SOP Rule Engine.

```text
SOP Rule Engine:
Mengecek apakah nilai melewati batas standar/min-max.

Anomaly Detection:
Mengecek apakah nilai tidak wajar dibanding pola historis area dan parameter tersebut.
```

Contoh:

```text
Conductivity masih di bawah batas maksimum, tetapi naik jauh dibanding 30 hari terakhir.
```

Pada kasus seperti itu SOP Rule Engine bisa saja masih menganggap compliant, tetapi Anomaly Detection dapat memberi early warning.

## Posisi Dalam Flow Besar

Flow target:

```text
Input Manual / Import PDF
  -> SOP Rule Engine
  -> Recommendation Rules Engine
  -> Machine Learning Anomaly Detection
  -> AI Agent Operational Explanation
  -> Dashboard Operator
```

Peran masing-masing:

```text
SOP Rule Engine:
Compliance terhadap batas standar.

Recommendation Rules Engine:
Best practice action awal berdasarkan rule.

Machine Learning:
Deteksi pola tidak wajar dari data historis.

AI Agent:
Menerjemahkan hasil rule + ML menjadi analisa dan action yang mudah dipahami operator.
```

## Lokasi Program

Service Python:

```text
api/wtp-ml-service
```

Entrypoint:

```text
api/wtp-ml-service/app/predict/run_anomaly_detection.py
```

Model logic:

```text
api/wtp-ml-service/app/models/anomaly_detection.py
```

## Command Untuk Menjalankan

Dari folder ML service:

```powershell
cd C:\Users\dwid4\Documents\project\wtpkp-api\api\wtp-ml-service
python -m app.predict.run_anomaly_detection --date 2025-01-01
```

Jika `--date` tidak dikirim, program memakai tanggal hari ini.

## Environment

File environment lokal:

```text
api/wtp-ml-service/.env
```

Template:

```text
api/wtp-ml-service/.env.example
```

Variable:

```text
WTP_DB_HOST=127.0.0.1
WTP_DB_PORT=5432
WTP_DB_DATABASE=wtp
WTP_DB_USERNAME=postgres
WTP_DB_PASSWORD=
WTP_ANOMALY_MODEL_VERSION=v1
WTP_ANOMALY_HISTORY_DAYS=30
WTP_ANOMALY_MIN_HISTORY_POINTS=5
WTP_ANOMALY_WRITE_NORMAL=false
```

Penjelasan:

```text
WTP_ANOMALY_HISTORY_DAYS
Jumlah hari historis yang dipakai sebagai baseline sementara.
Default: 30 hari.

WTP_ANOMALY_MIN_HISTORY_POINTS
Minimal jumlah data historis agar deteksi dianggap layak.
Default: 5 data.

WTP_ANOMALY_WRITE_NORMAL
Jika false, hanya hasil tidak normal yang ditulis ke database.
Default: false.
```

## Sumber Data

Program membaca tiga tabel utama:

```text
log_sheet_wtp
log_sheet_ro_plant
log_sheet_ro_process
```

Data dibaca berdasarkan `log_date`.

Untuk setiap tanggal target, program membaca:

```text
target data:
data pada tanggal --date

historical data:
data 30 hari sebelum tanggal target
```

Contoh:

```text
--date 2025-01-01
target: 2025-01-01
history: 2024-12-02 sampai 2024-12-31
```

## Parameter Yang Dianalisis

### log_sheet_wtp

Parameter utama:

```text
ph
cond
tds
th
sio2
po4
```

Parameter lain yang mungkin dikonfigurasi tetapi bergantung pada kolom tabel:

```text
frc
turbidity
temp
coc
```

Catatan:

Pada pengecekan database saat ini, `log_sheet_wtp` tidak memiliki kolom `frc` dan `turbidity`. Program aman karena parameter yang tidak ada akan dilewati ketika row tidak memiliki field tersebut.

### log_sheet_ro_plant

Parameter utama:

```text
ph
cond
th
frc
turbidity
```

Parameter tambahan yang tersedia di tabel:

```text
cah
mgh
t_alk
t_cl
iron
```

### log_sheet_ro_process

Parameter utama:

```text
ph
cond
sio2
frc
turbidity
temp
coc
```

Parameter tambahan yang tersedia di tabel:

```text
th
cah
mgh
t_alk
t_cl
```

## Field Data Yang Dibentuk Sebelum Masuk Model

Setiap row database diubah menjadi record standar:

```text
source_table
source_id
log_date
shift
area
asset
parameter
value
```

Contoh:

```json
{
  "source_table": "log_sheet_ro_process",
  "source_id": "2684",
  "log_date": "2023-08-01",
  "shift": null,
  "area": "WWTP INLET",
  "asset": "PROC05",
  "parameter": "ph",
  "value": 0.0
}
```

## Grouping Baseline Sementara

Histori dikelompokkan berdasarkan:

```text
area + asset + parameter
```

Contoh:

```text
WWTP INLET + PROC05 + ph
WWTP INLET + PROC05 + cond
DM WATER (MIXED BED OUTLET) + LOC001 + sio2
```

Artinya nilai pH di WWTP INLET tidak dibandingkan dengan pH area lain.

## Metode Deteksi

### 1. Robust Z-Score

Digunakan untuk mendeteksi nilai ekstrem terhadap median historis.

Rumus konsep:

```text
robust_z_score = selisih nilai terhadap median / median absolute deviation
```

Kelebihan:

- Lebih tahan terhadap outlier lama.
- Cocok untuk data manual yang kadang tidak konsisten.

Trigger:

```text
robust_z_score >= 3.5
```

Risk contribution:

```text
+40
```

### 2. EWMA Deviation

EWMA adalah Exponential Weighted Moving Average.

Digunakan untuk melihat apakah nilai terbaru bergeser jauh dari pola bergerak historis.

Kelebihan:

- Lebih responsif terhadap perubahan proses terbaru.
- Cocok untuk mendeteksi trend shift atau proses yang mulai berubah.

Trigger:

```text
ewma_deviation_score >= 3.0
```

Risk contribution:

```text
+30
```

### 3. Isolation Forest

Isolation Forest adalah model anomaly detection dari `scikit-learn`.

Pada MVP ini sifatnya opsional:

```text
Jika scikit-learn tersedia dan data histori cukup, model dipakai.
Jika tidak tersedia, program tetap berjalan tanpa Isolation Forest.
```

Minimal histori:

```text
10 data
```

Risk contribution jika anomaly:

```text
+30
```

## Risk Score

Skor akhir dihitung dari signal yang trigger.

```text
robust_z_score trigger: +40
ewma_deviation trigger: +30
isolation_forest trigger: +30
```

Maksimal:

```text
100
```

## Risk Level

Mapping:

```text
0-20   normal
21-40  low
41-60  medium
61-80  high
81-100 critical
```

Contoh:

```text
EWMA saja trigger:
score = 30
risk_level = low

Robust Z-Score + EWMA trigger:
score = 70
risk_level = high

Robust Z-Score + EWMA + Isolation Forest trigger:
score = 100
risk_level = critical
```

## Confidence

Confidence dihitung dari:

```text
jumlah history points
risk score
```

Makin banyak histori dan makin kuat sinyal anomaly, confidence makin tinggi.

Batas atas:

```text
0.95
```

Catatan:

Confidence bukan probabilitas kebenaran operasional. Confidence hanya menunjukkan seberapa kuat signal model berdasarkan data historis yang tersedia.

## Output Database

Hasil disimpan ke:

```text
ml_prediction_results
```

Field utama:

```text
model_key
model_version
prediction_type
source_table
source_id
area
asset
parameter
risk_level
confidence
prediction_json
recommended_action_json
requires_human_confirmation
predicted_at
created_at
updated_at
```

Model key:

```text
water_quality_anomaly_detection
```

Prediction type:

```text
anomaly_detection
```

## Isi prediction_json

Contoh:

```json
{
  "model_key": "water_quality_anomaly_detection",
  "risk_score": 70,
  "risk_level": "high",
  "confidence": 0.95,
  "signals": {
    "robust_z_score": 214.7608,
    "ewma_deviation_score": 153.0749,
    "isolation_forest_anomaly": null,
    "triggered": [
      "robust_z_score",
      "ewma_deviation"
    ]
  },
  "reason": "Latest value is anomalous based on robust_z_score, ewma_deviation.",
  "value": 0.0,
  "log_date": "2023-08-01T00:00:00",
  "shift": null,
  "history_points": 30
}
```

## Isi recommended_action_json

Contoh:

```json
{
  "summary": "Review anomalous parameter before operational adjustment.",
  "steps": [
    "Repeat manual sampling for the same area and parameter.",
    "Check instrument condition and calibration history.",
    "Compare with SOP Rule Engine recommendation for compliance context.",
    "Escalate ph review to chemist or supervisor if anomaly persists."
  ]
}
```

Catatan:

`recommended_action_json` dari ML adalah action generik. Nanti AI Agent akan membuat narasi lebih spesifik dengan membaca:

```text
hasil ML
hasil SOP Rule Engine
hasil Recommendation Rules Engine
konteks area proses
histori alert
```

## Human Confirmation

Semua hasil anomaly detection wajib:

```text
requires_human_confirmation = true
```

Artinya:

- ML tidak boleh otomatis mengubah set point.
- ML tidak boleh otomatis mengubah dosing.
- ML tidak boleh otomatis menutup/membuka valve.
- Operator/chemist/supervisor tetap menjadi pengambil keputusan.

## Contoh Interpretasi

Input model:

```text
Area: WWTP INLET
Parameter: pH
Value: 0.0
Risk: high
```

Interpretasi operasional:

```text
Nilai pH 0.0 tidak wajar untuk proses aktual. Kemungkinan besar ini adalah data kosong, salah input, instrument error, atau hasil import yang mengubah blank menjadi nol. Ulangi sampling dan validasi data sebelum membuat keputusan proses.
```

Suggestion action:

```text
1. Cek data source manual/PDF untuk tanggal dan area tersebut.
2. Ulangi sampling parameter yang anomaly.
3. Cek alat ukur dan kalibrasi.
4. Bandingkan dengan shift sebelum dan sesudah.
5. Eskalasi ke chemist/supervisor jika hasil ulang tetap abnormal.
```

## Data Quality Handling

Nilai berikut harus dicurigai sebagai data quality issue:

```text
pH = 0.0
conductivity = 0.0
turbidity = 0.0
nilai kosong yang tersimpan sebagai 0
nilai terlalu ekstrem dibanding histori
```

Untuk fase berikutnya, disarankan menambahkan klasifikasi:

```text
process_anomaly
data_quality_anomaly
instrument_anomaly
```

Saat ini program baru menyimpan `anomaly_detection` umum.

## Kapan Hasil Ditulis

Default:

```text
WTP_ANOMALY_WRITE_NORMAL=false
```

Maka yang ditulis hanya:

```text
risk_level != normal
```

Jika ingin semua hasil termasuk normal disimpan:

```text
WTP_ANOMALY_WRITE_NORMAL=true
```

## Query Cek Hasil

Latest result:

```sql
select
  id,
  source_table,
  source_id,
  area,
  asset,
  parameter,
  risk_level,
  confidence,
  predicted_at
from ml_prediction_results
order by id desc
limit 20;
```

Filter tanggal target:

```sql
select
  id,
  source_table,
  area,
  asset,
  parameter,
  risk_level,
  confidence,
  prediction_json->>'log_date' as log_date
from ml_prediction_results
where (prediction_json->>'log_date')::date = '2023-08-01'
order by id desc;
```

Summary risk:

```sql
select risk_level, count(*) as total
from ml_prediction_results
group by risk_level
order by total desc;
```

## Batasan MVP

Batasan saat ini:

- Belum ada baseline training permanen.
- Baseline masih dihitung dari histori 30 hari.
- Belum ada deduplication hasil jika command dijalankan berkali-kali untuk tanggal yang sama.
- Belum ada klasifikasi khusus data quality anomaly.
- Belum ada endpoint API khusus untuk membaca `ml_prediction_results`.
- Belum ada AI Agent generator otomatis untuk narasi operator.

## Rekomendasi Fase Berikutnya

1. Tambahkan deduplication berdasarkan:

```text
model_key + prediction_type + source_table + source_id + parameter + model_version
```

2. Tambahkan kolom eksplisit:

```text
target_date
```

agar filtering dashboard lebih mudah.

3. Tambahkan classification:

```text
data_quality_anomaly
process_anomaly
instrument_anomaly
```

4. Buat API list hasil ML:

```text
GET /api/ml/predictions
GET /api/ml/predictions/summary
GET /api/ml/predictions/{id}
```

5. Buat AI Agent job:

```text
ml_prediction_results
  -> ai_operational_insights
```

6. Buat trained baseline setelah data quality lebih bersih:

```text
ml_baselines
```

## Kesimpulan

Anomaly Detection MVP sudah cukup untuk mendeteksi pola tidak wajar dari data historis 30 hari.

Program ini paling berguna untuk:

- Early warning.
- Data quality detection.
- Trend/process shift detection.
- Context input untuk AI Agent.

Namun hasilnya tetap harus diperlakukan sebagai advisory sampai operator atau chemist mengonfirmasi kondisi aktual di lapangan.
