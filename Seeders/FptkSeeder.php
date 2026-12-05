<?php

namespace Database\Seeders\modules;

use App\Models\GeneralMaster;
use App\Models\Menu;
use App\Models\Role;
use App\Models\modules\Fptk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FptkSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // 1. Seed Menu untuk Modul FPTK (Single direct menu)
            $existingParent = Menu::where('title', 'FPTK')->first();
            if ($existingParent) {
                Menu::where('parent_id', $existingParent->id)->delete();
            }

            $fptkMenu = Menu::updateOrCreate(
                ['title' => 'FPTK'],
                [
                    'parent_id' => null,
                    'route_or_url' => 'admin.fptks.index',
                    'icon' => 'file-text',
                    'order' => 15,
                    'is_active' => true,
                ]
            );

            // Berikan hak akses menu ke role admin, manager, dan user
            $roles = Role::whereIn('slug', ['admin', 'manager', 'user'])->get();
            foreach ($roles as $role) {
                $fptkMenu->roles()->syncWithoutDetaching([$role->id]);

                $perms = $role->permissions ?? [];
                if (is_array($perms)) {
                    $newPerms = [
                        "menu_{$fptkMenu->id}_read",
                        "menu_{$fptkMenu->id}_create",
                        "menu_{$fptkMenu->id}_update",
                        "menu_{$fptkMenu->id}_delete",
                    ];
                    $role->update(['permissions' => array_values(array_unique(array_merge($perms, $newPerms)))]);
                }
            }

            // 2. Seed Master Approval MApproval jika belum ada
            $masterApproval = DB::table('m_approval')->where('trx_table', 'fptks')->first();
            $defaultUserId = \App\Models\User::whereHas('role', fn ($q) => $q->where('slug', 'admin'))->value('id') ?: (\App\Models\User::first()?->id ?? 1);

            if (! $masterApproval) {
                $mAppId = DB::table('m_approval')->insertGetId([
                    'trx_table' => 'fptks',
                    'name' => 'Alur Persetujuan FPTK',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('m_approval_d')->insert([
                    [
                        'm_approval_id' => $mAppId,
                        'user_id' => $defaultUserId,
                        'level' => 1,
                        'role_slug' => 'manager',
                        'label' => 'Section Head / SPV',
                        'can_bypass' => false,
                        'notify_email' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'm_approval_id' => $mAppId,
                        'user_id' => $defaultUserId,
                        'level' => 2,
                        'role_slug' => 'manager',
                        'label' => 'Dept Head / Manager',
                        'can_bypass' => false,
                        'notify_email' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    [
                        'm_approval_id' => $mAppId,
                        'user_id' => $defaultUserId,
                        'level' => 3,
                        'role_slug' => 'admin',
                        'label' => 'HRD / Director',
                        'can_bypass' => false,
                        'notify_email' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                ]);
            }

            // 3. Seed Sample Record sesuai Mockup Image 1
            Fptk::updateOrCreate(
                ['code' => 'FPTK-20260908-0001'],
                [
                    'requisition_number' => 'FPTK-20260908-0001',
                    'request_date' => '2026-09-08',
                    'requester_name' => 'Administrator',
                    'requester_npk' => 'ADMIN-001',
                    'department_name' => 'Production & Assembly',
                    'section_name' => 'Line 1 Assembly',
                    'cost_center' => 'CC-101 Production',
                    'requisition_objectives' => 'Replacement',
                    'replacement_reason' => 'End Of Contract',
                    'apprenticeship_period' => false,
                    'manpower_plan' => 'Planned',
                    'position' => 'Commemoro cariosus officia.',
                    'fulfillment_type' => 'Eksternal',
                    'employment_status' => 'PKWT (Kontrak)',
                    'job_level' => 'Staff',
                    'duration' => '1 Tahun',
                    'number_of_employee' => 1,
                    'fulfillment_date' => '2026-10-01',
                    'min_education' => 'D4 / S1',
                    'min_experience' => '1 - 2 Tahun',
                    'technical_skills' => ['Production Planning', 'ISO 9001', 'ERP System'],
                    'soft_skills' => ['Leadership', 'Problem Solving', 'Communication'],
                    'job_description' => 'Bertanggung jawab dalam pengelolaan lini perakitan dan pencapaian target harian produksi.',
                    'acknowledged_by' => 'Dept Head Manager',
                    'current_step' => 2,
                    'total_steps' => 3,
                    'status' => 'Waiting for Dept Head Approval',
                    'approval_workflow' => [
                        [
                            'step' => 1,
                            'label' => 'Approver 1',
                            'role' => 'Supervisor',
                            'position' => 'SECTION HEAD / SPV',
                            'name' => 'Supervisor Lini',
                            'status' => 'approved',
                            'approved_at' => '2026-09-08 14:20:00',
                            'notes' => 'Disetujui untuk penggantian karyawan kontrak berakhir.',
                        ],
                        [
                            'step' => 2,
                            'label' => 'Approver 2',
                            'role' => 'Dept Head',
                            'position' => 'DEPT HEAD / MANAGER',
                            'name' => 'Arief Budiman',
                            'status' => 'pending',
                        ],
                        [
                            'step' => 3,
                            'label' => 'Approver 3',
                            'role' => 'HRD Manager',
                            'position' => 'HRD / DIRECTOR',
                            'name' => 'HR Director',
                            'status' => 'pending',
                        ],
                    ],
                ]
            );

            // 4. Seed Master General Categories untuk Form FPTK
            $fptkGeneralMasters = [
                // Replacement Reason (Sesuai Mockup UI Image)
                ['category' => 'fptk_replacement_reason', 'value_1' => 'End Of Contract', 'value_2' => 'End Of Contract'],
                ['category' => 'fptk_replacement_reason', 'value_1' => 'Resign', 'value_2' => 'Resign'],
                ['category' => 'fptk_replacement_reason', 'value_1' => 'Not Pass Probation', 'value_2' => 'Not Pass Probation'],
                ['category' => 'fptk_replacement_reason', 'value_1' => 'Transferred', 'value_2' => 'Transferred'],

                // Fulfillment Type
                ['category' => 'fptk_fulfillment_type', 'value_1' => 'Eksternal', 'value_2' => 'Eksternal'],
                ['category' => 'fptk_fulfillment_type', 'value_1' => 'Internal', 'value_2' => 'Internal'],

                // Manpower Plan
                ['category' => 'fptk_manpower_plan', 'value_1' => 'Planned', 'value_2' => 'Planned'],
                ['category' => 'fptk_manpower_plan', 'value_1' => 'Unplanned', 'value_2' => 'Unplanned'],

                // Requisition Objectives
                ['category' => 'fptk_requisition_objective', 'value_1' => 'Replacement', 'value_2' => 'Replacement'],
                ['category' => 'fptk_requisition_objective', 'value_1' => 'New Position', 'value_2' => 'New Position'],
                ['category' => 'fptk_requisition_objective', 'value_1' => 'Additional Manpower', 'value_2' => 'Additional Manpower'],
                ['category' => 'fptk_requisition_objective', 'value_1' => 'Other', 'value_2' => 'Other'],

                // Employment Status
                ['category' => 'fptk_employment_status', 'value_1' => 'PKWT (Kontrak)', 'value_2' => 'PKWT (Kontrak)'],
                ['category' => 'fptk_employment_status', 'value_1' => 'Permanen (Tetap)', 'value_2' => 'Permanen (Tetap)'],
                ['category' => 'fptk_employment_status', 'value_1' => 'Magang', 'value_2' => 'Magang'],
                ['category' => 'fptk_employment_status', 'value_1' => 'Harian Lepas', 'value_2' => 'Harian Lepas'],

                // Job Level
                ['category' => 'fptk_job_level', 'value_1' => 'Operator', 'value_2' => 'Operator'],
                ['category' => 'fptk_job_level', 'value_1' => 'Staff', 'value_2' => 'Staff'],
                ['category' => 'fptk_job_level', 'value_1' => 'Officer', 'value_2' => 'Officer'],
                ['category' => 'fptk_job_level', 'value_1' => 'Foreman / Leader', 'value_2' => 'Foreman / Leader'],
                ['category' => 'fptk_job_level', 'value_1' => 'Supervisor', 'value_2' => 'Supervisor'],
                ['category' => 'fptk_job_level', 'value_1' => 'Section Head', 'value_2' => 'Section Head'],
                ['category' => 'fptk_job_level', 'value_1' => 'Dept Head', 'value_2' => 'Dept Head'],
                ['category' => 'fptk_job_level', 'value_1' => 'Manager', 'value_2' => 'Manager'],

                // Education Level
                ['category' => 'fptk_education_level', 'value_1' => 'SMA / SMK', 'value_2' => 'SMA / SMK'],
                ['category' => 'fptk_education_level', 'value_1' => 'D3', 'value_2' => 'D3'],
                ['category' => 'fptk_education_level', 'value_1' => 'D4 / S1', 'value_2' => 'D4 / S1'],
                ['category' => 'fptk_education_level', 'value_1' => 'S2', 'value_2' => 'S2'],

                // Experience Level
                ['category' => 'fptk_experience_level', 'value_1' => 'Fresh Graduate', 'value_2' => 'Fresh Graduate'],
                ['category' => 'fptk_experience_level', 'value_1' => '1 - 2 Tahun', 'value_2' => '1 - 2 Tahun'],
                ['category' => 'fptk_experience_level', 'value_1' => '3 - 5 Tahun', 'value_2' => '3 - 5 Tahun'],
                ['category' => 'fptk_experience_level', 'value_1' => '> 5 Tahun', 'value_2' => '> 5 Tahun'],

                // Cost Center
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-101 Production', 'value_2' => 'CC-101 Production'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-102 Quality Control & Assurance', 'value_2' => 'CC-102 Quality Control & Assurance'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-103 Engineering & Maintenance', 'value_2' => 'CC-103 Engineering & Maintenance'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-104 Supply Chain & Warehouse', 'value_2' => 'CC-104 Supply Chain & Warehouse'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-105 HRGA & EHS', 'value_2' => 'CC-105 HRGA & EHS'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-106 Finance & Accounting', 'value_2' => 'CC-106 Finance & Accounting'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-107 Sales & Marketing', 'value_2' => 'CC-107 Sales & Marketing'],
                ['category' => 'fptk_cost_center', 'value_1' => 'CC-108 Information Technology', 'value_2' => 'CC-108 Information Technology'],
            ];

            foreach ($fptkGeneralMasters as $gm) {
                GeneralMaster::updateOrCreate(
                    ['category' => $gm['category'], 'value_1' => $gm['value_1']],
                    ['value_2' => $gm['value_2'], 'is_active' => true]
                );
            }

            // Migrasi record lama dari 'Kontrak Berakhir (Evaluasi)' ke 'End Of Contract' jika ada
            Fptk::where('replacement_reason', 'Kontrak Berakhir (Evaluasi)')->update(['replacement_reason' => 'End Of Contract']);
        });
    }
}
