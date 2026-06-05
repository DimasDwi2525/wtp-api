# Machine Learning Program: Predictive Alert Model

## Tujuan Program

**Predictive Alert Model** dibuat untuk memberi peringatan dini sebelum parameter mencapai batas standar.

Program ini tidak hanya melihat nilai saat ini, tetapi melihat arah pergerakan nilai dari histori terbaru.

Contoh:

```text
Conductivity belum melewati batas maksimum, tetapi trend 30 hari terakhir naik dan proyeksi beberapa input berikutnya berpotensi melewati batas.
```

Pada kondisi seperti itu, model membuat predictive alert agar operator bisa melakukan review lebih awal.

## Perbedaan Dengan Anomaly Detection

```text
Anomaly Detection:
Apakah nilai terbaru tidak wajar dibanding pola historis?

Predictive Alert:
Apakah nilai terbaru sedang bergerak menuju batas standar dan berpotensi melewati limit?
```

Contoh:

```text
Anomaly Detection:
pH 0.0 terdeteksi tidak wajar karena berbeda jauh dari histori.

Predictive Alert:
Conductivity 95 belum melewati max 100, tetapi trend naik dan diprediksi mendekati/melewati max.
```

## Posisi Dalam Flow Besar

```text
Input Manual / Import PDF
  -> SOP Rule Engine
  -> Recommendation Rules Engine
  -> ML Anomaly Detection
  -> ML Predictive Alert
  -> AI Agent Operational Explanation
  -> Dashboard Operator
```

## Lokasi Program

Service Python:

```text
api/wtp-ml-service
```

Entrypoint:

```text
api/wtp-ml-service/app/predict/run_predictive_alert.py
```

Model logic:

```text
api/wtp-ml-service/app/models/predictive_alert.py
```

## Command Untuk Menjalankan

```powershell
cd C:\Users\dwid4\Documents\project\wtpkp-api\api\wtp-ml-service
python -m app.predict.run_predictive_alert --date 2025-01-01
```

Jika `--date` tidak dikirim, program memakai tanggal hari ini.

## Environment

Variable tambahan:

```text
WTP_PREDICTIVE_ALERT_MODEL_VERSION=v1
WTP_PREDICTIVE_ALERT_HORIZON_STEPS=3
```

Variable yang dipakai bersama dengan anomaly detection:

```text
WTP_ANOMALY_HISTORY_DAYS=30
WTP_ANOMALY_MIN_HISTORY_POINTS=5
WTP_ANOMALY_WRITE_NORMAL=false
```

Penjelasan:

```text
WTP_ANOMALY_HISTORY_DAYS
Jumlah hari histori yang dipakai untuk menghitung trend.

WTP_PREDICTIVE_ALERT_HORIZON_STEPS
Jumlah langkah input ke depan untuk proyeksi sederhana.
Default: 3.

WTP_ANOMALY_WRITE_NORMAL
Jika false, hanya alert non-normal yang disimpan.
```

## Sumber Data

Program membaca tabel:

```text
log_sheet_wtp
log_sheet_ro_plant
log_sheet_ro_process
```

Data target:

```text
data pada tanggal --date
```

Data histori:

```text
data 30 hari sebelum tanggal target
```

## Parameter Yang Dianalisis

Parameter mengikuti konfigurasi feature layer:

```text
ph
cond
tds
th
sio2
po4
frc
turbidity
temp
coc
```

Namun predictive alert paling berguna untuk parameter yang memiliki standar min/max di master table.

## Standard Yang Dipakai

### log_sheet_wtp

Sumber standard:

```text
master_locations
```

Mapping:

```text
ph        -> ph_min, ph_max
cond      -> cond_max
tds       -> tds_max
th        -> th_max
sio2      -> sio2_max
po4       -> po4_max
```

### log_sheet_ro_plant

Sumber standard:

```text
master_standard_ro
```

Mapping:

```text
ph        -> ph_min, ph_max
cond      -> cond_max
th        -> th_max
frc       -> frc_max
turbidity -> turb_max
```

### log_sheet_ro_process

Sumber standard:

```text
master_standard_ro_process
```

Mapping:

```text
ph        -> ph_min, ph_max
cond      -> cond_max
sio2      -> sio2_max
turbidity -> turb_max
temp      -> temp_max
```

Jika parameter tidak punya standard, model masih bisa menghitung trend tetapi tidak membuat alert limit-based kecuali ada trend change yang cukup kuat.

## Field Data Yang Dibentuk

Setiap row diubah menjadi record:

```text
source_table
source_id
log_date
shift
area
asset
parameter
value
standard_min
standard_max
```

Contoh:

```json
{
  "source_table": "log_sheet_wtp",
  "source_id": "14905",
  "area": "DM WATER (MIXED BED OUTLET)",
  "asset": "LOC001",
  "parameter": "sio2",
  "value": 10.2,
  "standard_min": null,
  "standard_max": 20.0
}
```

## Grouping Trend

Histori dikelompokkan berdasarkan:

```text
area + asset + parameter
```

Tujuannya agar trend tiap area dan parameter tidak tercampur dengan area lain.

## Metode Model

### 1. Linear Trend Projection

Model mengambil window nilai terbaru, maksimal 14 titik terakhir, lalu menghitung slope linear sederhana.

Konsep:

```text
projected_value = current_value + (trend_slope * horizon_steps)
```

Default:

```text
horizon_steps = 3
```

