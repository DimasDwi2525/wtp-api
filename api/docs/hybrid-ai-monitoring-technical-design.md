# Hybrid AI Monitoring Technical Design

## Tujuan

Fitur Hybrid AI Monitoring dibuat untuk membantu operator dan supervisor melihat kondisi kualitas air secara cepat, menemukan anomali lebih awal, dan mendapatkan rekomendasi tindakan tanpa membuat biaya AI berjalan terus-menerus.

Prinsip utama:

- Realtime monitoring menggunakan rule engine Laravel yang murah dan cepat.
- AI analysis hanya berjalan saat user meminta, saat schedule tertentu, atau saat ada kondisi critical.
- Frontend tidak memanggil Codex, OpenAI, atau model AI langsung.
- Semua hasil monitoring dan analisa disimpan ke database agar dashboard cepat.
- AI digunakan untuk interpretasi, root cause candidate, risk advisory, dan recommended action.

## Scope Fase Pertama

Fase pertama fokus pada fondasi hybrid monitoring:

1. Menyimpan realtime monitoring event dari rule engine.
2. Menyimpan hasil AI report.
3. Menyimpan agent memory sederhana.
4. Menyediakan API dashboard untuk frontend.
5. Menyediakan endpoint request manual AI analysis.
6. Menyiapkan struktur agar Codex/orchestrator eksternal bisa dipasang pada fase berikutnya.

Fase pertama tidak memanggil AI langsung dari request frontend.

## High Level Architecture

```text
User input logsheet
  -> Laravel validation
  -> Save logsheet data
  -> Rule engine checks latest value
  -> Save monitoring event if warning, critical, missing, or outlier
  -> Dashboard reads monitoring events

Manual or scheduled AI analysis
  -> User clicks Run AI Analysis or scheduler triggers job
  -> Laravel records analysis request
  -> External orchestrator reads data through API or MCP tools
  -> Codex analyzes data
  -> Orchestrator writes report back to Laravel
  -> Dashboard reads saved AI report
```

## Monitoring Layers

### Layer 1: Realtime Rule Monitoring

Berjalan setiap data logsheet dibuat atau diupdate.

Karakter:

- Cepat.
- Tidak menggunakan AI.
- Tidak ada biaya model.
- Cocok untuk validasi operational dan alert awal.

Contoh deteksi:

- Parameter melewati batas standar.
- Parameter mendekati batas standar.
- Nilai kosong pada parameter penting.
- Nilai nol yang mencurigakan.
- Lonjakan antar shift.
- Perubahan besar dibanding data historis sederhana.

### Layer 2: AI Analysis

Berjalan hanya saat dibutuhkan.

Trigger:

- User klik tombol Run AI Analysis.
- Scheduler akhir shift, harian, bulanan, atau tahunan.
- Critical monitoring event.

Karakter:

- Lebih mahal dari rule engine.
- Tidak boleh dipanggil setiap input normal.
- Fokus pada insight, risiko, root cause candidate, dan recommended action.

## Analisa yang Harus Didukung

### 1. Analisa Kualitas Air Per Parameter

Menganalisa parameter seperti:

- pH
- conductivity
- TDS
- P.Alk
- M.Alk
- total hardness
- silica
- phosphate
- free residual chlorine
- turbidity
- temperature
- COC

Output:

- Normal.
- Warning.
- Critical.
- Missing.
- Outlier.

### 2. Analisa Batas Standar / Compliance

Membandingkan nilai aktual dengan master standard.

Output:

- Compliant.
- Near limit.
- Non-compliant.
- Standard missing.

Action:

- Simpan violation sebagai monitoring event.
- Tandai severity berdasarkan parameter dan area proses.

### 3. Analisa Per Shift

Membandingkan Shift Pagi, Shift Siang, dan Shift Malam.

Output:

- Shift paling abnormal.
- Perubahan antar shift.
- Lonjakan nilai.
- Average yang menutupi masalah pada salah satu shift.

### 4. Analisa Trend Harian, Bulanan, Tahunan

Digunakan terutama oleh AI report dan dashboard summary.

Output:

- Increasing trend.
- Decreasing trend.
- Stable.
- Fluctuating.
- Deteriorating.

### 5. Analisa Outlier / Nilai Tidak Wajar

Outlier dipisahkan dari compliance karena nilai bisa masih dalam batas tetapi tetap tidak wajar.

Contoh:

- Conductivity naik drastis dibanding shift sebelumnya.
- pH berubah terlalu jauh dalam satu hari.
- Flow atau pressure bernilai nol padahal equipment seharusnya running.
- Nilai kosong atau format tidak konsisten.

### 6. Analisa Performa Proses

Membaca hubungan antar area proses.

