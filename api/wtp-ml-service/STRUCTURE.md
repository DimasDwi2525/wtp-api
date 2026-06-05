# WTP ML Service Structure

Dokumen ini menjelaskan fungsi folder dan file dasar di `wtp-ml-service`.

## Root Folder

```text
wtp-ml-service/
```

Folder ini adalah service Python terpisah dari Laravel. Tujuannya agar program machine learning bisa dikembangkan, dites, dan dijalankan sebagai background job tanpa membebani request API Laravel.

## app

```text
app/
```

Folder utama source code Python.

Semua logic aplikasi ML ditempatkan di sini, mulai dari konfigurasi, koneksi database, feature engineering, model, prediction job, training job, dan penyimpanan output.

## app/__init__.py

```text
app/__init__.py
```

File ini menandai `app` sebagai Python package.

Kegunaannya:

- Membuat folder `app` bisa di-import oleh Python.
- Memungkinkan command seperti:

```powershell
python -m app.predict.run_anomaly_detection
```

- Menjaga struktur service tetap modular.

File ini biasanya tidak perlu banyak logic. Cukup digunakan sebagai penanda package.

## app/config.py

```text
app/config.py
```

File ini bertanggung jawab membaca konfigurasi runtime dari environment variable dan file `.env` lokal.

Kegunaannya:

- Menghindari hardcode credential database.
- Membaca `.env` di folder `wtp-ml-service` jika file itu tersedia.
- Menentukan koneksi PostgreSQL.
- Menentukan konfigurasi model anomaly detection seperti jumlah hari histori dan minimum data historis.

Konfigurasi yang dibaca:

```text
WTP_DB_HOST
WTP_DB_PORT
WTP_DB_DATABASE
WTP_DB_USERNAME
WTP_DB_PASSWORD
WTP_ANOMALY_MODEL_VERSION
WTP_ANOMALY_HISTORY_DAYS
WTP_ANOMALY_MIN_HISTORY_POINTS
WTP_ANOMALY_WRITE_NORMAL
```

Object utama:

```text
DatabaseConfig
AppConfig
loadConfig()
```

`loadConfig()` dipanggil oleh prediction job untuk mendapatkan konfigurasi aktif.

Urutan pembacaan:

```text
environment variable aktif
fallback dari file .env lokal
default value di config.py
```

Template aman tersedia di:

```text
.env.example
```

## app/db.py

```text
app/db.py
```

File ini bertanggung jawab untuk koneksi dan query PostgreSQL.

Kegunaannya:

- Membuka koneksi database PostgreSQL.
- Menutup koneksi secara aman setelah job selesai.
- Menyediakan helper `fetchRows()` untuk mengambil data.

Function utama:

```text
connectPostgres()
fetchRows()
```

`connectPostgres()` memakai `psycopg2-binary`. Dependency ini hanya dibutuhkan saat job benar-benar membaca atau menulis ke PostgreSQL.

Jika dependency belum terinstall, service akan memberikan error yang jelas:

```text
psycopg2-binary is required for PostgreSQL access.
```

## app/features

```text
app/features/
```

Folder ini berisi logic feature engineering atau persiapan data sebelum masuk ke model.

Feature engineering diperlukan karena data database biasanya belum langsung siap untuk model ML.

Contoh tanggung jawab:

- Normalisasi shift.
- Konversi nilai parameter ke float.
- Mengubah row database menjadi record parameter.
- Menentukan daftar source table dan parameter yang dibaca.

## app/features/__init__.py

```text
app/features/__init__.py
```

Menandai `features` sebagai Python package agar modul di dalamnya bisa di-import.

## app/features/time_features.py

```text
app/features/time_features.py
```

Berisi helper untuk fitur berbasis waktu.

Saat ini digunakan untuk normalisasi urutan shift:

```text
Shift Pagi / Shift 1  -> 1
Shift Siang / Shift 2 -> 2
Shift Malam / Shift 3 -> 3
```

Fitur ini berguna saat nanti model perlu membaca pola per shift atau membandingkan antar shift.

## app/features/water_quality_features.py

```text
app/features/water_quality_features.py
```

Berisi konfigurasi source table dan parameter kualitas air.

Source awal:

```text
log_sheet_wtp
log_sheet_ro_plant
log_sheet_ro_process
```

Parameter awal:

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

File ini juga mengubah row database menjadi record yang seragam:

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

Format seragam ini membuat model tidak perlu peduli data berasal dari tabel WTP, RO Plant, atau RO Process.

