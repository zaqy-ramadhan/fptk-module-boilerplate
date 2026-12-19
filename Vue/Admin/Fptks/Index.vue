<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Card from '@/Components/Core/Card.vue';
import DataTable from '@/Components/DataTable.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import ModalPopUp from '@/Components/Core/ModalPopUp.vue';
import ApprovalLogsModal from '@/Components/Core/ApprovalLogsModal.vue';
import Button from '@/Components/Core/Button.vue';
import ButtonOutline from '@/Components/Core/ButtonOutline.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import axios from 'axios';

const props = defineProps({
    items: Object,
    filters: Object,
    statusCounts: Object,
    formFields: { type: Array, default: () => [] },
});

const hasFlkIndexRoute = computed(() => {
    try {
        return typeof route === 'function' && route().has('admin.flks.index');
    } catch (e) {
        return false;
    }
});

const hasFlkPublicLinkRoute = computed(() => {
    try {
        return typeof route === 'function' && route().has('admin.flks.public-link');
    } catch (e) {
        return false;
    }
});

const status = ref(props.filters?.status || 'all_except_approved');

const statusOptions = [
    { value: 'all_except_approved', label: 'All status (except Approved)' },
    { value: 'all', label: 'All Status' },
    { value: 'from_evaluation', label: 'Lanjutan Form Evaluasi' },
    { value: 'belum_diproses', label: 'Belum Diproses' },
    { value: 'waiting_approval_1', label: 'Waiting for Approval 1' },
    { value: 'waiting_approval_2', label: 'Waiting for Approval 2' },
    { value: 'waiting_approval_3', label: 'Waiting for Approval 3' },
    { value: 'draft', label: 'Draft' },
    { value: 'approved', label: 'Approved' },
    { value: 'rejected', label: 'Rejected' },
];

// Status filter trigger
function applyFilters() {
    const urlParams = new URLSearchParams(window.location.search);
    const query = Object.fromEntries(urlParams.entries());

    query.status = status.value || 'all_except_approved';
    delete query.page;

    router.get(route('admin.fptks.index'), query, { preserveState: true, replace: true });
}
const showLogsModal = ref(false);
const selectedFptkId = ref(null);

function openLogs(fptkId) {
    selectedFptkId.value = fptkId;
    showLogsModal.value = true;
}

// Modal Delete Confirmation
const showDeleteModal = ref(false);
const itemToDelete = ref(null);

function confirmDelete(item) {
    itemToDelete.value = item;
    showDeleteModal.value = true;
}

function executeDelete() {
    if (!itemToDelete.value) return;
    router.delete(route('admin.fptks.destroy', itemToDelete.value.id), {
        onSuccess: () => {
            showDeleteModal.value = false;
            itemToDelete.value = null;
        },
    });
}

// Modal Public Link FLK
const showPublicLinkModal = ref(false);
const linkFptk = ref(null);
const linkPosition = ref('');
const generatedLink = ref(null);
const isGeneratingLink = ref(false);
const linkCopied = ref(false);
const linkError = ref('');
const selectedFields = ref([]);

const allFieldKeys = computed(() =>
    props.formFields.flatMap((tab) => (tab.fields || []).map((field) => field.key))
);

const previewSections = computed(() =>
    props.formFields
        .map((tab) => ({
            ...tab,
            fields: (tab.fields || []).filter((field) => selectedFields.value.includes(field.key)),
        }))
        .filter((tab) => tab.fields.length > 0)
);

function openPublicLinkModal(item) {
    linkFptk.value = item;
    linkPosition.value = item?.position || '';
    generatedLink.value = null;
    linkCopied.value = false;
    linkError.value = '';
    selectedFields.value = [...allFieldKeys.value];
    showPublicLinkModal.value = true;
}

function toggleField(key) {
    const list = selectedFields.value;
    const idx = list.indexOf(key);
    if (idx > -1) {
        list.splice(idx, 1);
    } else {
        list.push(key);
    }
}

function isTabFullySelected(tab) {
    return (tab.fields || []).every((field) => selectedFields.value.includes(field.key));
}

