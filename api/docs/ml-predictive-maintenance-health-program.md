# Machine Learning Program: Predictive Maintenance & Health Model

## Tujuan Program

**Predictive Maintenance & Health Model** dibuat untuk memantau kondisi equipment dari trend tekanan, flow, permeate/permit, dan reject.

Target awal program:

```text
SWRO / UF pressure health
BWRO pressure health
```

Program ini belum memprediksi sisa umur membrane secara presisi. MVP saat ini berfungsi sebagai **asset health scoring engine**.

## Posisi Dalam Flow Besar

```text
Input Manual / Import PDF
  -> SOP Rule Engine
  -> Recommendation Rules Engine
  -> ML Anomaly Detection
  -> ML Predictive Alert
  -> ML Process Correlation Optimizer
  -> ML Predictive Maintenance & Health
  -> AI Agent Operational Explanation
  -> Dashboard Operator
```

## Tujuan Operasional

Program ini membantu menjawab:

```text
Apakah delta pressure mulai naik?
Apakah product flow mulai turun?
Apakah permeate/permit turun?
Apakah reject meningkat?
Apakah operasi pressure/flow tidak stabil?
Asset mana yang perlu review sebelum fouling berat?
```

## Lokasi Program

Model logic:

```text
api/wtp-ml-service/app/models/predictive_maintenance_health.py
```

Runner:

```text
api/wtp-ml-service/app/predict/run_predictive_maintenance_health.py
```

## Command Untuk Menjalankan

```powershell
cd C:\Users\dwid4\Documents\project\wtpkp-api\api\wtp-ml-service
python -m app.predict.run_predictive_maintenance_health --date 2025-01-01
```

Pada program ini, `--date` adalah tanggal akhir periode health scoring.

## Environment

Variable khusus:

```text
WTP_MAINTENANCE_MODEL_VERSION=v1
WTP_MAINTENANCE_HISTORY_DAYS=90
WTP_MAINTENANCE_MIN_SAMPLES=14
WTP_MAINTENANCE_VOLATILITY_THRESHOLD=0.25
```

Penjelasan:

```text
WTP_MAINTENANCE_HISTORY_DAYS
Jumlah hari histori yang dipakai untuk menilai health.
Default: 90.

WTP_MAINTENANCE_MIN_SAMPLES
Minimum jumlah data agar health score dianggap layak.
Default: 14.

WTP_MAINTENANCE_VOLATILITY_THRESHOLD
Batas coefficient of variation untuk menandai operasi tidak stabil.
Default: 0.25.
```

## Sumber Data

Program membaca:

```text
log_sheet_swro_uf_pressure
log_sheet_bwro_pressure
```

## Parameter SWRO / UF

Tabel:

```text
log_sheet_swro_uf_pressure
```

Parameter:

```text
delta_p
prod_flow
prod_pres
reject_m3
permeate_avg_m3
inlet_pres
outlet_pres
```

Feature utama MVP:

```text
delta_p trend
prod_flow trend
permeate_avg_m3 trend
reject_m3 trend
volatility
```

## Parameter BWRO

Tabel:

```text
log_sheet_bwro_pressure
```

Parameter:

```text
delta_p
prod_pres
reject_m3
permit_m3
inlet_pres_1
inlet_pres_2
outlet_pres
```

Feature utama MVP:

```text
delta_p trend
permit_m3 trend
reject_m3 trend
volatility
```

## Grouping Asset

Data dikelompokkan berdasarkan:

```text
location_code
```

Jika `location_code` kosong, asset akan menjadi:

```text
unknown
```

## Metode Model

### 1. Linear Slope

Program menghitung slope dari nilai historis.

Contoh:

```text
delta_p meningkat -> slope positif
flow menurun -> slope negatif
reject meningkat -> slope positif
```

### 2. Relative Slope

Slope dinormalisasi terhadap rata-rata nilai agar parameter dengan skala berbeda tetap bisa dibandingkan.

Konsep:

```text
relative_slope = slope / average_value
```

### 3. Volatility

Volatility dihitung dengan coefficient of variation:

```text
std_dev / mean
```

Volatility tinggi bisa menunjukkan:

