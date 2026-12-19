<script setup>
import { computed, ref } from "vue";
import { Head, router } from "@inertiajs/vue3";
import { mdiFileExcel, mdiDownload } from "@mdi/js";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import CardBoxModal from "@/components/CardBoxModal.vue";
import BaseButton from "@/components/BaseButton.vue";

const props = defineProps({
    reportType: String,
    fromDate: String,
    toDate: String,
    month: Number,
    year: Number,
    filters: Object,
    columns: Array,
    rows: Array,
    companies: Array,
    departments: Array,
});

const reportOptions = [
    { key: "monthly_attendance", label: "Monthly Attendance" },
    { key: "daily_attendance", label: "Daily Attendance" },
    { key: "muster", label: "Attendance Muster" },
    { key: "consolidated_monthly", label: "Consolidated Monthly" },
    { key: "department_attendance", label: "Department Attendance" },
    { key: "individual", label: "Individual Attendance" },
    { key: "working_hours_summary", label: "Working Hours Summary" },
    { key: "day_wise_ot", label: "Day Wise OT" },
    { key: "monthly_ot", label: "Monthly Attendance OT" },
    { key: "break_reports", label: "Break Reports" },
    { key: "clocking_data", label: "Clocking Data" },
    { key: "mobile_daily", label: "Mobile Daily Attendance" },
    { key: "mobile_reports", label: "Mobile Attendance Reports" },
    { key: "work_location", label: "Work Location" },
    { key: "assigned_work_location", label: "Assigned Work Location" },
    { key: "attendance_problem", label: "Attendance Problem" },
    { key: "regularization", label: "Regularization Report" },
];

const monthNames = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December",
];

const state = ref({
    report: props.reportType,
    from_date: props.fromDate,
    to_date: props.toDate,
    month: props.month ?? (new Date().getMonth() + 1),
    year: props.year ?? new Date().getFullYear(),
    company_id: props.filters?.company_id ?? "",
    department_id: props.filters?.department_id ?? "",
});

const isMonthlyReport = computed(() =>
    ["monthly_attendance", "consolidated_monthly", "monthly_ot"].includes(state.value.report)
);

const filteredDepartments = computed(() => {
    const all = props.departments || [];
    if (!state.value.company_id) return all;
    return all.filter((d) => !d.company_id || String(d.company_id) === String(state.value.company_id));
});

const selfieModalActive = ref(false);
const selectedSelfie = ref(null);
const openSelfieModal = (cell) => {
    selectedSelfie.value = cell;
    selfieModalActive.value = true;
};

const run = () => router.get(route("hrms.attendance.reports"), state.value, { preserveState: true });
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Attendance Reports" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiFileExcel" title="Attendance Reports" main>
                <BaseButton :href="route('hrms.attendance.reports.export', state)" :icon="mdiDownload" label="Export Excel" color="success" small />
            </SectionTitleLineWithButton>

            <CardBox class="mb-4">
                <div class="grid grid-cols-1 md:grid-cols-6 gap-3">
                    <select v-model="state.report" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option v-for="o in reportOptions" :key="o.key" :value="o.key">{{ o.label }}</option>
                    </select>
                    <select v-model="state.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Companies</option>
                        <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <template v-if="isMonthlyReport">
                        <select v-model="state.month" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option v-for="(label, idx) in monthNames" :key="idx + 1" :value="idx + 1">{{ label }}</option>
                        </select>
                        <input v-model="state.year" type="number" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                    </template>
                    <template v-else>
                        <input v-model="state.from_date" type="date" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                        <input v-model="state.to_date" type="date" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                    </template>
                    <select v-model="state.department_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Departments</option>
                        <option v-for="d in filteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <BaseButton label="Generate" color="info" @click="run" />
                </div>
            </CardBox>

            <CardBox has-table>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b dark:border-slate-700 text-left">
                                <th v-for="col in columns" :key="col" class="p-3">{{ col }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(r, idx) in rows" :key="idx" class="border-b dark:border-slate-800">
                                <td v-for="(cell, cidx) in r" :key="cidx" class="p-3">
                                    <template v-if="cell && typeof cell === 'object' && cell.type === 'link'">
                                        <a
                                            :href="cell.url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="text-sky-600 hover:underline font-semibold text-xs whitespace-nowrap"
                                        >
                                            {{ cell.label }}
                                        </a>
                                    </template>
                                    <template v-else-if="cell && typeof cell === 'object' && cell.type === 'badge'">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap"
                                            :class="cell.variant === 'success'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : cell.variant === 'danger'
                                                    ? 'bg-rose-100 text-rose-800'
                                                    : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ cell.label }}
                                        </span>
                                    </template>
                                    <template v-else-if="cell && typeof cell === 'object' && cell.type === 'selfie'">
                                        <button
                                            v-if="cell.url"
                                            type="button"
                                            class="group inline-flex items-center gap-2 focus:outline-none"
                                            @click="openSelfieModal(cell)"
                                            title="View Attendance Selfie"
                                        >
                                            <img
                                                :src="cell.url"
                                                :alt="cell.title || 'Attendance Selfie'"
                                                class="h-10 w-10 rounded object-cover border border-slate-300 dark:border-slate-600 group-hover:ring-2 group-hover:ring-sky-500"
                                                loading="lazy"
                                            />
                                            <span class="text-sky-600 group-hover:underline font-semibold text-xs whitespace-nowrap">View</span>
                                        </button>
                                        <span v-else class="text-xs text-slate-400">-</span>
                                    </template>
                                    <template v-else>{{ cell }}</template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardBox>
        </SectionMain>

        <CardBoxModal
            v-model="selfieModalActive"
            :title="selectedSelfie?.title || 'Attendance Selfie'"
            buttonLabel="Close"
        >
            <div v-if="selectedSelfie?.url" class="flex flex-col items-center gap-3">
                <img
                    :src="selectedSelfie.url"
                    :alt="selectedSelfie.title || 'Attendance Selfie'"
                    class="max-h-96 w-auto rounded-lg border dark:border-slate-700 object-contain"
                />
                <div v-if="selectedSelfie.meta" class="text-xs text-slate-500">
                    {{ selectedSelfie.meta }}
                </div>
            </div>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