Artinya model memperkirakan arah beberapa input berikutnya, bukan forecast jangka panjang.

### 2. Standard Limit Distance

Model membandingkan nilai saat ini dan nilai proyeksi dengan batas standar.

Trigger:

```text
projected_above_max
projected_below_min
near_max_limit
near_min_limit
approaching_max_limit
approaching_min_limit
rapid_trend_change
```

## Trigger Dan Skor

### Projected Above Max

Kondisi:

```text
projected_value > standard_max
```

Risk contribution:

```text
+60
```

### Projected Below Min

Kondisi:

```text
projected_value < standard_min
```

Risk contribution:

```text
+60
```

### Near Max Limit

Kondisi:

```text
jarak value ke max <= 5%
dan trend tidak turun
```

Risk contribution:

```text
+40
```

### Approaching Max Limit

Kondisi:

```text
jarak value ke max <= 10%
dan trend tidak turun
```

Risk contribution:

```text
+25
```

### Near Min Limit

Kondisi:

```text
jarak value ke min <= 5%
dan trend tidak naik
```

Risk contribution:

```text
+40
```

### Approaching Min Limit

Kondisi:

```text
jarak value ke min <= 10%
dan trend tidak naik
```

Risk contribution:

```text
+25
```

### Rapid Trend Change

Kondisi:

```text
absolute trend_slope >= historical standard deviation
```

Risk contribution:

```text
+20
```

## Risk Level

Mapping sama dengan Anomaly Detection:

```text
0-20   normal
21-40  low
41-60  medium
61-80  high
81-100 critical
```

Contoh:

```text
projected_above_max:
score = 60
risk_level = medium

projected_above_max + rapid_trend_change:
score = 80
risk_level = high

near_max_limit:
score = 40
risk_level = low
```

## Output Database

Output masuk ke:

```text
ml_prediction_results
```

Nilai utama:

```text
model_key = water_quality_predictive_alert
prediction_type = predictive_alert
```

Field yang digunakan:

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
```

## Contoh prediction_json

```json
{
  "model_key": "water_quality_predictive_alert",
  "risk_score": 80,
  "risk_level": "high",
  "confidence": 0.91,
  "signals": {
    "trend_slope": 1.25,
    "projected_value": 101.5,
    "standard_min": null,
    "standard_max": 100.0,
    "distance_to_limit_ratio": 0.05,
    "triggered": [
      "projected_above_max",
      "rapid_trend_change"
    ]
  },
  "reason": "Predictive alert triggered by projected_above_max, rapid_trend_change.",
  "value": 97.75,
  "log_date": "2025-01-01T00:00:00",
  "shift": "Shift Siang",
  "history_points": 30,
  "horizon_steps": 3
}
```

## Contoh recommended_action_json

```json
{
  "summary": "Review parameter trend before it reaches the configured operating limit.",
  "steps": [
    "Monitor cond on the next shift or next manual input cycle.",
    "Compare projected risk with SOP Rule Engine compliance status.",
    "Check upstream process condition and instrument reliability.",
    "Prepare preventive action if the next value continues toward the limit."
  ]
}
```

## Cara Cek Hasil

```sql
select
  id,
  source_table,
  area,
  asset,
  parameter,
  risk_level,
  confidence,
  prediction_json->'signals' as signals,
  prediction_json->>'log_date' as log_date
from ml_prediction_results
where prediction_type = 'predictive_alert'
order by id desc
limit 20;
```

Filter tanggal:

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
where prediction_type = 'predictive_alert'
  and (prediction_json->>'log_date')::date = '2025-01-01'
order by id desc;
```

## Contoh Interpretasi AI Agent

Input hasil model:

```text
Area: DM WATER (MIXED BED OUTLET)
Parameter: conductivity
Current value: 95
Projected value: 101
Standard max: 100
Risk: high
```

Narasi AI Agent:

```text
Conductivity di DM WATER sedang bergerak mendekati batas maksimum. Nilai saat ini belum tentu melewati standard, tetapi trend terbaru menunjukkan risiko melampaui limit dalam beberapa input berikutnya. Operator disarankan memantau shift berikutnya, membandingkan dengan SOP Rule Engine, dan menyiapkan preventive review jika trend berlanjut.
```

## Batasan MVP

- Forecast masih linear sederhana.
- Horizon dihitung dalam jumlah input berikutnya, bukan jam aktual.
- Belum ada trained baseline permanen.
- Belum ada deduplication jika command dijalankan berulang untuk tanggal yang sama.
- Belum ada API dashboard khusus ML.
- Standard hanya dipakai jika tersedia dari master table.

## Rekomendasi Fase Berikutnya

1. Tambahkan kolom eksplisit:

```text
target_date
forecast_horizon
```

2. Tambahkan deduplication.

3. Bedakan alert:

```text
near_limit_alert
projected_limit_breach
rapid_deterioration
```

4. Buat API:

```text
GET /api/ml/predictions?prediction_type=predictive_alert
GET /api/ml/predictions/summary
```

5. Gabungkan dengan AI Agent agar output operator tidak berupa JSON teknis.

## Kesimpulan

Predictive Alert Model membantu operator melihat risiko lebih awal sebelum parameter melewati batas standar.

Program ini cocok untuk:

- Early warning.
- Preventive action.
- Monitoring trend parameter yang mendekati limit.
- Input konteks untuk AI Agent.

Hasil tetap advisory dan membutuhkan konfirmasi manusia sebelum tindakan operasional.
