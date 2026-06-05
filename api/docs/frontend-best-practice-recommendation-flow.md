# Frontend Flow - Best Practice Recommendation dan Action Guidance

## Tujuan

Dokumen ini dipakai frontend untuk menampilkan hasil flow:

```text
SOP Rule Engine / Monitoring / Machine Learning
  -> Best Practice Recommendation Engine
  -> Template Explanation Provider
  -> Dashboard action guidance
  -> AI Analysis button nanti hanya saat AI Agent aktif
```

Pada kondisi sekarang frontend tidak perlu menampilkan tombol **AI Analysis**. Yang ditampilkan adalah **Action Guidance** dari Template Explanation Provider.

## Konsep UI

Halaman yang disarankan:

```text
/ml-dashboard
```

Komponen utama:

```text
Summary Cards
Recommendation List/Table
Recommendation Detail Drawer/Modal
Evidence / Chart Section
Problem Section
Action Guidance Section
```

Catatan UI:
Frontend phase sekarang tidak perlu menampilkan filter bar atau kontrol filter apa pun. Data ditampilkan langsung dari default endpoint/backend.

## Feature Flag Frontend

Gunakan flag frontend:

```text
isAiAgentEnabled = false
```

Untuk saat ini:

```text
isAiAgentEnabled=false
```

Behavior:

```text
false -> sembunyikan tombol AI Analysis.
true  -> tampilkan tombol AI Analysis.
```

Catatan:
Backend juga menjaga endpoint AI Agent dengan `BEST_PRACTICE_AI_AGENT_ENABLED=false`, jadi walaupun frontend salah menampilkan tombol, API akan mengembalikan `403`.

## Endpoint Yang Dipakai

### 1. Dashboard Chart Data

```http
GET /api/ml/dashboard/chart-data
```

Headers:

```http
Accept: application/json
Authorization: Bearer <token>
```

Query params:

```text
date_from=YYYY-MM-DD
date_to=YYYY-MM-DD
area
asset
parameter
priority=low|medium|high|critical
category=data_quality|process_anomaly|predictive_alert|process_correlation|maintenance_health
status=open|acknowledged|resolved|dismissed
limit
recommendation_limit
```

Catatan:
Query params di atas adalah kemampuan API untuk kebutuhan teknis/internal. Untuk tampilan frontend phase sekarang, jangan tampilkan filter tanggal, area, asset, parameter, priority, category, status, limit, atau recommendation limit kepada user.

Endpoint ini menjadi sumber utama untuk:

```text
Summary Cards
Anomaly Detection Chart
Predictive Alert Chart
Process Correlation Chart
Maintenance Health Chart
Recommendation Feed
```

### 2. Summary Cards

```http
GET /api/best-practice-recommendations/summary
```

Headers:

```http
Accept: application/json
Authorization: Bearer <token>
```

Dipakai untuk:

```text
Total open
Total high/critical
Total data_quality
Total predictive_alert
Total maintenance_health
```

Catatan:
Endpoint summary ini opsional jika frontend sudah memakai `data.summary` dari `/api/ml/dashboard/chart-data`.

### 3. List Recommendation

```http
GET /api/best-practice-recommendations?page=1&per_page=10&status=open
```

Query params:

```text
page
per_page
status=open
priority=low|medium|high|critical
category=compliance|data_quality|best_practice|process_anomaly|predictive_alert|process_correlation|maintenance_health
area
asset
parameter
source_type=monitoring_event|recommendation_result|ml_prediction
date_from=YYYY-MM-DD
date_to=YYYY-MM-DD
```

Catatan:
Query params list recommendation tetap tersedia di API, tetapi frontend phase sekarang tidak perlu menyediakan UI filter. Frontend boleh memakai default request seperti `page` dan `per_page` untuk pagination, tanpa menampilkan kontrol filter kepada user.

Catatan:
Endpoint list recommendation ini opsional jika frontend sudah memakai `data.recommendations` dari `/api/ml/dashboard/chart-data`.

### 4. Detail Recommendation

```http
GET /api/best-practice-recommendations/{id}
```

Dipakai saat user membuka row/detail drawer.

### 5. Action Guidance / Explanation

```http
GET /api/best-practice-recommendations/{id}/ai-explanations?status=completed
```

Walaupun endpoint masih memakai nama `ai-explanations`, untuk kondisi sekarang data completed berasal dari:

```text
model=template-provider-v1
ai_response_json.provider=template
```

Frontend sebaiknya memberi label:

```text
Action Guidance
```

Jangan beri label:

```text
AI Analysis
```

## Flow Halaman

### Initial Load

```text
1. Load ML dashboard chart data.
2. Render summary cards.
3. Render 4 chart panel.
4. Render recommendation feed.
```

Pseudo flow:

```text
fetchMlDashboardChartData({
  status: "open"
})
```

Catatan:
`status: "open"` dapat dipakai sebagai default internal request. Jangan tampilkan pilihan status sebagai filter di UI.

### User Klik Recommendation

```text
1. Ambil detail recommendation.
2. Ambil completed explanation.
3. Tampilkan chart/evidence, problem, suggestion, dan action guidance.
```

Pseudo flow:

```text
fetchRecommendationDetail(id)
fetchRecommendationExplanations(id, { status: "completed" })
```

Jika explanation kosong:

```text
Tampilkan fallback text:
"Action guidance belum tersedia. Jalankan proses generate recommendation/template guidance di backend."
```

## Field Dashboard Chart Yang Dirender

Endpoint:

