<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import ModalPopUp from '@/Components/Core/ModalPopUp.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, computed, watch, onMounted } from 'vue';
import axios from 'axios';

const props = defineProps({
    item: Object,
    isReadOnly: {
        type: Boolean,
        default: false,
    },
    requesterData: Object,
    prefill: Object,
    workflowApprovers: Array,
    acknowledgedBy: String,
    options: Object,
});

const isEditing = computed(() => Boolean(props.item?.id));
const isShowOnly = computed(() => Boolean(props.isReadOnly));

const initialData = props.item || {};
const prefillData = props.prefill || {};

// Normalisasi opsi select sesuai Gambar 2 & 3
const rawManpowerPlan = initialData.manpower_plan || prefillData.manpower_plan || 'Planned';
const normalizedManpowerPlan = String(rawManpowerPlan).toLowerCase().includes('unplan') ? 'Unplanned' : 'Planned';

const rawFulfillmentType = initialData.fulfillment_type || prefillData.fulfillment_type || 'Eksternal';
const normalizedFulfillmentType = String(rawFulfillmentType).toLowerCase().includes('inter') ? 'Internal' : 'Eksternal';

function getDeptHeadApprover(workflowList) {
    if (!Array.isArray(workflowList) || workflowList.length === 0) return null;
    return workflowList.find(a => 
        (a.role && /dept|manager|head/i.test(a.role)) || 
        (a.position && /dept|manager|head/i.test(a.position)) || 
        (a.label && /dept|manager|head/i.test(a.label)) ||
        a.step === 2
    ) || workflowList[1] || workflowList[0];
}

const defaultDeptHead = getDeptHeadApprover(initialData.approval_workflow || props.workflowApprovers || []);
const defaultAck = initialData.acknowledged_by || defaultDeptHead?.name || props.acknowledgedBy || 'Department Head (Manager)';

const rawReplacementReason = initialData.replacement_reason || prefillData.replacement_reason;
const normalizedReplacementReason = rawReplacementReason === 'Kontrak Berakhir (Evaluasi)'
    ? 'End Of Contract'
    : (rawReplacementReason || (prefillData.requisition_objectives === 'Replacement' ? 'End Of Contract' : ''));

const form = useForm({
    action: 'submit',
    // Section 4. Detail Requisition
    cost_center: initialData.cost_center || prefillData.cost_center || 'CC-101 Production',
    requisition_objectives: initialData.requisition_objectives || prefillData.requisition_objectives || 'Replacement',
    replacement_reason: normalizedReplacementReason,
    replaced_employee_id: initialData.replaced_employee_id || prefillData.replaced_employee_id || '',
    evaluation_id: initialData.evaluation_id || prefillData.evaluation_id || null,
    apprenticeship_period: initialData.apprenticeship_period ?? (prefillData.apprenticeship_period ?? false),
    manpower_plan: normalizedManpowerPlan,

    // Section 1. Data Requester
    department_id: initialData.department_id || props.requesterData?.department_id || null,
    department_name: initialData.department_name || props.requesterData?.department_name || '',
    section_name: initialData.section_name || props.requesterData?.section_name || '',

    // Section 2. Requirement
    position: initialData.position || prefillData.position || '',
    fulfillment_type: normalizedFulfillmentType,
    employment_status: initialData.employment_status || prefillData.employment_status || 'PKWT (Kontrak)',
    job_level: initialData.job_level || prefillData.job_level || 'Staff',
    duration: initialData.duration || prefillData.duration || '1 Tahun',
    number_of_employee: initialData.number_of_employee || prefillData.number_of_employee || 1,
    fulfillment_date: initialData.fulfillment_date || prefillData.fulfillment_date || '',

    // Section 3. Man Specification & Job Specification
    min_education: initialData.min_education || prefillData.min_education || 'D4 / S1',
    min_experience: initialData.min_experience || prefillData.min_experience || '1 - 2 Tahun',
    technical_skills: Array.isArray(initialData.technical_skills) ? [...initialData.technical_skills] : (Array.isArray(prefillData.technical_skills) ? [...prefillData.technical_skills] : []),
    soft_skills: Array.isArray(initialData.soft_skills) ? [...initialData.soft_skills] : (Array.isArray(prefillData.soft_skills) ? [...prefillData.soft_skills] : []),
    job_description: initialData.job_description || prefillData.job_description || '',

    // Section 5. Acknowledge & Workflow
    acknowledged_by: defaultAck,
    approval_workflow: initialData.approval_workflow || props.workflowApprovers || [],
});