Contoh:

- Pretreatment buruk dapat memengaruhi RO.
- RO permeate conductivity naik dapat mengindikasikan membrane issue.
- Mixed bed outlet memburuk dapat mengindikasikan resin exhaustion.
- Delta pressure naik dapat mengindikasikan fouling atau clogging.
- Chemical usage tidak sebanding dengan kualitas output.

### 7. Analisa Risiko Boiler / Steam

Risk advisory untuk boiler dan steam system.

Risiko:

- Scaling.
- Corrosion.
- Silica carryover.
- Steam contamination.
- Deposit.

Catatan:

- Output harus berupa advisory.
- Keputusan operasi tetap berada pada operator, chemist, atau supervisor.

### 8. Analisa Kualitas Data

Wajib ada agar AI tidak mengambil kesimpulan dari data buruk.

Contoh:

- Field penting kosong.
- Shift belum lengkap.
- Nilai nol mencurigakan.
- Tanggal tidak cocok.
- Standard tidak ditemukan.

### 9. Recommended Action

Output akhir yang paling berguna untuk user.

Contoh struktur:

```json
{
  "priority": "high",
  "area": "DM Water",
  "issue": "pH is outside standard range",
  "reason": "Shift Malam value is below the configured minimum standard.",
  "recommended_action": "Repeat sampling and review chemical dosing.",
  "assigned_to_role": "chemist",
  "status": "open"
}
```

## Database Design

Target database aplikasi adalah PostgreSQL. Migration fitur hybrid monitoring harus tetap memakai schema builder Laravel yang kompatibel dengan PostgreSQL dan tidak boleh mengubah konfigurasi database environment.

### agent_monitoring_events

Menyimpan hasil deteksi realtime rule engine.

Field usulan:

```text
id
source_table
source_id
log_date
shift
area
parameter
value
standard_min
standard_max
status
severity
message
detected_by
is_acknowledged
acknowledged_by
acknowledged_at
created_at
updated_at
```

Status:

```text
normal
warning
critical
missing
outlier
```

Severity:

```text
low
medium
high
critical
```

### agent_reports

Menyimpan hasil AI analysis.

Field usulan:

```text
id
report_type
period_start
period_end
status
summary
payload_json
data_hash
generated_by
generated_at
created_at
updated_at
```

Report type:

```text
daily
monthly
yearly
shift
critical_incident
```

Generated by:

```text
manual
scheduler
critical_trigger
codex
```

### agent_memories

Menyimpan catatan agent yang reusable.

Field usulan:

```text
id
memory_key
memory_type
content
metadata_json
created_at
updated_at
```

Memory type:

```text
rule
observation
preference
process_note
```

### agent_analysis_requests

Disarankan untuk mencatat permintaan analisa manual atau scheduled.

Field usulan:

```text
id
report_type
period_start
period_end
mode
status
requested_by
requested_at
processed_at
error_message
created_at
updated_at
```

Mode:

```text
manual
scheduler
critical_trigger
```

Status:

```text
pending
running
completed
failed
cancelled
```

## Rule Engine Design

Rule engine sebaiknya berada di helper/service, bukan di controller.

File kandidat:

```text
app/Helpers/AgentMonitoringRuleEngine.php
app/Helpers/AgentMonitoringEventBuilder.php
app/Helpers/AgentMonitoringStandardResolver.php
```

Tanggung jawab:

- Resolve standard min/max berdasarkan resource, area, dan parameter.
- Bandingkan nilai aktual dengan standar.
- Cek nilai missing.
- Cek nilai nol mencurigakan.
- Cek perubahan dari shift sebelumnya.
- Cek historical baseline sederhana.
- Tentukan status dan severity.
- Simpan event hanya jika perlu perhatian.

Rule engine error tidak boleh menggagalkan create/update logsheet. Jika rule engine gagal, data utama tetap tersimpan dan error dicatat ke log Laravel.

## Recommendation Rules Engine

Recommendation Rules Engine mengubah monitoring event menjadi best practice action yang konsisten.

Flow:

```text
agent_monitoring_events
  -> recommendation_rules
  -> recommendation_results
  -> AI Agent explanation
```

Rules awal dibuat lewat seeder, bukan CRUD admin.

Naming dibuat netral sebagai recommendation/best practice karena belum menjadi SOP final lapangan.

Sumber area saat ini mengikuti master table yang sudah tersedia:

```text
master_locations.location_name
master_standard_ro.location_name
master_standard_ro_process.location_name
```

Catatan pengecekan lokal: tabel `master_area_locations` belum tersedia di database PostgreSQL `wtp`, sehingga mapping area recommendation rule memakai master location tables di atas.

Tabel:

