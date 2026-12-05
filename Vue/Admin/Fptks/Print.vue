<script setup>
import { Head } from '@inertiajs/vue3';

const props = defineProps({
    item: Object,
});

function printDocument() {
    window.print();
}

function formatDate(d) {
    if (!d) return '-';
    try {
        return new Date(d).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
    } catch (e) {
        return d;
    }
}
</script>

<template>
    <Head :title="`Print FPTK: ${item?.requisition_number || item?.code}`" />

    <div class="min-h-screen bg-slate-100 py-8 px-4 print:bg-white print:p-0">
        <!-- Floating toolbar -->
        <div class="max-w-4xl mx-auto mb-4 flex items-center justify-between print:hidden">
            <button
                type="button"
                class="px-4 py-2 bg-slate-700 hover:bg-slate-800 text-white rounded-lg text-xs font-semibold"
                @click="$window ? window.history.back() : null"
            >
                Kembali
            </button>
            <button
                type="button"
                class="px-5 py-2 bg-primary hover:bg-primary-hover dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 rounded-xl text-xs font-bold shadow-md flex items-center gap-1.5 transition-colors"
                @click="printDocument"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Cetak Dokumen
            </button>
        </div>

        <!-- Sheet kertas A4 print -->
        <div class="max-w-4xl mx-auto bg-white border border-slate-300 print:border-none p-8 text-slate-800 text-xs shadow-sm print:shadow-none print:m-0 print:w-full">
            <!-- Kop Dokumen -->
            <div class="border-b-2 border-slate-800 pb-3 mb-4 flex items-start justify-between">
                <div>
                    <h1 class="text-base font-extrabold uppercase tracking-wide">PT. ABCD / ASTRA VISTEON INDONESIA</h1>
                    <p class="text-2xs text-slate-500">Human Resources Department &bull; Manpower Planning &amp; Recruitment</p>
                </div>
                <div class="text-right">
                    <h2 class="text-sm font-bold text-slate-900 uppercase">FORMULIR PERMINTAAN TENAGA KERJA (FPTK)</h2>
                    <p class="text-xs font-mono font-bold text-blue-700 mt-0.5">{{ item?.requisition_number || item?.code }}</p>
                    <p class="text-2xs text-slate-500">Status: <strong class="uppercase">{{ item?.status }}</strong></p>
                </div>
            </div>

            <!-- Content Grid Sections -->
            <div class="space-y-4">
                <!-- Section 4. Detail Requisition -->
                <div class="border border-slate-300 p-3 rounded">
                    <h3 class="font-bold text-xs uppercase border-b border-slate-200 pb-1 mb-2 text-slate-900">
                        4. Detail Requisition
                    </h3>
                    <div class="grid grid-cols-2 gap-2 text-2xs">
                        <div><strong>Employee Cost Center:</strong> {{ item?.cost_center || '-' }}</div>
                        <div><strong>Requisition Objectives:</strong> {{ item?.requisition_objectives || '-' }}</div>
                        <template v-if="item?.requisition_objectives === 'Replacement'">
                            <div><strong>Replacement Reason:</strong> {{ item?.replacement_reason || '-' }}</div>
                            <div><strong>Name Of Employee Out:</strong> {{ item?.replaced_employee_name || '-' }} (NPK: {{ item?.replaced_employee_npk || '-' }})</div>
                        </template>
                        <div><strong>Apprenticeship Period:</strong> {{ item?.apprenticeship_period ? 'Yes, need apprenticeship' : 'No' }}</div>
                        <div><strong>Manpower Plan:</strong> {{ item?.manpower_plan || '-' }}</div>
                    </div>
                </div>

                <!-- Section 1. Data Requester -->
                <div class="border border-slate-300 p-3 rounded">
                    <h3 class="font-bold text-xs uppercase border-b border-slate-200 pb-1 mb-2 text-slate-900">
                        1. Data Requester
                    </h3>
                    <div class="grid grid-cols-2 gap-2 text-2xs">
                        <div><strong>Requested By:</strong> {{ item?.requester_name || '-' }} (NPK: {{ item?.requester_npk || '-' }})</div>
                        <div><strong>Request Date:</strong> {{ formatDate(item?.request_date) }}</div>
                        <div><strong>Departement:</strong> {{ item?.department_name || '-' }}</div>
                        <div><strong>Section:</strong> {{ item?.section_name || '-' }}</div>
                    </div>
                </div>

                <!-- Section 2. Requirement -->
                <div class="border border-slate-300 p-3 rounded">
                    <h3 class="font-bold text-xs uppercase border-b border-slate-200 pb-1 mb-2 text-slate-900">
                        2. Requirement
                    </h3>
                    <div class="grid grid-cols-2 gap-2 text-2xs">
                        <div><strong>Position:</strong> {{ item?.position || '-' }}</div>
                        <div><strong>Fulfillment Type:</strong> {{ item?.fulfillment_type || '-' }}</div>
                        <div><strong>Employment Status:</strong> {{ item?.employment_status || '-' }}</div>
                        <div><strong>Job Level:</strong> {{ item?.job_level || '-' }}</div>
                        <div><strong>Duration:</strong> {{ item?.duration || '-' }}</div>
                        <div><strong>Number Of Employee:</strong> {{ item?.number_of_employee || 1 }} Orang</div>
                        <div class="col-span-2"><strong>Fulfillment Date:</strong> {{ formatDate(item?.fulfillment_date) }}</div>
                    </div>
                </div>

                <!-- Section 3. Man Spesification & Job Spesification -->
                <div class="border border-slate-300 p-3 rounded">
                    <h3 class="font-bold text-xs uppercase border-b border-slate-200 pb-1 mb-2 text-slate-900">
                        3. Man Spesification &amp; Job Spesification
                    </h3>
                    <div class="grid grid-cols-2 gap-2 text-2xs mb-2">
                        <div><strong>Minimum Education:</strong> {{ item?.min_education || '-' }}</div>
                        <div><strong>Min. Experience:</strong> {{ item?.min_experience || '-' }}</div>
                        <div><strong>Technical Skills:</strong> {{ Array.isArray(item?.technical_skills) ? item.technical_skills.join(', ') : '-' }}</div>
                        <div><strong>Soft Skills:</strong> {{ Array.isArray(item?.soft_skills) ? item.soft_skills.join(', ') : '-' }}</div>
                    </div>
                    <div v-if="item?.job_description" class="text-2xs border-t border-slate-200 pt-1 mt-1">
                        <strong>Job Description:</strong>
                        <p class="mt-0.5 text-slate-600">{{ item.job_description }}</p>
                    </div>
                </div>

                <!-- Section 5. Acknowledge & Signatures -->
                <div class="border border-slate-300 p-3 rounded">
                    <h3 class="font-bold text-xs uppercase border-b border-slate-200 pb-1 mb-3 text-slate-900">
                        5. Acknowledge &amp; Tanda Tangan Persetujuan
                    </h3>
                    <div class="grid grid-cols-4 gap-2 text-center text-2xs">
                        <!-- Requester -->
                        <div class="border border-slate-200 p-2 rounded">
                            <span class="font-semibold text-slate-500 block">Pemohon (Requester)</span>
                            <div class="h-14 flex items-center justify-center font-serif text-slate-700 italic">
                                [Diajukan]
                            </div>
                            <span class="font-bold block border-t border-slate-200 pt-1">{{ item?.requester_name || '-' }}</span>
                            <span class="text-3xs text-slate-400">{{ formatDate(item?.request_date) }}</span>
                        </div>

                        <!-- Approvers from workflow -->
                        <div
                            v-for="(appr, idx) in (item?.approval_workflow || [])"
                            :key="idx"
                            class="border border-slate-200 p-2 rounded"
                        >
                            <span class="font-semibold text-slate-500 block">Approver {{ appr.step || (idx + 1) }}</span>
                            <span v-if="appr.position || appr.role" class="text-3xs text-slate-400 block -mt-0.5 mb-1">
                                ({{ appr.position || appr.role }})
                            </span>
                            <div class="h-14 flex items-center justify-center font-serif text-slate-700 italic">
                                <span v-if="appr.status === 'approved'" class="text-emerald-700 font-bold">[Disetujui]</span>
                                <span v-else-if="appr.status === 'rejected'" class="text-rose-700 font-bold">[Ditolak]</span>
                                <span v-else class="text-slate-400">[Menunggu]</span>
                            </div>
                            <span class="font-bold block border-t border-slate-200 pt-1">{{ appr.name || '-' }}</span>
                            <span class="text-3xs text-slate-400">{{ appr.approved_at ? formatDate(appr.approved_at) : '-' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

