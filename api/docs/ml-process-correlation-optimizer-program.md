# Machine Learning Program: Process Correlation Optimizer

## Tujuan Program

**Process Correlation Optimizer** dibuat untuk mencari hubungan antar parameter proses agar operator, chemist, supervisor, dan AI Agent punya konteks sebab-akibat awal.

Program ini menjawab pertanyaan:

```text
Jika parameter upstream berubah, apakah parameter downstream ikut berubah?
Apakah efeknya muncul pada input yang sama atau setelah beberapa input berikutnya?
Parameter mana yang perlu direview bersama sebelum adjustment?
```

Program ini belum melakukan optimasi otomatis terhadap dosing atau set point.

## Posisi Dalam Flow Besar

```text
Input Manual / Import PDF
  -> SOP Rule Engine
  -> Recommendation Rules Engine
  -> ML Anomaly Detection
  -> ML Predictive Alert
  -> ML Process Correlation Optimizer
  -> AI Agent Operational Explanation
  -> Dashboard Operator
```

## Perbedaan Dengan Program ML Lain

```text
Anomaly Detection:
Mendeteksi nilai yang tidak wajar dibanding histori.

Predictive Alert:
Mendeteksi nilai yang sedang bergerak menuju batas standar.

Process Correlation Optimizer:
Mendeteksi hubungan antar parameter dan antar area proses.
```

## Lokasi Program

Model logic:

```text
api/wtp-ml-service/app/models/process_correlation_optimizer.py
```

Runner:

```text
api/wtp-ml-service/app/predict/run_process_correlation_optimizer.py
```

## Command Untuk Menjalankan

```powershell
cd C:\Users\dwid4\Documents\project\wtpkp-api\api\wtp-ml-service
python -m app.predict.run_process_correlation_optimizer --date 2025-01-01
```

Pada program ini, `--date` adalah tanggal akhir periode analisa.

## Environment

Variable khusus:

```text
WTP_PROCESS_CORRELATION_MODEL_VERSION=v1
WTP_PROCESS_CORRELATION_HISTORY_DAYS=90
WTP_PROCESS_CORRELATION_MIN_SAMPLES=30
WTP_PROCESS_CORRELATION_MIN_SCORE=0.5
WTP_PROCESS_CORRELATION_MAX_LAG_STEPS=3
```

## Sumber Data MVP

MVP memakai:

```text
log_sheet_ro_process
```

Area:

```text
Sea Water (Before Clarifier)
Clarifier (Outlet)
AC Tower Recirculation water
MCTower Basin water
WWTP INLET
WWTP outlet
```

Parameter:

```text
ph
cond
th
cah
mgh
t_alk
t_cl
sio2
frc
turbidity
temp
coc
```

## Pasangan Korelasi MVP

```text
Sea Water (Before Clarifier) cond
-> Clarifier (Outlet) turbidity

Sea Water (Before Clarifier) turbidity
-> Clarifier (Outlet) turbidity

Clarifier (Outlet) turbidity
-> WWTP INLET turbidity

AC Tower Recirculation water coc
-> MCTower Basin water cond

WWTP INLET cond
-> WWTP outlet cond

WWTP INLET ph
-> WWTP outlet ph
```

## Metode Model

### Daily Average Series

Karena data manual bisa punya beberapa shift per hari, program mengubah data menjadi rata-rata harian per:

```text
area + asset + parameter
```

### Pearson Correlation

Pearson dipakai untuk membaca hubungan linear.

Interpretasi:

```text
score mendekati 1.0: source naik, target cenderung naik.
score mendekati -1.0: source naik, target cenderung turun.
score mendekati 0: hubungan lemah atau tidak terlihat.
```

### Lagged Correlation

Program mengecek:

```text
lag 0: target bergerak pada input harian yang sama
lag 1: target bergerak setelah 1 input berikutnya
lag 2: target bergerak setelah 2 input berikutnya
lag 3: target bergerak setelah 3 input berikutnya
```