function toggleTab(tab) {
    const keys = (tab.fields || []).map((field) => field.key);
    if (isTabFullySelected(tab)) {
        selectedFields.value = selectedFields.value.filter((key) => !keys.includes(key));
    } else {
        selectedFields.value = [...new Set([...selectedFields.value, ...keys])];
    }
}

function selectAllFields() {
    selectedFields.value = [...allFieldKeys.value];
}

function clearAllFields() {
    selectedFields.value = [];
}

function fieldPreviewHint(field) {
    switch (field.type) {
        case 'date':
            return 'Input tanggal';
        case 'select':
            return 'Pilihan dropdown';
        case 'toggle':
            return 'Toggle Ya / Tidak';
        case 'textarea':
            return 'Jawaban panjang';
        case 'upload':
            return 'Unggah berkas';
        case 'table':
            return (field.columns || []).map((column) => column.id).join(' | ');
        case 'chips':
            return 'Pilihan ganda';
        case 'declaration':
            return 'Centang pernyataan';
        default:
            return 'Jawaban singkat';
    }
}

async function generatePublicLink() {
    if (!linkFptk.value) return;
    isGeneratingLink.value = true;
    linkError.value = '';
    linkCopied.value = false;
    try {
        const res = await axios.post(route('admin.flks.public-link'), {
            position_applied: linkPosition.value || null,
            fields: selectedFields.value,
            id_fptk: linkFptk.value.id,
            nomor_fptk: linkFptk.value.requisition_number || linkFptk.value.code,
        });
        generatedLink.value = res.data;
    } catch (e) {
        linkError.value = e?.response?.data?.message || 'Gagal membuat link publik.';
    } finally {
        isGeneratingLink.value = false;
    }
}

async function copyGeneratedLink() {
    if (!generatedLink.value?.url) return;
    try {
        await navigator.clipboard.writeText(generatedLink.value.url);
        linkCopied.value = true;
    } catch (e) {
        linkCopied.value = false;
    }
}

function formatDate(dateStr) {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
}

// Helper format status dinamis sesuai level approval
function formatStatus(item) {
    const s = String(item?.status || '').toLowerCase();
    if (s.startsWith('waiting for')) {
        const step = item?.current_step || 1;
        return `Waiting for Approval ${step}`;
    }
    return item?.status || '-';
}

function isFullyApproved(item) {
    return String(item?.status || '').toLowerCase() === 'approved';
}

// Helper badge status
function getStatusClass(st) {
    const s = String(st || '').toLowerCase();
    if (s === 'belum diproses' || s === 'unprocessed') {
        return 'bg-amber-50 text-amber-900 border-amber-300 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800';
    }
    if (s.includes('approval 1') || s.includes('spv')) {
        return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300 dark:border-blue-800/60';
    }
    if (s.includes('approval 2') || s.includes('dept head') || s.includes('manager') || s.includes('dept_head')) {
        return 'bg-[#FEF3C7] text-[#92400E] border-[#FDE68A] dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60';
    }
    if (s.includes('approval 3') || s.includes('hrd') || s.includes('director')) {
        return 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-800/60';
    }
    if (s.includes('approval') || s.includes('waiting')) {
        return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800/60';
    }
    if (s === 'approved') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60';
    }
    if (s === 'rejected') {
        return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60';
    }
    return 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
}
</script>

