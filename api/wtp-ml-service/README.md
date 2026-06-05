# WTP ML Service

Python service untuk menjalankan program machine learning WTP di luar request Laravel.

## Anomaly Detection MVP

Program pertama adalah `water_quality_anomaly_detection`.

Metode:

- Robust Z-Score untuk mendeteksi nilai ekstrem terhadap baseline historis.
- EWMA deviation untuk mendeteksi perubahan terbaru terhadap pola bergerak.
- Isolation Forest opsional jika `scikit-learn` tersedia dan data historis cukup.

Output ditulis ke tabel Laravel:

```text
ml_prediction_results
```

Semua output fase awal memakai:

```text
requires_human_confirmation = true
```

Artinya hasil ML belum boleh otomatis mengubah operasi plant.

## Predictive Alert MVP

Program kedua adalah `water_quality_predictive_alert`.

Metode:

- Linear trend projection untuk memproyeksikan beberapa input berikutnya.
- Standard limit distance untuk mendeteksi parameter yang mendekati atau diproyeksikan melewati batas standar.

Command:

```powershell
python -m app.predict.run_predictive_alert --date 2025-01-01
```

## Process Correlation Optimizer MVP

Program ketiga adalah `water_quality_process_correlation_optimizer`.

Metode:

- Pearson correlation untuk hubungan antar parameter.
- Lagged daily average correlation untuk melihat efek setelah beberapa input berikutnya.

Command:

```powershell
python -m app.predict.run_process_correlation_optimizer --date 2025-01-01
```

## Predictive Maintenance & Health MVP

Program keempat adalah `water_quality_predictive_maintenance_health`.

Metode:

- Pressure and flow trend scoring.
- Asset health score untuk SWRO/UF dan BWRO.

Command:

```powershell
python -m app.predict.run_predictive_maintenance_health --date 2025-01-01
```

## Install

```powershell
cd api\wtp-ml-service
python -m venv .venv
.\.venv\Scripts\activate
pip install -r requirements.txt
```

## Environment Variables

Jangan hardcode credential. Salin template `.env.example` menjadi `.env`, lalu isi credential lokal.

```powershell
copy .env.example .env
```

Contoh isi:

```text
WTP_DB_HOST=127.0.0.1
WTP_DB_PORT=5432
WTP_DB_DATABASE=wtp
WTP_DB_USERNAME=<username>
WTP_DB_PASSWORD=<password>
WTP_ANOMALY_MODEL_VERSION=v1
WTP_PREDICTIVE_ALERT_MODEL_VERSION=v1
WTP_PROCESS_CORRELATION_MODEL_VERSION=v1
WTP_MAINTENANCE_MODEL_VERSION=v1
WTP_ANOMALY_HISTORY_DAYS=30
WTP_PROCESS_CORRELATION_HISTORY_DAYS=90
WTP_MAINTENANCE_HISTORY_DAYS=90
WTP_ANOMALY_MIN_HISTORY_POINTS=5
WTP_PREDICTIVE_ALERT_HORIZON_STEPS=3
WTP_PROCESS_CORRELATION_MIN_SAMPLES=30
WTP_PROCESS_CORRELATION_MIN_SCORE=0.5
WTP_PROCESS_CORRELATION_MAX_LAG_STEPS=3
WTP_MAINTENANCE_MIN_SAMPLES=14
WTP_MAINTENANCE_VOLATILITY_THRESHOLD=0.25
WTP_ANOMALY_WRITE_NORMAL=false
```

File `.env` tidak perlu commit.

## Run Prediction

```powershell
cd api\wtp-ml-service
python -m app.predict.run_anomaly_detection --date 2025-01-01
```

Jika `--date` tidak dikirim, job memakai tanggal hari ini.

## Test

```powershell
cd api\wtp-ml-service
python -m unittest discover -s tests
```
