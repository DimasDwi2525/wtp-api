# Best Practice Recommendation Engine - Phase 1

## Tujuan

Best Practice Recommendation Engine Phase 1 menyatukan sinyal teknis dari rule engine, recommendation rules, dan machine learning menjadi rekomendasi operasional yang lebih konsisten.

Engine ini belum menjadi AI Agent. Engine membuat struktur rekomendasi deterministic yang nanti bisa dibaca AI Agent untuk membuat narasi operator.

## Flow

```text
agent_monitoring_events
recommendation_results
ml_prediction_results
  -> Best Practice Recommendation Engine
  -> best_practice_recommendations
  -> AI Agent Explanation
  -> Dashboard Operator
```

## Tabel Output

```text
best_practice_recommendations
```

Field utama:

```text
source_type
source_id
recommendation_key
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
ai_context_json
status
requires_human_confirmation
generated_by
acknowledged_by
acknowledged_at
resolved_by
resolved_at
created_at
updated_at
```

## Source Input

### Monitoring Events

Tabel:

```text
agent_monitoring_events
```

Mapping:

```text
status missing/outlier -> data_quality
status lain -> compliance
```

### Recommendation Results

Tabel:

```text
recommendation_results
```

Mapping:

```text
category = best_practice
```

### ML Prediction Results

Tabel:

```text
ml_prediction_results
```

Mapping:

```text
prediction_type anomaly_detection -> process_anomaly atau data_quality
prediction_type predictive_alert -> predictive_alert
prediction_type process_correlation_optimizer -> process_correlation
prediction_type predictive_maintenance_health -> maintenance_health
```

Anomaly detection menjadi `data_quality` jika:

```text
value = 0.0
parameter in ph, cond, turbidity
```

## Priority Mapping

```text
critical -> critical
high -> high
medium -> medium
lainnya -> low
```

## Deduplication

Engine memakai:

```text
recommendation_key
```

Key dibuat dari:

```text
source_type
source_id
category
area
asset
parameter
```

Jika command dijalankan ulang tanpa `--force`, rekomendasi yang sama tidak dibuat ulang.

## Command

```powershell
php artisan best-practice:generate-recommendations
```

Options:

```text
--date=YYYY-MM-DD
--source=all
--source=monitoring
--source=recommendation
--source=ml
--force
```

Contoh:

```powershell
php artisan best-practice:generate-recommendations --source=ml
```

```powershell
php artisan best-practice:generate-recommendations --date=2026-05-27 --source=all
```

## Helper

```text
app/Helpers/BestPracticeRecommendationMapper.php
app/Helpers/BestPracticeRecommendationDeduplicator.php
app/Helpers/BestPracticeRecommendationEngine.php
```

Tanggung jawab:

```text
BestPracticeRecommendationMapper
Mapping source data menjadi payload rekomendasi.

BestPracticeRecommendationDeduplicator
Mencegah duplicate recommendation berdasarkan recommendation_key.

BestPracticeRecommendationEngine
Orchestration utama untuk mengambil source data dan menyimpan rekomendasi.
```

## AI Context

Setiap rekomendasi memiliki:

```text
ai_context_json
```

Isi utama:

```text
source_type
category
issue
evidence_summary
operator_language_goal
safety_instruction
```

Safety instruction:

```text
Do not recommend automatic dosing or equipment adjustment without human confirmation.
```

## Contoh Output

```json
{
  "source_type": "ml_prediction",
  "category": "data_quality",
  "priority": "high",
  "area": "WWTP INLET",
  "asset": "PROC05",
  "parameter": "ph",
  "issue": "PH data quality detected at WWTP INLET",
  "reason": "Latest value is anomalous based on robust_z_score.",
  "recommended_action": "Review condition before operational adjustment.",
  "recommendation_steps_json": [
    "Repeat sampling.",
    "Verify instrument."
  ],
  "requires_human_confirmation": true
}
```

## Batasan Phase 1

- Belum ada endpoint API dashboard.
- Belum ada UI.
- Belum ada AI Agent narasi otomatis.
- Deduplication masih source-based, belum menggabungkan beberapa source berbeda menjadi satu issue gabungan.

## Fase Berikutnya

Phase 2:

```text
GET /api/best-practice-recommendations
GET /api/best-practice-recommendations/latest
GET /api/best-practice-recommendations/summary
GET /api/best-practice-recommendations/{id}
PUT /api/best-practice-recommendations/{id}/acknowledge
PUT /api/best-practice-recommendations/{id}/resolve
PUT /api/best-practice-recommendations/{id}/dismiss
```

Phase 3:

```text
AI Agent reads best_practice_recommendations.ai_context_json
AI Agent generates operator-friendly explanation
```
