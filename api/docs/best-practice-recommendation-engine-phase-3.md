# Best Practice Recommendation Engine - Phase 3

## Tujuan

Phase 3 menambahkan explanation layer untuk mengubah rekomendasi best practice menjadi penjelasan operasional yang mudah dipahami operator.

Default implementation menggunakan Template Explanation Provider agar tidak membutuhkan token OpenAI. AI Agent tetap disiapkan sebagai fitur lanjutan dan hanya aktif jika `BEST_PRACTICE_AI_AGENT_ENABLED=true`.

## Flow

```text
best_practice_recommendations
  -> Template Explanation Provider
  -> completed explanation
  -> dashboard operator
```

Flow AI Agent nanti:

```text
AI Agent enabled
  -> POST /api/best-practice-recommendations/{id}/ai-explanations/run
  -> best_practice_ai_explanations pending
  -> artisan command process OpenAI
  -> completed AI explanation
```

## Tabel

```text
best_practice_ai_explanations
```

Field utama:

```text
recommendation_id
status
model
language
audience
risk_summary
explanation
suggested_action
operator_steps_json
source_context_json
ai_response_json
error_message
generated_at
created_at
updated_at
```

Status:

```text
pending
running
completed
failed
```

## Endpoint

```text
GET /api/best-practice-recommendations/{id}/ai-explanations
POST /api/best-practice-recommendations/{id}/ai-explanations/run
```

Endpoint POST tidak langsung memanggil OpenAI. Endpoint hanya membuat row `pending` agar cost tetap terkontrol.

Secara default endpoint POST nonaktif karena `BEST_PRACTICE_AI_AGENT_ENABLED=false`. Frontend tidak perlu menampilkan tombol AI Analysis sebelum flag ini aktif.

## Template Provider

Template guidance otomatis dibuat saat command berikut menghasilkan recommendation:

```powershell
php artisan best-practice:generate-recommendations
```

Config:

```text
BEST_PRACTICE_TEMPLATE_EXPLANATION_ENABLED=true
BEST_PRACTICE_TEMPLATE_MODEL=template-provider-v1
BEST_PRACTICE_AI_AGENT_ENABLED=false
```

## Command

```powershell
php artisan best-practice:process-ai-explanations
```

Options:

```text
--limit=10
--id=123
--force
```

## Helper

```text
BestPracticeAiExplanationContextBuilder
BestPracticeAiExplanationPromptBuilder
BestPracticeAiExplanationResultValidator
BestPracticeAiExplanationSaver
BestPracticeTemplateExplanationProvider
BestPracticeTemplateExplanationRunner
```

## Prompt Safety

Prompt selalu meminta AI:

```text
Do not recommend automatic dosing or equipment adjustment without human confirmation.
```

AI output wajib memiliki:

```text
risk_summary
explanation
suggested_action
operator_steps
safety_note
```

## Expected AI Output

```json
{
  "risk_summary": "Nilai pH WWTP INLET terdeteksi tidak wajar dan perlu validasi ulang.",
  "explanation": "Nilai pH 0.0 hampir tidak mungkin menjadi kondisi aktual proses.",
  "suggested_action": "Ulangi sampling dan cek pH meter sebelum adjustment proses.",
  "operator_steps": [
    "Cek nilai asli pada form atau PDF.",
    "Ulangi sampling pH.",
    "Cek kalibrasi pH meter.",
    "Bandingkan dengan shift sebelum dan sesudah."
  ],
  "safety_note": "Jangan lakukan perubahan dosing sebelum hasil sampling dikonfirmasi."
}
```

## Cost Control

Sebelum AI Agent aktif, frontend cukup membaca explanation completed dari Template Provider:

```text
GET /api/best-practice-recommendations/{id}/ai-explanations
```

Saat AI Agent aktif, frontend boleh membuat pending request:

```text
POST /api/best-practice-recommendations/{id}/ai-explanations/run
```

AI hanya dipanggil saat command dijalankan:

```text
php artisan best-practice:process-ai-explanations
```

Jika AI explanation sudah ada, endpoint tidak membuat request baru kecuali `force=true`.

## Batasan Phase 3

- Belum ada scheduler otomatis.
- Belum ada retry count khusus.
- Masih memakai `OPENAI_ANALYSIS_MODEL`.
- Belum membuat aggregate AI explanation untuk banyak rekomendasi sekaligus.

## Definition of Done

Phase 3 selesai jika:

```text
AI explanation request bisa dibuat
command bisa memproses pending row
output AI tervalidasi schema
hasil tersimpan
endpoint list explanation tersedia
tests pass
lint pass
```