```text
recommendation_rules
recommendation_results
```

Status rule:

```text
draft
reviewed
approved
archived
```

Status result:

```text
open
acknowledged
resolved
dismissed
```

Semua recommendation result wajib dianggap sebagai review action yang membutuhkan konfirmasi manusia.

Contoh scenario key:

```text
dm_water_ph_out_of_range
dm_water_conductivity_high
dm_water_silica_high
feed_water_ph_out_of_range
main_steam_conductivity_high_unit_1
cbd_water_silica_high_unit_1
sea_water_turbidity_high
clarifier_turbidity_high
clarifier_ph_out_of_range
swro_1_product_conductivity_high
bwro_1_product_conductivity_high
ro_pressure_flow_anomaly
missing_critical_parameter
```

## Machine Learning Layer

Machine Learning berjalan setelah SOP/Recommendation Rule Engine sebagai analytical layer tambahan.

Flow target:

```text
SOP Rule Engine
  -> Recommendation Rules Engine
  -> Machine Learning Prediction
  -> AI Agent Explanation
```

Program ML pertama:

```text
water_quality_anomaly_detection
```

Sumber data awal:

```text
log_sheet_wtp
log_sheet_ro_plant
log_sheet_ro_process
```

Metode awal:

```text
Robust Z-Score
EWMA Deviation
Isolation Forest optional
```

Output disimpan di:

```text
ml_prediction_results
```

Semua hasil ML pada fase awal bersifat advisory dan wajib membutuhkan konfirmasi manusia.

Service runtime:

```text
wtp-ml-service
```

Command:

```text
python -m app.predict.run_anomaly_detection --date 2025-01-01
```

## Integration Point

Rule engine dipanggil setelah data berhasil disimpan di:

```text
POST /api/log-sheets/wtp
POST /api/log-sheets/ro-plant
POST /api/log-sheets/ro-process
POST /api/log-sheets/wwtp-ol
POST /api/log-sheets/chemical-usage
POST /api/log-sheets/coal-sieve
POST /api/log-sheets/condenser
POST /api/log-sheets/mb-running-data
POST /api/log-sheets/ro-pump-running-hours
POST /api/log-sheets/swro-uf-pressure
POST /api/log-sheets/bwro-pressure
POST /api/log-sheets/water-production
PUT /api/log-sheets/<log-name>/{id}
```

Flow:

```text
Validate request
Save logsheet row
Fetch saved row
Run rule engine
Save monitoring events
Create recommendation results for matched best practice rules
Return normal API response
```

## API Design

Semua endpoint mengikuti response standar:

```json
{
  "success": true,
  "message": "Data retrieved successfully",
  "data": [],
  "meta": null,
  "errors": null
}
```

### Monitoring Events

```text
GET /api/agent/monitoring/events
GET /api/agent/monitoring/events/latest
GET /api/agent/monitoring/events/summary
PUT /api/agent/monitoring/events/{id}/acknowledge
```

List events wajib pagination.

Query params kandidat:

```text
page
per_page
status
severity
area
parameter
date_from
date_to
is_acknowledged
```

### Reports

```text
GET /api/agent/reports
GET /api/agent/reports/latest
GET /api/agent/reports/{id}
```

List reports wajib pagination.

Query params kandidat:

```text
page
per_page
report_type
status
period_start
period_end
```

### Memories

```text
GET /api/agent/memories
```

List memories wajib pagination.

Query params kandidat:

```text
page
per_page
memory_type
memory_key
```

### Health Summary

```text
GET /api/agent/health-summary
```

Mengembalikan ringkasan untuk dashboard:

```text
total_normal
total_warning
total_critical
total_missing
total_outlier
latest_report
latest_critical_events
data_quality_status
```

### Manual AI Analysis Request

```text
POST /api/agent/analysis/run
```

Body contoh:

```json
{
  "report_type": "daily",
  "period_start": "2025-01-01",
  "period_end": "2025-01-01",
  "mode": "manual"
}
```

Endpoint ini tidak memanggil AI langsung pada request frontend. Endpoint hanya mencatat request agar diproses oleh scheduler, queue, atau orchestrator eksternal.

## Frontend UX

### 1. Realtime Status Panel

Menampilkan ringkasan:

```text
Normal
Warning
Critical
Missing Data
Outlier
```

### 2. Latest Anomalies

Tabel:

```text
Tanggal
Shift
Area
Parameter
Value
Standard
Severity
Status
Acknowledged
Action
```

Action:

- Acknowledge.
- View source data.
- Run AI Analysis for selected period.

### 3. AI Analysis Panel

Menampilkan:

- Latest AI report.
- Timestamp analisa terakhir.
- Tombol Run AI Analysis.
- Status pending/running/completed/failed.
- Info apakah data berubah sejak analisa terakhir.

### 4. Recommended Actions

Menampilkan hasil AI:

```text
Priority
Area
Issue
Recommended Action
Status
```

## Cost Control

Aturan:

- Rule engine selalu aktif.
- AI manual hanya berjalan saat user klik.
- AI scheduled maksimal per shift, per hari, atau per bulan sesuai konfigurasi.
- AI critical hanya berjalan untuk severity critical.
- AI rerun harus cek data_hash.
- Jika data belum berubah, gunakan report lama.

UX copy kandidat:

```text
Analisa terakhir masih sesuai dengan data terbaru.
```

```text
Data berubah sejak analisa terakhir. Jalankan ulang analysis?
```

## Data Hash Strategy

Gunakan hash untuk mencegah AI analysis berulang pada data yang sama.

Input hash:

```text
report_type
period_start
period_end
latest logsheet updated_at
total rows in period
latest monitoring event id
```

Jika hash sama dengan report terakhir, jangan membuat analysis baru kecuali user memilih force rerun.

## Orchestrator Strategy

Phase 2A memakai OpenAI worker tanpa MCP terlebih dahulu:

- Laravel command membaca `agent_analysis_requests` dengan status `pending`.
- Command membangun context dari monitoring events, summary logsheet, previous reports, dan memories.
- Command memanggil OpenAI Responses API.
- Hasil JSON divalidasi sebelum disimpan ke `agent_reports`.
- Request diupdate menjadi `completed` atau `failed`.

Command:

```text
php artisan agent:process-analysis-requests
```

Options:

```text
--limit=5
--id=123
--force
```

Environment variables:

```text
OPENAI_API_KEY
OPENAI_BASE_URL
OPENAI_ANALYSIS_MODEL
OPENAI_CRITICAL_MODEL
OPENAI_ANALYSIS_MAX_EVENTS
OPENAI_ANALYSIS_MAX_LOG_ROWS
OPENAI_ANALYSIS_RETRY_MAX
OPENAI_TIMEOUT
```

Phase 2B:

- Laravel menyediakan data melalui API atau MCP tools.
- Codex CLI / Codex agent berjalan sebagai orchestrator eksternal.
- Codex membaca data, monitoring events, report lama, dan memory.
- Codex menyimpan hasil analisa kembali ke Laravel.

Laravel tetap tidak menjadi host model AI.

## Security Notes

- Endpoint dashboard memakai JWT seperti endpoint lain.
- Endpoint write untuk agent/orchestrator sebaiknya memakai token khusus agent pada fase berikutnya.
- Jangan hardcode credential.
- Jangan expose raw operational data yang tidak diperlukan ke frontend.
- Audit siapa yang menjalankan manual AI analysis.

## Testing Plan

Feature tests:

```text
test_monitoring_events_requires_jwt
test_can_list_monitoring_events_with_pagination
test_can_get_monitoring_events_summary
test_can_acknowledge_monitoring_event
test_reports_requires_jwt
test_can_list_reports_with_pagination
test_can_get_latest_report
test_report_detail_returns_not_found
test_can_request_manual_ai_analysis
test_manual_ai_analysis_validates_payload
```

Unit tests:

```text
test_rule_engine_detects_compliance_violation
test_rule_engine_detects_near_limit_warning
test_rule_engine_detects_missing_value
test_rule_engine_detects_outlier_shift_change
test_rule_engine_returns_no_event_for_normal_value
test_data_hash_same_when_period_data_unchanged
test_data_hash_changes_when_monitoring_event_changes
```

## Implementation Order

1. Create migrations for monitoring events, reports, memories, and analysis requests.
2. Create helper/service classes for rule engine and monitoring summary.
3. Integrate rule engine into logsheet create/update flow.
4. Create API controller for monitoring events, reports, memories, health summary, and analysis requests.
5. Add routes under `/api/agent`.
6. Create API docs in `docs/api`.
7. Update `docs/api/all-endpoints.txt`.
8. Add feature tests.
9. Add unit tests for rule engine.
10. Run tests.
11. Run lint.
12. Start phase two for MCP/Codex orchestration.

## Definition of Done

Fitur fase pertama selesai jika:

- Realtime rule engine membuat event untuk warning, critical, missing, dan outlier.
- List endpoint memakai pagination.
- Semua response mengikuti standar API.
- Manual AI analysis request tersimpan tanpa memanggil AI langsung.
- Dashboard API bisa membaca event, summary, report, dan memory.
- Dokumentasi API tersedia.
- Unit test dan feature test tersedia.
- Semua test pass.
- Tidak ada perubahan unrelated.
