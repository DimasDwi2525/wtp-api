# Best Practice Template Explanation Provider

## Tujuan

Template Explanation Provider membuat penjelasan operasional otomatis dari `best_practice_recommendations` tanpa memanggil OpenAI atau AI Agent.

Provider ini dipakai sebagai default action guidance untuk operator. Tombol **AI Analysis** tetap disiapkan untuk fase berikutnya ketika AI Agent benar-benar aktif.

## Flow

```text
ML / Rule Engine / Monitoring
  -> best_practice:generate-recommendations
  -> best_practice_recommendations
  -> Template Explanation Provider
  -> best_practice_ai_explanations completed
  -> Dashboard menampilkan action guidance
```

## Config

```env
BEST_PRACTICE_TEMPLATE_EXPLANATION_ENABLED=true
BEST_PRACTICE_TEMPLATE_MODEL=template-provider-v1
BEST_PRACTICE_AI_AGENT_ENABLED=false
```

`BEST_PRACTICE_TEMPLATE_EXPLANATION_ENABLED`
Mengaktifkan pembuatan explanation otomatis saat recommendation dibuat.

`BEST_PRACTICE_TEMPLATE_MODEL`
Nama provider yang disimpan pada kolom `model`.

`BEST_PRACTICE_AI_AGENT_ENABLED`
Mengaktifkan endpoint manual AI Agent. Default `false`, sehingga tombol AI Analysis belum perlu ditampilkan.

## Trigger

Template guidance dibuat otomatis saat command berikut membuat recommendation:

```powershell
php artisan best-practice:generate-recommendations
```

Tidak perlu klik tombol AI Analysis untuk template provider.

## Output

Output disimpan di tabel `best_practice_ai_explanations` dengan status `completed`.

Field utama:

```text
risk_summary
explanation
suggested_action
operator_steps_json
source_context_json
ai_response_json
```

`ai_response_json.provider` akan bernilai:

```text
template
```

## Category Template

`data_quality`
Digunakan untuk nilai input yang mencurigakan, misalnya pH 0, conductivity 0, turbidity 0, atau data manual yang perlu validasi.

`compliance`
Digunakan untuk nilai yang mendekati atau keluar dari batas standar SOP.

`predictive_alert`
Digunakan untuk parameter yang diprediksi mendekati batas kritis.

`process_anomaly`
Digunakan untuk hasil anomaly detection yang tidak selalu berarti pelanggaran standar, tetapi berbeda dari pola historis.

`process_correlation`
Digunakan untuk insight hubungan antar parameter atau antar area proses.

`maintenance_health`
Digunakan untuk health review SWRO/BWRO/UF berdasarkan pressure, flow, atau indikator performa.

`best_practice`
Digunakan untuk rekomendasi umum dari SOP Rule Engine atau Recommendation Rule Engine.

## UX Contract

Sebelum AI Agent aktif:

```text
Dashboard menampilkan View Action Guidance / View Recommendation.
Tombol AI Analysis tidak ditampilkan.
```

Saat AI Agent aktif:

```text
BEST_PRACTICE_AI_AGENT_ENABLED=true
Frontend boleh menampilkan tombol AI Analysis.
POST /api/best-practice-recommendations/{id}/ai-explanations/run dapat dipakai.
```

## Safety

Template selalu memakai prinsip:

```text
Tidak ada rekomendasi dosing otomatis.
Tidak ada perubahan setting proses otomatis.
Semua action kritis membutuhkan konfirmasi operator, chemist, supervisor, atau maintenance.
```