```http
GET /api/ml/dashboard/chart-data
```

Field utama:

```text
summary
charts
recommendations
filters
```

Catatan:
`filters` adalah field response API jika backend mengirimkannya, tetapi frontend phase sekarang tidak perlu merendernya sebagai filter bar, dropdown, chip, date picker, atau kontrol filter lain.

Chart panel:

```text
charts.anomaly_detection
charts.predictive_alert
charts.process_correlation
charts.maintenance_health
```

Recommendation feed:

```text
recommendations[].problem
recommendations[].suggestion
recommendations[].operator_steps
recommendations[].safety_note
```

## Field Recommendation Yang Dirender

Field penting dari `best_practice_recommendations`:

```text
id
source_type
source_id
area
asset
parameter
category
priority
issue
reason
recommended_action
recommendation_steps_json
evidence_json
status
requires_human_confirmation
generated_by
created_at
updated_at
```

Card/list minimum:

```text
priority
category
area
asset
parameter
issue
recommended_action
status
created_at
```

Detail:

```text
issue
reason
recommended_action
recommendation_steps_json
evidence_json
requires_human_confirmation
```

Layout detail yang disarankan:

```text
Header:
- area
- asset
- parameter
- priority
- category

Evidence / Chart:
- chart ML jika source_type = ml_prediction
- evidence_json ringkas jika chart belum tersedia

Problem:
- issue
- reason
- model signal / rule evidence

Suggestion:
- suggested_action dari explanation atau recommended_action dari recommendation

Operator Steps:
- operator_steps_json dari explanation

Safety Note:
- ai_response_json.payload.safety_note
```

## Field Explanation Yang Dirender

Ambil item pertama dari:

```http
GET /api/best-practice-recommendations/{id}/ai-explanations?status=completed&per_page=1
```

Field penting:

```text
model
risk_summary
explanation
suggested_action
operator_steps_json
source_context_json
ai_response_json
generated_at
```

Render sebagai:

```text
Action Guidance
- Risk Summary
- Explanation
- Suggested Action
- Operator Steps
- Safety Note
```

Catatan:
`safety_note` saat ini tersimpan di dalam `ai_response_json.payload.safety_note`.

## Label UI

Gunakan label:

```text
Best Practice Recommendations
Action Guidance
Suggested Action
Operator Steps
Safety Note
Evidence
Evidence Chart
Problem
```

Jangan gunakan label berikut sebelum AI Agent aktif:

```text
AI Analysis
Ask AI
AI Agent
```

## Mapping Priority

```text
critical -> merah
high     -> oranye/merah muda
medium   -> kuning
low      -> hijau/biru netral
```

Urutan sorting default:

```text
critical
high
medium
low
```

## Mapping Category

```text
compliance:
Nilai mendekati atau keluar dari standar.

data_quality:
Nilai input/manual tidak wajar atau perlu validasi.

best_practice:
Rekomendasi dari rule/static recommendation.

process_anomaly:
Anomali dari model ML dibanding pola historis.

predictive_alert:
Prediksi parameter mendekati batas kritis.

process_correlation:
Hubungan antar parameter/area proses.

maintenance_health:
Health review equipment seperti SWRO/BWRO/UF.
```

## Kondisi Kosong dan Error

### List Kosong

Tampilkan:

```text
Tidak ada recommendation saat ini.
```

### Explanation Kosong

Tampilkan:

```text
Action guidance belum tersedia.
```

### API 401

Redirect ke login atau refresh token sesuai flow auth frontend.

### API 403 Saat POST AI Analysis

Artinya AI Agent belum aktif.

Frontend behavior:

```text
Sembunyikan tombol AI Analysis.
Tampilkan Action Guidance dari template provider.
```

### API 500

Tampilkan toast umum:

```text
Gagal memuat data. Coba lagi.
```

## Future AI Agent Flow

Saat AI Agent sudah aktif:

```text
isAiAgentEnabled=true
BEST_PRACTICE_AI_AGENT_ENABLED=true
```

Frontend boleh menampilkan tombol:

```text
AI Analysis
```

Saat tombol diklik:

```http
POST /api/best-practice-recommendations/{id}/ai-explanations/run
```

Body:

```json
{
  "language": "id",
  "audience": "operator",
  "force": false
}
```

Setelah POST:

```text
1. Tampilkan status pending.
2. Polling GET /ai-explanations setiap beberapa detik.
3. Jika completed, render hasil terbaru.
4. Jika failed, tampilkan pesan gagal dan tetap tampilkan template guidance.
```

## Rekomendasi UX Saat Ini

Untuk phase sekarang:

```text
Tampilkan list recommendations.
Tampilkan detail recommendation.
Tampilkan chart/evidence jika tersedia.
Tampilkan problem.
Tampilkan Action Guidance otomatis.
Jangan tampilkan filter bar atau kontrol filter.
Jangan tampilkan tombol AI Analysis.
Jangan tampilkan action status acknowledge/resolve/dismiss.
```

Dengan begitu operator tetap dapat suggestion action tanpa biaya AI dan tanpa dependency OpenAI.

## Endpoint Status Yang Belum Dipakai Frontend

Backend tetap memiliki endpoint berikut untuk phase workflow tindak lanjut, tetapi frontend phase sekarang tidak perlu memakai atau menampilkan tombolnya:

```http
PUT /api/best-practice-recommendations/{id}/acknowledge
PUT /api/best-practice-recommendations/{id}/resolve
PUT /api/best-practice-recommendations/{id}/dismiss
```
