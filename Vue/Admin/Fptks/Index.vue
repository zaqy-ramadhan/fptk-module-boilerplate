<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import ModalPopUp from '@/Components/Core/ModalPopUp.vue';
import ApprovalLogsModal from '@/Components/Core/ApprovalLogsModal.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    items: Object,
    filters: Object,
    statusCounts: Object,
});

const search = ref(props.filters?.search || '');
const status = ref(props.filters?.status || 'all_except_approved');
const perPage = ref(props.filters?.per_page || 10);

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

const perPageOptions = [
    { value: 10, label: '10' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
];

// Modal Log Approval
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

// Filter triggers
let searchTimer = null;
function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        applyFilters();
    }, 400);
}

function applyFilters() {
    router.get(
        route('admin.fptks.index'),
        {
            search: search.value || undefined,
            status: status.value || undefined,
            per_page: perPage.value || undefined,
        },
        { preserveState: true, replace: true }
    );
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
    const s = String(item?.status || '');
    if (s.toLowerCase().startsWith('waiting for')) {
        const step = item?.current_step || 1;
        return `Waiting for Approval ${step}`;
    }
    return item?.status || '-';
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

            <!-- Card Utama Konten -->
            <div class="bg-white dark:bg-[#1E293B] border border-slate-200 dark:border-slate-800 rounded-xl shadow-xs p-5">
                <!-- Filter bar -->
                <div class="flex flex-col sm:flex-row items-center gap-3 mb-5">
                    <!-- Search Input -->
                    <div class="relative w-full sm:w-80">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search by requester name..."
                            class="w-full pl-9 pr-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-primary focus:border-primary"
                            @input="onSearchInput"
                        />
                    </div>

                    <!-- Status Dropdown -->
                    <div class="w-full sm:w-72">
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

                <!-- Table -->
                <div class="overflow-x-auto border border-slate-100 dark:border-slate-800 rounded-lg">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 text-slate-400 font-bold uppercase text-2xs tracking-wider">
                                <th class="py-3 px-4 w-12 text-center">NO</th>
                                <th class="py-3 px-4">NO REQUISITION</th>
                                <th class="py-3 px-4">REQUEST DATE</th>
                                <th class="py-3 px-4">REQUESTER</th>
                                <th class="py-3 px-4">POSITION</th>
                                <th class="py-3 px-4 text-center">STATUS</th>
                                <th class="py-3 px-4 text-center w-28">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 text-slate-700 dark:text-slate-200">
                            <tr
                                v-for="(item, index) in items.data"
                                :key="item.id"
                                class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors"
                            >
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
                            <tr v-if="!items.data || items.data.length === 0">
                                <td colspan="7" class="py-8 text-center text-slate-400 dark:text-slate-500 text-xs">
                                    Tidak ada data FPTK ditemukan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer Pagination -->
                <div class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
                    <div class="flex items-center gap-3">
                        <span>
                            Showing <strong class="text-slate-800 dark:text-slate-200">{{ items.from || 0 }}</strong> to <strong class="text-slate-800 dark:text-slate-200">{{ items.to || 0 }}</strong> of <strong class="text-slate-800 dark:text-slate-200">{{ items.total }}</strong> FPTK
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span>Rows per page:</span>
                            <div class="w-20">
                                <SearchableSelect
                                    v-model="perPage"
                                    :options="perPageOptions"
                                    value-key="value"
                                    label-key="label"
                                    @change="applyFilters"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Links -->
                    <div class="flex items-center gap-1">
                        <!-- First Page (<<) -->
                        <Link
                            v-if="items.current_page > 1 && items.first_page_url"
                            :href="items.first_page_url"
                            title="Halaman Pertama"
                            aria-label="Halaman Pertama"
                            class="w-7 h-7 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 text-2xs font-semibold flex items-center justify-center cursor-pointer shadow-2xs"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                            </svg>
                        </Link>
                        <span v-else class="w-7 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-400 dark:text-slate-500 text-2xs opacity-50 cursor-not-allowed flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                            </svg>
                        </span>

                        <!-- Prev (<) -->
                        <Link
                            v-if="items.prev_page_url"
                            :href="items.prev_page_url"
                            title="Halaman Sebelumnya"
                            aria-label="Halaman Sebelumnya"
                            class="w-7 h-7 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 text-2xs font-semibold flex items-center justify-center cursor-pointer shadow-2xs"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M15 19l-7-7 7-7" />
                            </svg>
                        </Link>
                        <span v-else class="w-7 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-400 dark:text-slate-500 text-2xs opacity-50 cursor-not-allowed flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M15 19l-7-7 7-7" />
                            </svg>
                        </span>

                        <span class="w-7 h-7 rounded-lg bg-primary text-white border border-primary dark:bg-slate-100 dark:text-slate-900 font-bold text-2xs shadow-xs flex items-center justify-center">
                            {{ items.current_page }}
                        </span>

                        <!-- Next (>) -->
                        <Link
                            v-if="items.next_page_url"
                            :href="items.next_page_url"
                            title="Halaman Selanjutnya"
                            aria-label="Halaman Selanjutnya"
                            class="w-7 h-7 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 text-2xs font-semibold flex items-center justify-center cursor-pointer shadow-2xs"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>
                        <span v-else class="w-7 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-400 dark:text-slate-500 text-2xs opacity-50 cursor-not-allowed flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M9 5l7 7-7 7" />
                            </svg>
                        </span>

                        <!-- Last Page (>>) -->
                        <Link
                            v-if="items.current_page < items.last_page && items.last_page_url"
                            :href="items.last_page_url"
                            title="Halaman Terakhir"
                            aria-label="Halaman Terakhir"
                            class="w-7 h-7 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-700 text-2xs font-semibold flex items-center justify-center cursor-pointer shadow-2xs"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                            </svg>
                        </Link>
                        <span v-else class="w-7 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-400 dark:text-slate-500 text-2xs opacity-50 cursor-not-allowed flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                            </svg>
                        </span>
                    </div>
                </div>
            </div>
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
    </AuthenticatedLayout>
</template>