```text
operasi tidak stabil
instrument issue
sampling inconsistency
mode operasi berubah
```

## Health Score

Health score dimulai dari:

```text
100
```

Penalty:

```text
delta_p increasing        -25
flow decreasing           -25
permeate/permit decreasing -20
reject increasing         -15
high volatility           -10
```

Health score minimum:

```text
0
```

## Risk Level

Mapping:

```text
80-100 normal
60-79  low
40-59  medium
20-39  high
0-19   critical
```

## Estimated Condition

Program membuat estimasi kondisi berdasarkan signal:

```text
delta_p naik + flow/permeate turun
-> possible early fouling or clogging

reject naik + permeate/flow turun
-> possible efficiency degradation

volatility tinggi
-> unstable operation or possible instrument issue

tidak ada signal
-> stable
```

## Output Database

Output masuk ke:

```text
ml_prediction_results
```

Nilai utama:

```text
model_key = water_quality_predictive_maintenance_health
prediction_type = predictive_maintenance_health
parameter = health_score
requires_human_confirmation = true
```

## Contoh prediction_json

```json
{
  "model_key": "water_quality_predictive_maintenance_health",
  "health_score": 30,
  "risk_level": "high",
  "confidence": 0.88,
  "estimated_condition": "possible early fouling or clogging",
  "signals": {
    "triggered": [
      "delta_p_increasing",
      "flow_decreasing",
      "permeate_decreasing"
    ],
    "sample_count": 42,
    "delta_p_slope": 0.018,
    "flow_slope": -0.012,
    "permeate_slope": -0.014,
    "reject_slope": 0.004,
    "volatility": 0.11
  },
  "reason": "Maintenance health score reduced by delta_p_increasing, flow_decreasing, permeate_decreasing.",
  "asset": "SWRO1",
  "asset_type": "SWRO_UF",
  "period_start": "2024-10-03",
  "period_end": "2025-01-01"
}
```

## Contoh recommended_action_json

```json
{
  "summary": "Review SWRO1 health trend: possible early fouling or clogging.",
  "steps": [
    "Compare delta pressure trend with product flow or permeate trend.",
    "Verify pressure and flow instrument readings before maintenance decision.",
    "Review recent operating mode, cleaning history, and abnormal sampling notes.",
    "Prepare cleaning or inspection plan if the trend continues on the next input cycle."
  ]
}
```

## Contoh Interpretasi AI Agent

```text
Performa SWRO1 menunjukkan indikasi penurunan. Delta pressure meningkat sementara product flow dan permeate menurun, yang dapat mengarah ke fouling awal atau clogging. Operator disarankan memvalidasi instrument tekanan/flow dan menyiapkan review cleaning jika trend berlanjut.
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
  prediction_json->>'health_score' as health_score,
  prediction_json->>'estimated_condition' as estimated_condition,
  predicted_at
from ml_prediction_results
where prediction_type = 'predictive_maintenance_health'
order by id desc
limit 20;
```

Summary:

```sql
select risk_level, count(*) as total
from ml_prediction_results
where prediction_type = 'predictive_maintenance_health'
group by risk_level
order by total desc;
```

## Batasan MVP

- Belum memprediksi remaining useful life dalam hari.
- Belum membaca cleaning/maintenance event aktual.
- Belum memakai normalized pressure atau temperature correction.
- Belum memakai chemical cleaning log.
- Belum membedakan operating mode.
- Output masih advisory dan harus dikonfirmasi manusia.

## Rekomendasi Fase Berikutnya

1. Tambahkan cleaning event data.
2. Tambahkan target `days_to_cleaning`.
3. Tambahkan regression model:

```text
RandomForestRegressor
GradientBoostingRegressor
```

4. Tambahkan baseline per asset.
5. Tambahkan health trend chart di dashboard.
6. Hubungkan AI Agent untuk maintenance advisory.

## Kesimpulan

Predictive Maintenance & Health Model pada fase MVP adalah asset health scoring engine.

Program ini cocok untuk early warning membrane/equipment health, terutama saat delta pressure naik bersamaan dengan flow atau permeate yang turun.