// Dynamic skills input state
const newTechnicalSkill = ref('');
const newSoftSkill = ref('');

function addTechnicalSkill() {
    const val = newTechnicalSkill.value.trim();
    if (val && !form.technical_skills.includes(val)) {
        form.technical_skills.push(val);
        newTechnicalSkill.value = '';
    }
}

function removeTechnicalSkill(index) {
    if (isShowOnly.value) return;
    form.technical_skills.splice(index, 1);
}

function addSoftSkill() {
    const val = newSoftSkill.value.trim();
    if (val && !form.soft_skills.includes(val)) {
        form.soft_skills.push(val);
        newSoftSkill.value = '';
    }
}

function removeSoftSkill(index) {
    if (isShowOnly.value) return;
    form.soft_skills.splice(index, 1);
}

// Live Workflow Hierarchy from Dakar AVI
const liveWorkflow = ref(form.approval_workflow || []);
const isLoadingWorkflow = ref(false);

function syncAcknowledgedBy() {
    const appr = getDeptHeadApprover(liveWorkflow.value);
    if (appr?.name) {
        form.acknowledged_by = appr.name;
    } else {
        form.acknowledged_by = 'Department Head (Manager)';
    }
}

async function refreshWorkflow() {
    if (isEditing.value && form.status !== 'draft' && form.status !== 'Belum Diproses') return;
    try {
        isLoadingWorkflow.value = true;
        const res = await axios.get(route('admin.fptks.api.workflow-approvers'), {
            params: {
                department_id: form.department_id,
                department_name: form.department_name,
                npk: form.replaced_employee_npk || null,
            },
        });
        if (res.data?.approvers && res.data.approvers.length > 0) {
            liveWorkflow.value = res.data.approvers;
            form.approval_workflow = res.data.approvers;
            syncAcknowledgedBy();
        }
    } catch (e) {
        // Fallback
    } finally {
        isLoadingWorkflow.value = false;
    }
}

onMounted(() => {
    if (!form.acknowledged_by || form.acknowledged_by === 'Manager') {
        syncAcknowledgedBy();
    }
    // Jika sedang dalam status belum diproses atau draft, selalu sinkronkan alur approver terbaru dari Awork
    if (!isEditing.value || form.status === 'Belum Diproses' || form.status === 'draft') {
        refreshWorkflow();
    }
});

watch(
    () => form.department_id,
    (newVal) => {
        if (newVal) {
            refreshWorkflow();
        }
    }
);

// Level approval aktif saat ini
const currentLevel = computed(() => {
    if (!props.item?.id || props.item?.status === 'draft' || props.item?.status === 'Belum Diproses') {
        return 0;
    }
    if (props.item?.status === 'approved') {
        return 99;
    }
    if (props.item?.status === 'rejected') {
        return -1;
    }
    return Number(props.item?.current_step || 1);
});

// Auto-fill when Name Of Employee Out is selected
const isLoadingEmployeeInfo = ref(false);
async function onEmployeeOutSelected(empId) {
    if (!empId) {
        form.evaluation_id = null;
        return;
    }

    try {
        isLoadingEmployeeInfo.value = true;
        const res = await axios.get(route('admin.fptks.api.employee-info', empId));
        const emp = res.data;
        if (emp) {
            if (emp.position && !form.position) {
                form.position = emp.position;
            }
            if (emp.has_evaluation) {
                form.replacement_reason = 'End Of Contract';
                form.evaluation_id = emp.evaluation_id;
            }
            if (emp.department_id) {
                form.department_id = emp.department_id;
                form.department_name = emp.department_name;
            }
            refreshWorkflow();
        }
    } catch (e) {
        // Ignore
    } finally {
        isLoadingEmployeeInfo.value = false;
    }
}