## app/models

```text
app/models/
```

Folder untuk logic model machine learning.

Setiap program ML sebaiknya punya file sendiri di folder ini.

Contoh:

```text
anomaly_detection.py
predictive_alert.py
process_correlation_optimizer.py
predictive_maintenance_health.py
```

## app/models/__init__.py

```text
app/models/__init__.py
```

Menandai `models` sebagai Python package.

## app/models/anomaly_detection.py

```text
app/models/anomaly_detection.py
```

Berisi logic program Anomaly Detection MVP.

Metode yang digunakan:

- Robust Z-Score.
- EWMA deviation.
- Isolation Forest opsional jika `scikit-learn` tersedia.

Function penting:

```text
riskLevel()
robustZScore()
ewma()
ewmaDeviationScore()
isolationForestScore()
calculateAnomalyPrediction()
buildRecommendedAction()
```

Output model berupa:

```text
risk_score
risk_level
confidence
signals
reason
recommended_action
```

## app/models/predictive_alert.py

```text
app/models/predictive_alert.py
```

Berisi logic program Predictive Alert MVP.

Metode yang digunakan:

- Linear trend projection.
- Standard limit distance.

Function penting:

```text
linearSlope()
calculatePredictiveAlert()
calculateLimitRisk()
buildRecommendedAction()
```

Output model berupa:

```text
risk_score
risk_level
confidence
trend_slope
projected_value
standard_min
standard_max
triggered signals
```

## app/models/process_correlation_optimizer.py

```text
app/models/process_correlation_optimizer.py
```

Berisi logic Process Correlation Optimizer MVP.

Metode yang digunakan:

- Daily average series.
- Pearson correlation.
- Lagged correlation.

Function penting:

```text
pearsonCorrelation()
buildDailyAverageSeries()
calculateLaggedCorrelation()
findBestLaggedCorrelation()
calculateProcessCorrelationInsights()
buildRecommendedAction()
```

Output model berupa:

```text
source_area
source_parameter
target_area
target_parameter
correlation_score
correlation_direction
lag_steps
sample_count
risk_level
confidence
```

## app/models/predictive_maintenance_health.py

```text
app/models/predictive_maintenance_health.py
```

Berisi logic Predictive Maintenance & Health MVP.

Metode yang digunakan:

- Linear slope.
- Relative slope.
- Coefficient of variation.
- Asset health score.

Function penting:

```text
linearSlope()
relativeSlope()
coefficientOfVariation()
healthRiskLevel()
estimateCondition()
calculateHealthScore()
buildRecommendedAction()
```

Output model berupa:

```text
health_score
risk_level
estimated_condition
delta_p_slope
flow_slope
permeate_slope
reject_slope
volatility
```

## app/predict

```text
app/predict/
```

Folder untuk entrypoint job prediksi.

File di folder ini biasanya menjalankan flow lengkap:

```text
load config
connect database
fetch source data
run model
write prediction result
```

## app/predict/__init__.py

```text
app/predict/__init__.py
```

Menandai `predict` sebagai Python package.

## app/predict/run_anomaly_detection.py

```text
app/predict/run_anomaly_detection.py
```

Entrypoint untuk menjalankan Anomaly Detection.

Command:

```powershell
python -m app.predict.run_anomaly_detection --date 2025-01-01
```

Tanggung jawab:

- Membaca konfigurasi.
- Mengambil data historis.
- Mengambil data target date.
- Mengelompokkan histori per area, asset, dan parameter.
- Menjalankan `calculateAnomalyPrediction()`.
- Menulis hasil abnormal ke `ml_prediction_results`.

## app/predict/run_predictive_alert.py

```text
app/predict/run_predictive_alert.py
```

Entrypoint untuk menjalankan Predictive Alert.

Command:

```powershell
python -m app.predict.run_predictive_alert --date 2025-01-01
```

Tanggung jawab:

- Membaca konfigurasi.
- Mengambil histori dan data target.
- Mengambil batas standard dari master table.
- Menghitung trend per area, asset, dan parameter.
- Memproyeksikan nilai beberapa input berikutnya.
- Menulis hasil predictive alert ke `ml_prediction_results`.

## app/predict/run_process_correlation_optimizer.py

```text
app/predict/run_process_correlation_optimizer.py
```

Entrypoint untuk menjalankan Process Correlation Optimizer.

Command:

```powershell
python -m app.predict.run_process_correlation_optimizer --date 2025-01-01
```

Tanggung jawab:

- Membaca histori RO Process.
- Mengubah data shift menjadi daily average.
- Menghitung korelasi antar pasangan area/parameter.
- Mencari lag terbaik.
- Menulis insight korelasi ke `ml_prediction_results`.

## app/predict/run_predictive_maintenance_health.py

```text
app/predict/run_predictive_maintenance_health.py
```

Entrypoint untuk menjalankan Predictive Maintenance & Health.

Command:

```powershell
python -m app.predict.run_predictive_maintenance_health --date 2025-01-01
```

Tanggung jawab:

- Membaca histori SWRO/UF dan BWRO pressure.
- Mengelompokkan data per asset.
- Menghitung health score dari trend pressure, flow, permeate/permit, dan reject.
- Menulis hasil health scoring ke `ml_prediction_results`.

## app/storage

```text
app/storage/
```

Folder untuk logic penyimpanan output model dan metadata model.

Tujuannya agar model tidak langsung berisi SQL insert atau detail registry.

## app/storage/__init__.py

```text
app/storage/__init__.py
```

Menandai `storage` sebagai Python package.

## app/storage/prediction_writer.py

```text
app/storage/prediction_writer.py
```

Berisi helper untuk menulis hasil prediksi ke tabel:

```text
ml_prediction_results
```

Function utama:

```text
writePrediction()
```

File ini menyimpan payload JSON model ke kolom:

```text
prediction_json
recommended_action_json
```

## app/storage/model_registry.py

```text
app/storage/model_registry.py
```

Berisi daftar model yang dikenali service.

Saat ini berisi:

```text
water_quality_anomaly_detection
water_quality_predictive_alert
water_quality_process_correlation_optimizer
water_quality_predictive_maintenance_health
```

Ke depan registry ini bisa dipakai untuk dokumentasi internal, versioning model, atau validasi job.

## app/train

```text
app/train/
```

Folder untuk entrypoint training model.

Pada MVP anomaly detection, training belum menyimpan artifact khusus karena metode awal memakai robust statistic dan optional Isolation Forest saat prediction time.

Nanti folder ini akan penting untuk model seperti:

- Predictive Alert Model.
- Process Correlation Optimizer.
- Predictive Maintenance & Health Model.

## app/train/__init__.py

```text
app/train/__init__.py
```

Menandai `train` sebagai Python package.

## app/train/train_anomaly_detection.py

```text
app/train/train_anomaly_detection.py
```

Placeholder training command untuk anomaly detection.

Saat ini hanya menjelaskan bahwa MVP belum membutuhkan persisted training artifact.

## models

```text
models/
```

Folder ini disiapkan untuk menyimpan artifact model yang sudah dilatih.

Contoh artifact di masa depan:

```text
models/anomaly_detection/model.joblib
models/predictive_alert/model.joblib
```

Pada MVP awal, folder ini belum wajib terisi.

## tests

```text
tests/
```

Folder unit test Python.

Test saat ini fokus pada logic model anomaly detection tanpa perlu koneksi database.

Command:

```powershell
python -m unittest discover -s tests
```

## requirements.txt

```text
requirements.txt
```

Daftar dependency Python untuk runtime ML.

Isi utama:

```text
pandas
numpy
scikit-learn
sqlalchemy
psycopg2-binary
joblib
python-dotenv
pydantic
```

Catatan:

- Unit test dasar tidak memaksa semua dependency berat terinstall.
- PostgreSQL runtime tetap membutuhkan `psycopg2-binary`.
- Isolation Forest membutuhkan `scikit-learn`.

## README.md

```text
README.md
```

Dokumentasi penggunaan cepat service:

- Cara install.
- Environment variable.
- Cara menjalankan prediction job.
- Cara menjalankan test.

## Alur Eksekusi Anomaly Detection

```text
run_anomaly_detection.py
  -> loadConfig()
  -> connectPostgres()
  -> fetchSourceRows()
  -> buildParameterRecords()
  -> calculateAnomalyPrediction()
  -> buildRecommendedAction()
  -> writePrediction()
  -> ml_prediction_results
```

## Prinsip Desain

- Laravel tetap menjadi API utama.
- Python service fokus pada ML.
- Credential tidak di-hardcode.
- Output ML disimpan ke database agar bisa dibaca dashboard dan AI Agent.
- Semua hasil ML fase awal wajib dikonfirmasi manusia.
