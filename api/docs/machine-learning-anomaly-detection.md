# Machine Learning Anomaly Detection

## Tujuan

Anomaly Detection adalah program machine learning pertama untuk flow:

```text
SOP Rule Engine -> Machine Learning -> AI Agent
```

Di fase ini ML tidak menggantikan SOP Rule Engine. ML bertugas mencari nilai tidak wajar berdasarkan pola historis, termasuk nilai yang masih terlihat compliant tetapi berbeda jauh dari kebiasaan proses.

## Scope MVP

Sumber data:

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

Output disimpan ke:

```text
ml_prediction_results
```

## Metode Deteksi

### Robust Z-Score

Membandingkan nilai terbaru terhadap median dan median absolute deviation dari histori. Cocok untuk data input manual karena lebih tahan terhadap nilai ekstrem dibanding rata-rata biasa.

Trigger awal:

```text
robust_z_score >= 3.5
```

### EWMA Deviation

Membandingkan nilai terbaru dengan exponential moving average dari histori. Cocok untuk mendeteksi perubahan proses yang mulai bergeser.

Trigger awal:

```text
ewma_deviation_score >= 3.0
```

### Isolation Forest

Model opsional dari scikit-learn untuk mendeteksi pola anomali non-linear sederhana. Pada MVP, model ini berjalan jika dependency tersedia dan data historis cukup.

## Risk Scoring

Skor awal:

```text
robust anomaly: +40
ewma anomaly: +30
isolation anomaly: +30
```

Level risiko:

```text
0-20 normal
21-40 low
41-60 medium
61-80 high
81-100 critical
```

## Human Review

Semua hasil ML wajib memakai:

```text
requires_human_confirmation = true
```

ML hanya memberikan early warning. Keputusan tindakan tetap mengikuti operator, chemist, supervisor, dan SOP lapangan.

## Peran AI Agent Setelah ML

ML menghasilkan sinyal numerik:

```text
parameter X area Y risk high karena robust z-score dan EWMA trigger
```

AI Agent memakai sinyal itu sebagai konteks untuk membuat bahasa operasional:

```text
Conductivity di area SWRO terlihat naik tidak normal dibanding histori 30 hari. Ulangi sampling, cek instrument, dan bandingkan dengan rule compliance sebelum adjustment.
```

Jadi AI Agent bukan menggantikan model, tetapi menerjemahkan hasil model dan rule engine menjadi analisa serta suggestion action yang mudah dipahami.

## Runtime

Service Python berada di:

```text
wtp-ml-service
```

Command:

```powershell
python -m app.predict.run_anomaly_detection --date 2025-01-01
```

Dependency runtime ada di:

```text
wtp-ml-service/requirements.txt
```