Model memilih lag dengan absolute correlation paling kuat.

## Threshold

```text
sample_count >= 30
abs(correlation_score) >= 0.5
```

Risk level:

```text
abs(score) < 0.50     normal
abs(score) >= 0.50    low
abs(score) >= 0.70    medium
abs(score) >= 0.85    high
```

## Output Database

Output masuk ke:

```text
ml_prediction_results
```

Nilai utama:

```text
model_key = water_quality_process_correlation_optimizer
prediction_type = process_correlation_optimizer
source_table = log_sheet_ro_process
source_id = {period_end}:{scenario}
requires_human_confirmation = true
```

## Contoh prediction_json

```json
{
  "model_key": "water_quality_process_correlation_optimizer",
  "scenario": "wwtp_inlet_conductivity_to_outlet_conductivity",
  "source_area": "WWTP INLET",
  "source_asset": "PROC05",
  "source_parameter": "cond",
  "target_area": "WWTP outlet",
  "target_asset": "PROC06",
  "target_parameter": "cond",
  "correlation_method": "pearson_lagged_daily_average",
  "correlation_score": 0.78,
  "correlation_direction": "positive",
  "lag_steps": 1,
  "sample_count": 72,
  "risk_level": "medium",
  "confidence": 0.86,
  "period_start": "2024-10-03",
  "period_end": "2025-01-01",
  "reason": "Source parameter tends to be followed by target parameter movement in the same direction after 1 input step(s)."
}
```

## Contoh recommended_action_json

```json
{
  "summary": "Review upstream and downstream relationship before changing operating set point.",
  "steps": [
    "Compare cond at WWTP INLET with cond at WWTP outlet.",
    "Check whether the relationship is also visible in the latest shift or daily sample.",
    "Review chemical dosing, sampling quality, and instrument condition for the related process areas.",
    "Use this correlation as AI Agent context, not as automatic dosing control."
  ]
}
```

## Contoh Interpretasi AI Agent

```text
Conductivity di WWTP INLET memiliki hubungan positif yang cukup kuat dengan conductivity di WWTP outlet. Perubahan di inlet cenderung diikuti perubahan outlet pada input berikutnya. Operator disarankan membandingkan data sampling terbaru, mengecek kondisi treatment, dan memastikan tidak ada masalah instrument sebelum melakukan adjustment proses.
```

## Cara Cek Hasil

```sql
select
  id,
  area,
  asset,
  parameter,
  risk_level,
  confidence,
  prediction_json->>'scenario' as scenario,
  prediction_json->>'correlation_score' as correlation_score,
  prediction_json->>'lag_steps' as lag_steps,
  predicted_at
from ml_prediction_results
where prediction_type = 'process_correlation_optimizer'
order by id desc
limit 20;
```

## Batasan MVP

- Sumber data baru `log_sheet_ro_process`.
- Belum memakai `chemical_usage`.
- Belum menghitung Spearman correlation.
- Belum memakai RandomForest feature importance.
- Belum ada deduplication jika command dijalankan berulang.
- Correlation bukan bukti sebab-akibat final.
- Output masih advisory dan harus dikonfirmasi manusia.

## Rekomendasi Fase Berikutnya

1. Tambahkan `chemical_usage` untuk korelasi dosing PAC/Polymer.
2. Tambahkan Spearman correlation.
3. Tambahkan feature importance untuk target tertentu.
4. Tambahkan tabel khusus `ml_process_correlations` jika insight sudah stabil.
5. Tambahkan AI Agent insight generator.

## Kesimpulan

Process Correlation Optimizer adalah insight engine, bukan auto-control engine. Program ini membantu menemukan pola hubungan antar area proses sehingga AI Agent bisa memberi analisa yang lebih masuk akal dan tidak hanya melihat satu parameter secara terpisah.
