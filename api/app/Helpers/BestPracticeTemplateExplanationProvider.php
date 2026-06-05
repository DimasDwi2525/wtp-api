<?php

namespace App\Helpers;

class BestPracticeTemplateExplanationProvider
{
    public static function makePayload(object $recommendation): array
    {
        $category = (string) $recommendation->category;
        $area = self::fallback((string) ($recommendation->area ?? ''), 'area terkait');
        $parameter = self::fallback((string) ($recommendation->parameter ?? ''), 'parameter terkait');
        $priority = (string) $recommendation->priority;
        $steps = self::steps($recommendation);

        return match ($category) {
            'data_quality' => self::dataQualityPayload($recommendation, $area, $parameter, $priority, $steps),
            'compliance' => self::compliancePayload($recommendation, $area, $parameter, $priority, $steps),
            'predictive_alert' => self::predictiveAlertPayload($recommendation, $area, $parameter, $priority, $steps),
            'process_correlation' => self::processCorrelationPayload($recommendation, $area, $parameter, $priority, $steps),
            'maintenance_health' => self::maintenanceHealthPayload($recommendation, $area, $parameter, $priority, $steps),
            'process_anomaly' => self::processAnomalyPayload($recommendation, $area, $parameter, $priority, $steps),
            default => self::defaultPayload($recommendation, $area, $parameter, $priority, $steps),
        };
    }

    private static function dataQualityPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        $evidence = self::decodeJson($recommendation->evidence_json ?? null);
        $value = $evidence['value'] ?? null;
        $valueText = is_numeric($value) ? ' Nilai yang terbaca adalah '.$value.'.' : '';

        return [
            'risk_summary' => "Ada indikasi kualitas data {$parameter} di {$area} perlu divalidasi sebelum dipakai untuk keputusan proses.",
            'explanation' => "Sistem menandai rekomendasi ini sebagai prioritas {$priority} karena data terlihat tidak konsisten dengan konteks operasional atau pola historis.{$valueText} Kondisi ini lebih aman diperlakukan sebagai isu validasi data terlebih dahulu, bukan langsung sebagai dasar adjustment.",
            'suggested_action' => 'Validasi ulang sumber data dan ulangi sampling sebelum melakukan perubahan proses.',
            'operator_steps' => $steps,
            'safety_note' => 'Jangan melakukan perubahan dosis kimia atau setting proses hanya berdasarkan data yang belum tervalidasi.',
        ];
    }

    private static function compliancePayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        return [
            'risk_summary' => "Parameter {$parameter} di {$area} membutuhkan review compliance.",
            'explanation' => "Rekomendasi ini muncul dengan prioritas {$priority} karena nilai parameter terindikasi mendekati atau keluar dari batas standar yang berlaku. Fokus awal adalah memastikan nilai aktual benar, lalu membandingkan dengan batas min/max dan tren shift sebelumnya.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => 'Lakukan eskalasi jika nilai tetap di luar standar setelah sampling ulang dikonfirmasi.',
        ];
    }

    private static function predictiveAlertPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        return [
            'risk_summary' => "Tren {$parameter} di {$area} menunjukkan potensi mendekati batas kritis.",
            'explanation' => "Model predictive alert memberi prioritas {$priority} karena arah perubahan parameter perlu dipantau sebelum menjadi pelanggaran standar. Ini adalah sinyal pencegahan, sehingga tindakan terbaik adalah verifikasi tren dan persiapan review operasional.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => 'Gunakan alert ini sebagai peringatan dini, bukan instruksi otomatis untuk menaikkan atau menurunkan dosing.',
        ];
    }

    private static function processCorrelationPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        return [
            'risk_summary' => "Ada korelasi proses yang perlu direview pada {$area}.",
            'explanation' => "Process Correlation Optimizer menandai hubungan antar parameter dengan prioritas {$priority}. Artinya perubahan pada satu titik proses kemungkinan berkaitan dengan perubahan di titik lain. Operator sebaiknya membaca ini sebagai petunjuk investigasi lintas area, bukan sebagai kesimpulan tunggal.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => "Konfirmasi kondisi lapangan dan histori proses sebelum mengubah set point terkait {$parameter}.",
        ];
    }

    private static function maintenanceHealthPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        $asset = self::fallback((string) ($recommendation->asset ?? ''), 'asset terkait');

        return [
            'risk_summary' => "Kondisi health {$asset} di {$area} perlu direview.",
            'explanation' => "Predictive Maintenance & Health Model memberi prioritas {$priority} karena pola pressure, flow, atau indikator performa menunjukkan kebutuhan inspeksi. Tujuannya adalah menangkap tanda awal fouling, clogging, atau penurunan performa sebelum menjadi gangguan besar.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => 'Jadwalkan inspeksi atau cleaning berdasarkan konfirmasi supervisor/maintenance, bukan hanya dari prediksi model.',
        ];
    }

    private static function processAnomalyPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        return [
            'risk_summary' => "Terdeteksi anomali {$parameter} di {$area}.",
            'explanation' => "Anomaly detection memberi prioritas {$priority} karena nilai terbaru berbeda dari pola historis atau perubahan normal. Kondisi ini perlu dicek bersama status SOP Rule Engine agar bisa dibedakan antara perubahan proses nyata dan masalah input/instrumen.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => 'Jika anomali berulang pada shift berikutnya, eskalasikan ke chemist atau supervisor.',
        ];
    }

    private static function defaultPayload(object $recommendation, string $area, string $parameter, string $priority, array $steps): array
    {
        return [
            'risk_summary' => "Rekomendasi operasional {$parameter} di {$area} membutuhkan tindak lanjut.",
            'explanation' => "Sistem membuat rekomendasi dengan prioritas {$priority} berdasarkan rule, hasil monitoring, atau hasil model yang tersedia. Gunakan panduan ini untuk validasi awal dan eskalasi bila kondisi tetap terjadi.",
            'suggested_action' => (string) $recommendation->recommended_action,
            'operator_steps' => $steps,
            'safety_note' => 'Semua tindakan korektif tetap membutuhkan konfirmasi manusia sesuai prosedur lapangan.',
        ];
    }

    private static function steps(object $recommendation): array
    {
        $steps = self::decodeJson($recommendation->recommendation_steps_json ?? null);

        if ($steps !== []) {
            return array_values(array_filter(array_map('strval', $steps)));
        }

        return [
            'Review kondisi proses dan nilai parameter terkait.',
            'Validasi ulang data dengan sampling atau sumber input asli.',
            'Bandingkan dengan batas standar dan tren shift sebelumnya.',
            'Eskalasi ke chemist atau supervisor jika kondisi tetap berlanjut.',
        ];
    }

    private static function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function fallback(string $value, string $fallback): string
    {
        return trim($value) !== '' ? trim($value) : $fallback;
    }
}