// Watch changes to requisition objectives
watch(
    () => form.requisition_objectives,
    (val) => {
        if (val !== 'Replacement') {
            form.replacement_reason = '';
            form.replaced_employee_id = null;
            form.evaluation_id = null;
        } else if (!form.replacement_reason) {
            form.replacement_reason = 'End Of Contract';
        }
    }
);

// Submit handler
function submitForm(actionType = 'submit') {
    if (isShowOnly.value) return;
    form.action = actionType;

    if (isEditing.value) {
        form.put(route('admin.fptks.update', props.item.id));
    } else {
        form.post(route('admin.fptks.store'));
    }
}

// Modal Approve & Reject (untuk reviewer)
const showApproveModal = ref(false);
const showRejectModal = ref(false);
const approveNotes = ref('');
const rejectReason = ref('');

function executeApprove() {
    router.post(route('admin.fptks.approve', props.item.id), {
        notes: approveNotes.value,
    }, {
        onSuccess: () => {
            showApproveModal.value = false;
            approveNotes.value = '';
        },
    });
}

function executeReject() {
    if (!rejectReason.value) return;
    router.post(route('admin.fptks.reject', props.item.id), {
        reason: rejectReason.value,
    }, {
        onSuccess: () => {
            showRejectModal.value = false;
            rejectReason.value = '';
        },
    });
}
</script>