<template>
    <Head title="On Progress FPTK" />

    <AuthenticatedLayout>
        <template #header-title>
            <h1 class="text-base font-bold text-slate-900 dark:text-white">Formulir Permintaan Tenaga Kerja (FPTK)</h1>
        </template>

        <div class="space-y-6">
            <!-- Header bar -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">On Progress FPTK</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar pengajuan permintaan tenaga kerja aktif dan alur persetujuan</p>
                </div>
                <Link
                    :href="route('admin.fptks.create')"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-primary hover:bg-primary-hover dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 font-bold text-xs rounded-xl shadow-xs transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Create New
                </Link>
            </div>

            <!-- Filter bar -->
            <Card padding="sm">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <div class="w-full sm:w-72">
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">
                            Filter Status
                        </label>
                        <SearchableSelect
                            v-model="status"
                            :options="statusOptions"
                            value-key="value"
                            label-key="label"
                            placeholder="Filter status..."
                            @change="applyFilters"
                        />
                    </div>
                </div>
            </Card>

            <DataTable
                :items="items"
                :searchFields="['code', 'requisition_number', 'requester_name', 'position', 'department_name', 'replaced_employee_name']"
                placeholder="Cari requester, posisi, nomor requisition..."
            >
                <template #table-header>
                    <tr class="text-left text-xs uppercase font-bold bg-slate-50 dark:bg-slate-900/70 text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <th class="py-3 px-4 w-12 text-center">NO</th>
                        <th class="py-3 px-4">NO REQUISITION</th>
                        <th class="py-3 px-4">REQUEST DATE</th>
                        <th class="py-3 px-4">REQUESTER</th>
                        <th class="py-3 px-4">POSITION</th>
                        <th class="py-3 px-4 text-center">STATUS</th>
                        <th class="py-3 px-4 text-center w-48">ACTIONS</th>
                    </tr>
                </template>

                <template #table-row="{ row: item, index }">
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 text-xs transition-colors">
                        <td class="py-3.5 px-4 text-center font-medium text-slate-400">
                            {{ (items.current_page - 1) * items.per_page + index + 1 }}
                        </td>
                        <td class="py-3.5 px-4 font-semibold text-slate-900 dark:text-white">
                            <Link :href="route('admin.fptks.show', item.id)" class="hover:text-primary dark:hover:text-slate-300 transition-colors">
                                {{ item.requisition_number || item.code }}
                            </Link>
                            <div v-if="item.requisition_objectives === 'Replacement' && item.replaced_employee_name" class="text-3xs text-slate-400 mt-0.5">
                                Repl: {{ item.replaced_employee_name }}
                            </div>
                        </td>
                        <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                            {{ formatDate(item.request_date) }}
                        </td>
                        <td class="py-3.5 px-4 font-medium text-slate-800 dark:text-slate-200">
                            {{ item.requester_name || '-' }}
                            <div class="text-3xs text-slate-400">{{ item.department_name || '-' }}</div>
                        </td>
                        <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                            <span class="font-medium text-slate-800 dark:text-slate-200">{{ item.position }}</span>
                            <div class="text-3xs text-slate-400">{{ item.job_level }} &bull; {{ item.employment_status }}</div>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <span
                                :class="[
                                    'inline-block px-3 py-1 rounded-md text-xs font-semibold border',
                                    getStatusClass(formatStatus(item))
                                ]"
                            >
                                {{ formatStatus(item) }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <!-- Shortcut ke daftar FLK yang sudah terfilter sesuai FPTK -->
                                <Link
                                    v-if="hasFlkIndexRoute && isFullyApproved(item)"
                                    :href="route('admin.flks.index', { id_fptk: item.id, nomor_fptk: item.requisition_number || item.code })"
                                    title="Lihat Data FLK"
                                    class="p-1.5 text-sky-600 hover:text-sky-700 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/40 dark:text-sky-300 border border-sky-200 dark:border-sky-800/60 rounded-md transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </Link>

                                <!-- Buat link formulir publik FLK untuk FPTK ini -->
                                <button
                                    v-if="hasFlkPublicLinkRoute && isFullyApproved(item)"
                                    type="button"
                                    title="Buat Link Publik FLK"
                                    class="p-1.5 text-violet-600 hover:text-violet-700 bg-violet-50 hover:bg-violet-100 dark:bg-violet-950/40 dark:text-violet-300 border border-violet-200 dark:border-violet-800/60 rounded-md transition-colors"
                                    @click="openPublicLinkModal(item)"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                    </svg>
                                </button>

                                <!-- Tombol Proses FPTK untuk data lanjutan evaluasi yang statusnya Belum Diproses -->
                                <Link
                                    v-if="item.status === 'Belum Diproses'"
                                    :href="route('admin.fptks.edit', item.id)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-primary hover:bg-primary-hover dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 rounded-lg text-2xs font-bold transition-colors shadow-xs"
                                    title="Proses & Lengkapi FPTK"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                    Proses FPTK
                                </Link>

                                <template v-else>
                                    <!-- Approval Log History Button -->
                                    <button
                                        type="button"
                                        title="Riwayat Approval"
                                        class="p-1.5 text-amber-600 hover:text-amber-700 bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 rounded-md transition-colors"
                                        @click="openLogs(item.id)"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </button>

                                    <!-- Edit / View Button -->
                                    <Link
                                        :href="route('admin.fptks.edit', item.id)"
                                        title="Edit FPTK"
                                        class="p-1.5 text-slate-600 hover:text-slate-900 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700 rounded-md transition-colors"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </Link>
                                </template>

                                <!-- Delete Button (Matching Red Trashcan in Mockup) -->
                                <button
                                    type="button"
                                    title="Hapus FPTK"
                                    class="p-1.5 text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 dark:bg-red-950/40 dark:text-red-400 border border-red-200 dark:border-red-900/60 rounded-md transition-colors"
                                    @click="confirmDelete(item)"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
            </DataTable>
        </div>

        <!-- Modal Riwayat Approval -->
        <ApprovalLogsModal
            :show="showLogsModal"
            :fptk-id="selectedFptkId"
            @close="showLogsModal = false"
        />

        <!-- Modal Konfirmasi Hapus -->
        <ModalPopUp
            :show="showDeleteModal"
            title="Konfirmasi Hapus FPTK"
            @close="showDeleteModal = false"
        >
            <div class="p-5 text-xs text-slate-600 dark:text-slate-300 space-y-3">
                <p>
                    Apakah Anda yakin ingin menghapus data formulir permintaan tenaga kerja dengan nomor dokumen:
                    <strong class="text-slate-900 dark:text-white">{{ itemToDelete?.requisition_number || itemToDelete?.code }}</strong>?
                </p>
                <p class="text-2xs text-rose-500">Tindakan ini tidak dapat dibatalkan.</p>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button
                        type="button"
                        class="px-3.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-600 dark:text-slate-300 hover:bg-slate-50 text-xs font-medium"
                        @click="showDeleteModal = false"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="px-3.5 py-2 bg-danger hover:opacity-90 text-white rounded-xl text-xs font-bold shadow-xs transition-opacity"
                        @click="executeDelete"
                    >
                        Hapus Sekarang
                    </button>
                </div>
            </div>
        </ModalPopUp>

        <!-- Modal Buat Link Publik FLK -->
        <ModalPopUp
            :show="showPublicLinkModal"
            :title="`Buat Link Form Publik FLK (24 Jam)${linkFptk?.requisition_number || linkFptk?.code ? ' - ' + (linkFptk.requisition_number || linkFptk.code) : ''}`"
            maxWidth="5xl"
            @close="showPublicLinkModal = false"
        >
            <div class="flk-form space-y-4">
                <div v-if="linkFptk" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-xs text-slate-600 dark:text-slate-300">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">
                        {{ linkFptk.requisition_number || linkFptk.code }}
                    </div>
                    <div class="mt-0.5">
                        {{ linkFptk.position || '-' }}
                        <span v-if="linkFptk.requester_name"> &bull; {{ linkFptk.requester_name }}</span>
                    </div>
                </div>

                <div>
                    <InputLabel value="Posisi Dilamar (Opsional)" />
                    <TextInput
                        v-model="linkPosition"
                        placeholder="Misal: Production Engineer"
                        class="w-full text-xs"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Pilih field yang tampil pada form publik. Field yang tidak dipilih akan disembunyikan dan tidak wajib diisi.
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" class="text-[11px] font-semibold text-primary hover:underline" @click="selectAllFields">
                            Pilih semua
                        </button>
                        <span class="text-slate-300 dark:text-slate-700">|</span>
                        <button type="button" class="text-[11px] font-semibold text-rose-500 hover:underline" @click="clearAllFields">
                            Kosongkan
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="max-h-[420px] overflow-y-auto pr-1 space-y-3">
                        <div
                            v-for="tab in formFields"
                            :key="tab.key"
                            class="rounded-xl border border-slate-200 dark:border-slate-800 p-3 space-y-2"
                        >
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    class="rounded border-slate-300 dark:border-slate-700 text-primary focus:ring-primary"
                                    :checked="isTabFullySelected(tab)"
                                    @change="toggleTab(tab)"
                                />
                                <span class="text-xs font-bold text-slate-800 dark:text-slate-100">
                                    {{ tab.label_id }}
                                </span>
                            </label>
                            <div class="grid grid-cols-1 gap-1.5 pl-6">
                                <label
                                    v-for="field in tab.fields"
                                    :key="field.key"
                                    class="flex items-start gap-2 cursor-pointer text-[11px] text-slate-600 dark:text-slate-300"
                                >
                                    <input
                                        type="checkbox"
                                        class="mt-0.5 rounded border-slate-300 dark:border-slate-700 text-primary focus:ring-primary"
                                        :checked="selectedFields.includes(field.key)"
                                        @change="toggleField(field.key)"
                                    />
                                    <span>
                                        {{ field.label_id }}
                                        <span v-if="field.required" class="text-rose-500">*</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="max-h-[420px] overflow-y-auto pr-1 space-y-4 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                Pratinjau form publik
                            </span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ selectedFields.length }} field
                            </span>
                        </div>

                        <p v-if="selectedFields.length === 0" class="text-xs text-slate-500 dark:text-slate-400">
                            Belum ada field yang dipilih.
                        </p>

                        <div v-for="tab in previewSections" :key="tab.key" class="space-y-2">
                            <div class="text-[11px] font-bold text-slate-700 dark:text-slate-200 border-b border-slate-200 dark:border-slate-800 pb-1">
                                {{ tab.label_id }}
                            </div>
                            <div v-for="field in tab.fields" :key="field.key" class="space-y-1">
                                <div class="text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                                    {{ field.label_id }}
                                    <span v-if="field.required" class="text-rose-500">*</span>
                                </div>
                                <div
                                    class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1 text-[10px] text-slate-400 dark:text-slate-500"
                                    :class="field.type === 'textarea' ? 'h-10' : 'h-6'"
                                >
                                    <span v-if="field.type !== 'textarea'">{{ fieldPreviewHint(field) }}</span>
                                </div>
                                <div v-if="field.type === 'textarea'" class="text-[10px] text-slate-400 dark:text-slate-500">
                                    {{ fieldPreviewHint(field) }}
                                </div>
                                <div v-else-if="field.type === 'table'" class="text-[10px] text-slate-400 dark:text-slate-500">
                                    {{ fieldPreviewHint(field) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="linkError" class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs">
                    {{ linkError }}
                </div>

                <div v-if="generatedLink" class="space-y-2 p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
                    <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                        Berlaku hingga:
                        <span class="text-slate-900 dark:text-white">{{ generatedLink.expires_at_human }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <input
                            type="text"
                            readonly
                            :value="generatedLink.url"
                            class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#1E293B] text-slate-900 dark:text-white text-xs px-3 py-2 font-mono"
                        />
                        <Button variant="secondary" size="sm" @click="copyGeneratedLink">
                            {{ linkCopied ? 'Tersalin' : 'Salin' }}
                        </Button>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2">
                    <ButtonOutline variant="secondary" size="sm" @click="showPublicLinkModal = false">
                        Tutup
                    </ButtonOutline>
                    <Button
                        variant="primary"
                        size="sm"
                        :disabled="isGeneratingLink || selectedFields.length === 0 || !formFields.length"
                        @click="generatePublicLink"
                    >
                        {{ isGeneratingLink ? 'Membuat...' : 'Buat Link' }}
                    </Button>
                </div>
            </template>
        </ModalPopUp>
    </AuthenticatedLayout>
</template>
