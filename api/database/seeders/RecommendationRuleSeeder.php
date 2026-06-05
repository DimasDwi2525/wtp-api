<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RecommendationRuleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->rules() as $rule) {
            DB::table('recommendation_rules')->updateOrInsert(
                ['rule_key' => $rule['rule_key']],
                array_merge($rule, [
                    'recommendation_steps' => json_encode($rule['recommendation_steps']),
                    'requires_human_confirmation' => true,
                    'source_type' => 'best_practice',
                    'recommendation_type' => 'review_action',
                    'status' => 'draft',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
            );
        }
    }

    private function rules(): array
    {
        return [
            [
                'rule_key' => 'dm_water_ph_out_of_range',
                'title' => 'DM water pH out of range review',
                'area' => 'DM WATER (MIXED BED OUTLET)',
                'parameter' => 'ph',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang untuk konfirmasi nilai pH.',
                    'Cek kalibrasi pH meter atau instrument DM water terkait.',
                    'Review kondisi mixed bed outlet bersama operator atau chemist.',
                    'Bandingkan perubahan nilai antar shift sebelum mengambil tindakan operasi.',
                ],
            ],
            [
                'rule_key' => 'dm_water_conductivity_high',
                'title' => 'DM water conductivity high review',
                'area' => 'DM WATER (MIXED BED OUTLET)',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang untuk memastikan kenaikan conductivity.',
                    'Cek performa mixed bed outlet dan kualitas air sebelum mixed bed.',
                    'Review indikasi resin exhaustion atau kebutuhan regenerasi.',
                    'Eskalasi ke supervisor jika kenaikan berlanjut pada shift berikutnya.',
                ],
            ],
            [
                'rule_key' => 'ro_process_conductivity_increasing',
                'title' => 'RO process conductivity increasing trend review',
                'area' => null,
                'parameter' => 'cond',
                'condition_type' => 'outlier',
                'severity' => 'medium',
                'recommendation_steps' => [
                    'Bandingkan nilai conductivity dengan shift sebelumnya.',
                    'Cek apakah perubahan terjadi bersamaan dengan turbidity, pressure, atau flow.',
                    'Monitoring ulang pada shift berikutnya untuk memastikan trend.',
                    'Siapkan review proses jika kenaikan terus berlanjut.',
                ],
            ],
            [
                'rule_key' => 'dm_water_silica_high',
                'title' => 'DM water silica high review',
                'area' => 'DM WATER (MIXED BED OUTLET)',
                'parameter' => 'sio2',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang untuk konfirmasi silica.',
                    'Cek performa mixed bed atau DM water outlet.',
                    'Review jadwal regenerasi resin.',
                    'Eskalasi ke chemist atau supervisor jika nilai tetap tinggi.',
                ],
            ],
            [
                'rule_key' => 'clarifier_turbidity_high',
                'title' => 'Clarifier outlet turbidity high review',
                'area' => 'Clarifier (Outlet)',
                'parameter' => 'turbidity',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang untuk validasi turbidity.',
                    'Cek kondisi pretreatment, clarifier, atau filter.',
                    'Review dosing koagulan/flokulan seperti PAC atau polymer.',
                    'Bandingkan turbidity inlet dan outlet untuk menentukan area masalah.',
                ],
            ],
            [
                'rule_key' => 'ro_pressure_flow_anomaly',
                'title' => 'RO pressure and flow anomaly review',
                'area' => null,
                'parameter' => 'prod_flow',
                'condition_type' => 'outlier',
                'severity' => 'medium',
                'recommendation_steps' => [
                    'Cek product flow dan pressure trend pada RO terkait.',
                    'Review differential pressure untuk indikasi fouling awal.',
                    'Validasi flow meter dan pressure indicator.',
                    'Review jadwal cleaning jika trend penurunan berlanjut.',
                ],
            ],
            [
                'rule_key' => 'missing_critical_parameter',
                'title' => 'Missing critical parameter review',
                'area' => null,
                'parameter' => null,
                'condition_type' => 'missing',
                'severity' => 'medium',
                'recommendation_steps' => [
                    'Lengkapi data logsheet yang kosong sebelum analisa proses dilakukan.',
                    'Konfirmasi ke operator shift terkait jika data belum tercatat.',
                    'Jangan mengambil keputusan proses hanya dari data yang belum lengkap.',
                    'Tandai data quality issue sampai nilai sudah diverifikasi.',
                ],
            ],
            [
                'rule_key' => 'feed_water_ph_out_of_range',
                'title' => 'Feed water pH out of range review',
                'area' => 'FEED WATER',
                'parameter' => 'ph',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang feed water untuk konfirmasi pH.',
                    'Cek chemical treatment yang memengaruhi pH feed water.',
                    'Review data conductivity, silica, dan alkalinity pada shift yang sama.',
                    'Eskalasi ke chemist atau supervisor karena feed water terkait risiko boiler.',
                ],
            ],
            [
                'rule_key' => 'main_steam_conductivity_high_unit_1',
                'title' => 'Main steam Unit #1 conductivity high review',
                'area' => 'MAIN STEAM UNIT #1',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan konfirmasi ulang data main steam Unit #1.',
                    'Bandingkan dengan feed water dan boiler water Unit #1.',
                    'Review potensi carryover atau kontaminasi steam bersama supervisor.',
                    'Jangan ambil keputusan operasi tanpa validasi chemist/supervisor.',
                ],
            ],
            [
                'rule_key' => 'main_steam_conductivity_high_unit_2',
                'title' => 'Main steam Unit #2 conductivity high review',
                'area' => 'MAIN STEAM UNIT #2',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan konfirmasi ulang data main steam Unit #2.',
                    'Bandingkan dengan feed water dan boiler water Unit #2.',
                    'Review potensi carryover atau kontaminasi steam bersama supervisor.',
                    'Jangan ambil keputusan operasi tanpa validasi chemist/supervisor.',
                ],
            ],
            [
                'rule_key' => 'cbd_water_silica_high_unit_1',
                'title' => 'CBD water Unit #1 silica high review',
                'area' => 'CBD WATER UNIT #1',
                'parameter' => 'sio2',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang silica CBD water Unit #1.',
                    'Review blowdown dan kualitas feed water Unit #1.',
                    'Cek tren phosphate, conductivity, dan TDS pada shift yang sama.',
                    'Eskalasi ke chemist/supervisor karena terkait risiko boiler scaling/carryover.',
                ],
            ],
            [
                'rule_key' => 'cbd_water_silica_high_unit_2',
                'title' => 'CBD water Unit #2 silica high review',
                'area' => 'CBD WATER UNIT #2',
                'parameter' => 'sio2',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang silica CBD water Unit #2.',
                    'Review blowdown dan kualitas feed water Unit #2.',
                    'Cek tren phosphate, conductivity, dan TDS pada shift yang sama.',
                    'Eskalasi ke chemist/supervisor karena terkait risiko boiler scaling/carryover.',
                ],
            ],
            [
                'rule_key' => 'sea_water_turbidity_high',
                'title' => 'Sea water turbidity high review',
                'area' => 'Sea Water (Before Clarifier)',
                'parameter' => 'turbidity',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang sea water sebelum clarifier.',
                    'Cek kondisi intake dan kualitas air baku.',
                    'Review dosing PAC/polymer sebagai best practice awal, bukan instruksi otomatis.',
                    'Bandingkan dengan turbidity Clarifier Outlet untuk melihat efektivitas pretreatment.',
                ],
            ],
            [
                'rule_key' => 'clarifier_ph_out_of_range',
                'title' => 'Clarifier outlet pH out of range review',
                'area' => 'Clarifier (Outlet)',
                'parameter' => 'ph',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Lakukan sampling ulang outlet clarifier.',
                    'Cek stabilitas pH air baku dan outlet clarifier antar shift.',
                    'Review dosing chemical pretreatment bersama operator atau chemist.',
                    'Bandingkan dengan conductivity dan turbidity pada shift yang sama.',
                ],
            ],
            [
                'rule_key' => 'swro_1_product_conductivity_high',
                'title' => 'SWRO #1 product conductivity high review',
                'area' => 'SW RO # 1 (Fresh Tank)',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang conductivity SWRO product.',
                    'Bandingkan feed dan product conductivity.',
                    'Review pressure, reject flow, dan permeate flow untuk indikasi penurunan membrane.',
                    'Siapkan review cleaning jika trend memburuk.',
                ],
            ],
            [
                'rule_key' => 'swro_2_product_conductivity_high',
                'title' => 'SWRO #2 product conductivity high review',
                'area' => 'SW RO # 2 (Fresh Tank)',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang conductivity SWRO #2 product.',
                    'Bandingkan feed dan product conductivity.',
                    'Review pressure, reject flow, dan permeate flow untuk indikasi penurunan membrane.',
                    'Siapkan review cleaning jika trend memburuk.',
                ],
            ],
            [
                'rule_key' => 'bwro_1_product_conductivity_high',
                'title' => 'BWRO #1 product conductivity high review',
                'area' => 'BW RO # 1 (Before MB)',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang conductivity BWRO product.',
                    'Bandingkan dengan SWRO upstream dan mixed bed outlet.',
                    'Review pressure, reject flow, dan permeate flow untuk indikasi penurunan membrane.',
                    'Eskalasi jika kualitas sebelum mixed bed mulai memburuk.',
                ],
            ],
            [
                'rule_key' => 'bwro_2_product_conductivity_high',
                'title' => 'BWRO #2 product conductivity high review',
                'area' => 'BW RO # 2(Before MB)',
                'parameter' => 'cond',
                'condition_type' => 'critical',
                'severity' => 'high',
                'recommendation_steps' => [
                    'Konfirmasi ulang conductivity BWRO #2 product.',
                    'Bandingkan dengan SWRO upstream dan mixed bed outlet.',
                    'Review pressure, reject flow, dan permeate flow untuk indikasi penurunan membrane.',
                    'Eskalasi jika kualitas sebelum mixed bed mulai memburuk.',
                ],
            ],
        ];
    }
}