<template>
    <Head :title="isEditing ? `Edit FPTK: ${item?.code}` : 'Create New FPTK'" />

    <AuthenticatedLayout>
        <template #header-title>
            <div class="flex items-center gap-2">
                <Link
                    :href="route('admin.fptks.index')"
                    class="text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white flex items-center gap-1 font-medium"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back
                </Link>
                <span class="text-slate-300 dark:text-slate-700">/</span>
                <span class="text-xs font-bold text-slate-900 dark:text-white">
                    {{ isEditing ? `Edit FPTK (${item?.code})` : 'Create New FPTK' }}
                </span>
            </div>
        </template>

        <div class="w-full space-y-6 pb-12">
            <!-- Top title bar -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('admin.fptks.index')"
                        class="p-2 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                        title="Kembali ke Daftar FPTK"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </Link>
                    <div>
                        <h2 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">
                            {{ isShowOnly ? `Detail FPTK: ${item?.requisition_number || item?.code}` : (isEditing ? `Edit FPTK: ${item?.code}` : 'Create New FPTK') }}
                        </h2>
                        <p class="text-2xs text-slate-500 dark:text-slate-400">
                            Formulir pengajuan permintaan penambahan atau penggantian tenaga kerja
                        </p>
                    </div>
                </div>

                <!-- Review / Approval Buttons jika mode review -->
                <div v-if="isShowOnly && item && item.status !== 'approved' && item.status !== 'rejected'" class="flex items-center gap-2">
                    <button
                        type="button"
                        class="px-3.5 py-2 bg-danger hover:opacity-90 text-white rounded-xl text-xs font-bold shadow-xs transition-opacity"
                        @click="showRejectModal = true"
                    >
                        Tolak FPTK
                    </button>
                    <button
                        type="button"
                        class="px-3.5 py-2 bg-success hover:opacity-90 text-white rounded-xl text-xs font-bold shadow-xs transition-opacity"
                        @click="showApproveModal = true"
                    >
                        Setujui FPTK
                    </button>
                </div>
            </div>

            <!-- Card Formulir Lengkap (Struktur Nomor Sesuai Mockup: 4, 1, 2, 3, 5) -->
            <div class="bg-white dark:bg-[#1E293B] border border-slate-200 dark:border-slate-800 rounded-xl shadow-xs divide-y divide-slate-100 dark:divide-slate-800/80">
                <!-- Detail Requisition -->
                <div class="p-6 space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800/80 pb-3">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Detail Requisition</h3>
                        <p class="text-2xs text-slate-400">Informasi klasifikasi biaya dan tujuan pengajuan permintaan</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Employee Cost Center -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Employee Cost Center <span class="text-rose-500">*</span>
                            </label>
                            <SearchableSelect
                                v-model="form.cost_center"
                                :options="options.costCenters"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Cost Center"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Requisition Objectives -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Requisition Objectives <span class="text-rose-500">*</span>
                            </label>
                            <SearchableSelect
                                v-model="form.requisition_objectives"
                                :options="options.requisitionObjectives"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Objective"
                                :disabled="isShowOnly"
                            />
                        </div>
                    </div>

                    <!-- Kolom Dinamis jika Requisition Objectives == Replacement (Sesuai Image 2) -->
                    <div
                        v-if="form.requisition_objectives === 'Replacement'"
                        class="p-4 bg-slate-50/80 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700/80 rounded-lg space-y-4"
                    >
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <!-- Replacement Reason -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                    Replacement Reason <span class="text-rose-500">*</span>
                                </label>
                                <SearchableSelect
                                    v-model="form.replacement_reason"
                                    :options="options.replacementReasons"
                                    value-key="value"
                                    label-key="label"
                                    placeholder="Select Reason"
                                    :disabled="isShowOnly"
                                />
                            </div>

                            <!-- Name Of Employee Out -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                    Name Of Employee Out <span class="text-rose-500">*</span>
                                    <span v-if="form.evaluation_id" class="ml-1 text-2xs text-amber-600 dark:text-amber-400 font-bold">
                                        (Terkait Hasil Evaluasi)
                                    </span>
                                </label>
                                <SearchableSelect
                                    v-model="form.replaced_employee_id"
                                    :options="options.employees"
                                    value-key="id"
                                    label-key="label"
                                    placeholder="Pilih employee untuk ditambahkan"
                                    :disabled="isShowOnly"
                                    @change="onEmployeeOutSelected"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Apprenticeship Period -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">
                            Apprenticeship Period
                        </label>
                        <div class="flex items-center gap-6 text-xs text-slate-700 dark:text-slate-300">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    v-model="form.apprenticeship_period"
                                    type="radio"
                                    :value="true"
                                    :disabled="isShowOnly"
                                    class="text-primary focus:ring-primary"
                                />
                                <span>Yes, need apprenticeship</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    v-model="form.apprenticeship_period"
                                    type="radio"
                                    :value="false"
                                    :disabled="isShowOnly"
                                    class="text-primary focus:ring-primary"
                                />
                                <span>No</span>
                            </label>
                        </div>
                    </div>

                    <!-- Manpower Plan -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Manpower Plan
                        </label>
                        <SearchableSelect
                            v-model="form.manpower_plan"
                            :options="options.manpowerPlans"
                            value-key="value"
                            label-key="label"
                            placeholder="Select Plan"
                            :disabled="isShowOnly"
                        />
                    </div>
                </div>

                <!-- Data Requester -->
                <div class="p-6 space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800/80 pb-3">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Data Requester</h3>
                        <p class="text-2xs text-slate-500 dark:text-slate-400">
                            Data ini otomatis mengikuti akun yang sedang login dan tidak dapat diubah manual.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Requested By -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Requested By <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                :value="props.requesterData?.requester_name || 'Administrator'"
                                readonly
                                class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 cursor-not-allowed focus:outline-hidden"
                            />
                        </div>

                        <!-- Request Date -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Request Date <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                :value="props.requesterData?.request_date_display || '-'"
                                readonly
                                class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 cursor-not-allowed focus:outline-hidden"
                            />
                        </div>

                        <!-- Departement -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Departement
                            </label>
                            <input
                                type="text"
                                :value="form.department_name || props.requesterData?.department_name || '-'"
                                readonly
                                class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 cursor-not-allowed focus:outline-hidden"
                            />
                        </div>

                        <!-- Section -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Section
                            </label>
                            <input
                                type="text"
                                :value="form.section_name || props.requesterData?.section_name || '-'"
                                readonly
                                class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 cursor-not-allowed focus:outline-hidden"
                            />
                        </div>
                    </div>
                </div>

                <!-- Requirement -->
                <div class="p-6 space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800/80 pb-3">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Requirement</h3>
                        <p class="text-2xs text-slate-400">Spesifikasi jabatan dan ketentuan durasi pemenuhan posisi</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Position -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Position <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.position"
                                type="text"
                                placeholder="Masukkan nama posisi jabatan"
                                :disabled="isShowOnly"
                                class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            />
                            <div v-if="form.errors.position" class="text-2xs text-rose-500 mt-1">
                                {{ form.errors.position }}
                            </div>
                        </div>

                        <!-- Fullfillment Type (Matching Mockup Image 2) -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Fullfillment Type
                            </label>
                            <SearchableSelect
                                v-model="form.fulfillment_type"
                                :options="options.fulfillmentTypes"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Type"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Status -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Status
                            </label>
                            <SearchableSelect
                                v-model="form.employment_status"
                                :options="options.employmentStatuses"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Status"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Level -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Level
                            </label>
                            <SearchableSelect
                                v-model="form.job_level"
                                :options="options.jobLevels"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Level"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Duration -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Duration
                            </label>
                            <input
                                v-model="form.duration"
                                type="text"
                                placeholder="Contoh: 6 Bulan, 1 Tahun"
                                :disabled="isShowOnly"
                                class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            />
                        </div>

                        <!-- Number Of Employee -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Number Of Employee <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model.number="form.number_of_employee"
                                type="number"
                                min="1"
                                :disabled="isShowOnly"
                                class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            />
                        </div>

                        <!-- Fulfillment Time -->
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Fulfillment Time
                            </label>
                            <input
                                v-model="form.fulfillment_date"
                                type="date"
                                :disabled="isShowOnly"
                                class="w-full md:w-1/2 px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            />
                        </div>
                    </div>
                </div>

                <!-- Man Spesification & Job Spesification -->
                <div class="p-6 space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800/80 pb-3">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Man Spesification &amp; Job Spesification</h3>
                        <p class="text-2xs text-slate-400">Kualifikasi latar belakang pendidikan, keahlian, dan deskripsi pekerjaan</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Minimum Education -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Minimum Education
                            </label>
                            <SearchableSelect
                                v-model="form.min_education"
                                :options="options.educationLevels"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Education"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Min. Experience -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Min. Experience
                            </label>
                            <SearchableSelect
                                v-model="form.min_experience"
                                :options="options.experienceLevels"
                                value-key="value"
                                label-key="label"
                                placeholder="Select Min Experience"
                                :disabled="isShowOnly"
                            />
                        </div>

                        <!-- Technical Skill -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Technical Skill
                            </label>
                            <div class="space-y-2">
                                <div class="flex flex-wrap gap-1.5 min-h-[32px] p-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg">
                                    <span
                                        v-for="(skill, idx) in form.technical_skills"
                                        :key="idx"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-medium"
                                    >
                                        {{ skill }}
                                        <button
                                            v-if="!isShowOnly"
                                            type="button"
                                            class="hover:text-rose-500 dark:hover:text-rose-400 text-2xs"
                                            @click="removeTechnicalSkill(idx)"
                                        >
                                            &times;
                                        </button>
                                    </span>
                                    <span v-if="form.technical_skills.length === 0" class="text-slate-400 text-2xs py-0.5">
                                        Belum ada technical skill ditambahkan
                                    </span>
                                </div>
                                <div v-if="!isShowOnly" class="flex gap-2">
                                    <input
                                        v-model="newTechnicalSkill"
                                        type="text"
                                        placeholder="Contoh: ERP, ISO 9001, AutoCAD"
                                        class="flex-1 px-3 py-1.5 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden"
                                        @keydown.enter.prevent="addTechnicalSkill"
                                    />
                                    <button
                                        type="button"
                                        class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-medium"
                                        @click="addTechnicalSkill"
                                    >
                                        + Add Technical Skill
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Soft Skill -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Soft Skill
                            </label>
                            <div class="space-y-2">
                                <div class="flex flex-wrap gap-1.5 min-h-[32px] p-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg">
                                    <span
                                        v-for="(skill, idx) in form.soft_skills"
                                        :key="idx"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-medium"
                                    >
                                        {{ skill }}
                                        <button
                                            v-if="!isShowOnly"
                                            type="button"
                                            class="hover:text-rose-500 dark:hover:text-rose-400 text-2xs"
                                            @click="removeSoftSkill(idx)"
                                        >
                                            &times;
                                        </button>
                                    </span>
                                    <span v-if="form.soft_skills.length === 0" class="text-slate-400 text-2xs py-0.5">
                                        Belum ada soft skill ditambahkan
                                    </span>
                                </div>
                                <div v-if="!isShowOnly" class="flex gap-2">
                                    <input
                                        v-model="newSoftSkill"
                                        type="text"
                                        placeholder="Contoh: Leadership, Communication"
                                        class="flex-1 px-3 py-1.5 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden"
                                        @keydown.enter.prevent="addSoftSkill"
                                    />
                                    <button
                                        type="button"
                                        class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-medium"
                                        @click="addSoftSkill"
                                    >
                                        + Add Soft Skill
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Job Description -->
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Job Description &amp; Responsibilities
                            </label>
                            <textarea
                                v-model="form.job_description"
                                rows="3"
                                placeholder="Tuliskan uraian tanggung jawab utama posisi ini..."
                                :disabled="isShowOnly"
                                class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            ></textarea>
                        </div>
                    </div>
                </div>

                <!-- Acknowledge -->
                <div class="p-6 space-y-4">
                    <div class="border-b border-slate-100 dark:border-slate-800/80 pb-3 flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Acknowledge</h3>
                        <span v-if="isLoadingWorkflow" class="text-2xs text-blue-500 font-medium animate-pulse">
                            Memuat alur approver...
                        </span>
                    </div>

                    <!-- Pipeline Approvers Card (Menampilkan Level Approval Saat Ini) -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                        <div
                            v-for="(appr, idx) in liveWorkflow"
                            :key="idx"
                            :class="[
                                'relative p-4 rounded-xl border transition-all duration-200 flex flex-col justify-between shadow-2xs',
                                currentLevel === (appr.step || (idx + 1))
                                    ? 'border-primary ring-2 ring-primary/20 bg-primary/5 dark:bg-primary/10'
                                    : (appr.status === 'approved' || currentLevel === 99 || (currentLevel > 0 && currentLevel > (appr.step || (idx + 1)))
                                        ? 'border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/30 dark:bg-emerald-950/20'
                                        : 'border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30')
                            ]"
                        >
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <div
                                            :class="[
                                                'w-5 h-5 rounded-full font-bold text-[10px] flex items-center justify-center shrink-0 border shadow-2xs',
                                                currentLevel === (appr.step || (idx + 1))
                                                    ? 'bg-primary text-white border-primary'
                                                    : (appr.status === 'approved' || currentLevel === 99 || (currentLevel > 0 && currentLevel > (appr.step || (idx + 1)))
                                                        ? 'bg-emerald-600 text-white border-emerald-600'
                                                        : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700')
                                            ]"
                                        >
                                            <template v-if="appr.status === 'approved' || currentLevel === 99 || (currentLevel > 0 && currentLevel > (appr.step || (idx + 1)))">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                                </svg>
                                            </template>
                                            <template v-else>
                                                {{ appr.step || (idx + 1) }}
                                            </template>
                                        </div>
                                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                            APPROVER {{ appr.step || (idx + 1) }}
                                        </span>
                                    </div>

                                    <!-- Status Badge Level Approval -->
                                    <div class="shrink-0">
                                        <span
                                            v-if="appr.status === 'approved' || currentLevel === 99 || (currentLevel > 0 && currentLevel > (appr.step || (idx + 1)))"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 whitespace-nowrap"
                                        >
                                            Disetujui
                                        </span>
                                        <span
                                            v-else-if="currentLevel === (appr.step || (idx + 1))"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-800/60 whitespace-nowrap"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                            Aktif
                                        </span>
                                        <span
                                            v-else-if="currentLevel === -1 && appr.status === 'rejected'"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60 whitespace-nowrap"
                                        >
                                            Ditolak
                                        </span>
                                        <span
                                            v-else
                                            class="px-2 py-0.5 rounded-full text-[10px] font-medium text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 whitespace-nowrap"
                                        >
                                            Menunggu
                                        </span>
                                    </div>
                                </div>

                                <h4 class="font-bold text-xs text-slate-900 dark:text-white truncate mt-1.5">
                                    {{ appr.name || 'Belum Ditugaskan' }}
                                </h4>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5 font-normal">
                                    {{ appr.position || (appr.role || '-') }}
                                    <template v-if="appr.npk">&bull; NPK: {{ appr.npk }}</template>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Action Buttons (Matching Mockup: Cancel & Save FPTK) -->
                <div class="p-6 bg-slate-50/50 dark:bg-slate-800/20 flex items-center justify-between">
                    <Link
                        :href="route('admin.fptks.index')"
                        class="px-4 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        Cancel
                    </Link>

                    <div v-if="!isShowOnly" class="flex items-center gap-2">
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors disabled:opacity-50"
                            @click="submitForm('draft')"
                        >
                            Save as Draft
                        </button>
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="px-5 py-2 bg-primary hover:bg-primary-hover dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 rounded-xl text-xs font-bold shadow-xs transition-colors disabled:opacity-50 flex items-center gap-1.5"
                            @click="submitForm('submit')"
                        >
                            <svg v-if="form.processing" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                            </svg>
                            Save FPTK
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Persetujuan (Approve) -->
        <ModalPopUp
            :show="showApproveModal"
            title="Persetujuan Permintaan Tenaga Kerja (FPTK)"
            @close="showApproveModal = false"
        >
            <div class="p-5 text-xs text-slate-600 dark:text-slate-300 space-y-3">
                <p>
                    Anda akan menyetujui pengajuan FPTK nomor
                    <strong class="text-slate-900 dark:text-white">{{ item?.code }}</strong>
                    untuk posisi <strong>{{ item?.position }}</strong>.
                </p>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Catatan Persetujuan (Opsional)
                    </label>
                    <textarea
                        v-model="approveNotes"
                        rows="3"
                        placeholder="Masukkan catatan jika diperlukan..."
                        class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        class="px-3.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 hover:bg-slate-50 text-xs font-medium"
                        @click="showApproveModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="px-3.5 py-2 bg-success hover:opacity-90 text-white rounded-xl text-xs font-bold shadow-xs transition-opacity"
                        @click="executeApprove"
                    >
                        Setujui Sekarang
                    </button>
                </div>
            </div>
        </ModalPopUp>

        <!-- Modal Penolakan (Reject) -->
        <ModalPopUp
            :show="showRejectModal"
            title="Penolakan Permintaan Tenaga Kerja (FPTK)"
            @close="showRejectModal = false"
        >
            <div class="p-5 text-xs text-slate-600 dark:text-slate-300 space-y-3">
                <p>
                    Anda akan menolak pengajuan FPTK nomor
                    <strong class="text-slate-900 dark:text-white">{{ item?.code }}</strong>.
                </p>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Alasan Penolakan <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        v-model="rejectReason"
                        rows="3"
                        placeholder="Tuliskan alasan penolakan secara jelas..."
                        class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        class="px-3.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 hover:bg-slate-50 text-xs font-medium"
                        @click="showRejectModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="!rejectReason"
                        class="px-3.5 py-2 bg-danger hover:opacity-90 text-white rounded-xl text-xs font-bold shadow-xs transition-opacity disabled:opacity-50"
                        @click="executeReject"
                    >
                        Tolak Pengajuan
                    </button>
                </div>
            </div>
        </ModalPopUp>
    </AuthenticatedLayout>
</template>
