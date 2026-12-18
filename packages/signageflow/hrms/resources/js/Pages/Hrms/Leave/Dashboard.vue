<script setup>
import { ref, computed } from "vue";
import { Head, router } from "@inertiajs/vue3";
import { mdiCalendarCheck } from "@mdi/js";
import { Chart as ChartJS, CategoryScale, LinearScale, BarElement, Title, Tooltip, Legend } from "chart.js";
import { Bar } from "vue-chartjs";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import BaseButton from "@/components/BaseButton.vue";

ChartJS.register(CategoryScale, LinearScale, BarElement, Title, Tooltip, Legend);

const props = defineProps({
    month: Number,
    year: Number,
    trendRange: String,
    filters: Object,
    pendingApprovals: Number,
    dailyDistribution: Array,
    employeesByLeaveType: Array,
    trends: Object,
    orgOptions: Object,
});

const monthNames = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December",
];

const state = ref({
    month: props.month,
    year: props.year,
    trend_range: props.trendRange,
    company_id: props.filters?.company_id ?? "",
    department_id: props.filters?.department_id ?? "",
});

const filteredDepartments = computed(() => {
    const all = props.orgOptions?.departments || [];
    if (!state.value.company_id) return all;
    return all.filter((d) => !d.company_id || String(d.company_id) === String(state.value.company_id));
});

const selectedDay = ref(null);

const apply = () => router.get(route("hrms.leave.dashboard"), state.value, { preserveState: true });

const chartData = computed(() => ({
    labels: props.dailyDistribution.map((d) => d.day),
    datasets: [{ label: "Employees on Leave", data: props.dailyDistribution.map((d) => d.count), backgroundColor: "#0EA5E9" }],
}));

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    onClick: (_evt, elements) => {
        if (!elements || elements.length === 0) return;
        const idx = elements[0].index;
        selectedDay.value = props.dailyDistribution[idx] ?? null;
    },
    plugins: {
        tooltip: {
            callbacks: {
                afterBody: (items) => {
                    const idx = items?.[0]?.dataIndex;
                    const dayObj = idx != null ? props.dailyDistribution[idx] : null;
                    if (!dayObj || !dayObj.employees?.length) return [];
                    return dayObj.employees.map((e) => `• ${e.full_name} (${e.leave_type})`);
                },
            },
        },
    },
}));

const daysWithLeaves = computed(() => (props.dailyDistribution || []).filter((d) => (d.employees?.length ?? 0) > 0));
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Leave Dashboard" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiCalendarCheck" title="Leave Dashboard & Analytics" main />

            <CardBox class="mb-4">
                <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
                    <select v-model="state.month" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option v-for="(label, idx) in monthNames" :key="idx + 1" :value="idx + 1">{{ label }}</option>
                    </select>
                    <input v-model="state.year" type="number" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                    <select v-model="state.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Companies</option>
                        <option v-for="c in orgOptions.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <select v-model="state.department_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Departments</option>
                        <option v-for="d in filteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <select v-model="state.trend_range" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="weekly">Weekly Trends</option>
                        <option value="monthly">Monthly Trends</option>
                        <option value="yearly">Yearly (FY) Trends</option>
                    </select>
                    <BaseButton label="Apply" color="info" @click="apply" />
                </div>
            </CardBox>

            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                <CardBox><div class="text-xs text-slate-500 uppercase">Pending Approvals</div><div class="text-2xl font-bold text-amber-600">{{ pendingApprovals }}</div></CardBox>
                <CardBox><div class="text-xs text-slate-500 uppercase">Total Leaves Taken</div><div class="text-2xl font-bold text-sky-600">{{ trends.total_leaves_taken }}</div></CardBox>
                <CardBox><div class="text-xs text-slate-500 uppercase">Peak Day</div><div class="text-lg font-bold">{{ trends.peak_day }}</div></CardBox>
                <CardBox><div class="text-xs text-slate-500 uppercase">Full Day</div><div class="text-2xl font-bold text-emerald-600">{{ trends.full_day_count }}</div></CardBox>
                <CardBox><div class="text-xs text-slate-500 uppercase">Half Day</div><div class="text-2xl font-bold text-indigo-600">{{ trends.half_day_count }}</div></CardBox>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <CardBox class="lg:col-span-2">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-bold">Leaves for the Month</h3>
                        <span class="text-xs text-slate-500">Hover or click a bar to see employee names</span>
                    </div>
                    <div class="h-64"><Bar :data="chartData" :options="chartOptions" /></div>

                    <div v-if="selectedDay" class="mt-4 p-3 rounded-lg bg-sky-50 dark:bg-slate-800 border border-sky-200 dark:border-slate-700">
                        <div class="text-sm font-bold mb-1">Employees on Leave — {{ selectedDay.date }}</div>
                        <div v-if="!selectedDay.employees?.length" class="text-xs text-slate-500">No employees on leave on this day.</div>
                        <div v-else class="flex flex-wrap gap-2">
                            <span
                                v-for="e in selectedDay.employees"
                                :key="e.id"
                                class="px-2 py-1 rounded bg-white dark:bg-slate-700 text-xs font-semibold border"
                            >
                                {{ e.emp_code }} - {{ e.full_name }} ({{ e.leave_type }})
                            </span>
                        </div>
                    </div>

                    <div v-else-if="daysWithLeaves.length" class="mt-4 border-t pt-3">
                        <div class="text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">Leave Roster for {{ monthNames[(month || 1) - 1] }} {{ year }}</div>
                        <div class="space-y-1 max-h-40 overflow-y-auto text-xs">
                            <div v-for="d in daysWithLeaves" :key="d.date" class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-semibold text-slate-700 dark:text-slate-200 w-24">{{ d.date }}</span>
                                <span class="text-slate-600 dark:text-slate-300">
                                    {{ d.employees.map((e) => `${e.full_name} (${e.leave_type})`).join(", ") }}
                                </span>
                            </div>
                        </div>
                    </div>
                </CardBox>
                <CardBox>
                    <h3 class="font-bold mb-3">Employees On Leave Today by Type</h3>
                    <div v-for="grp in employeesByLeaveType" :key="grp.leave_type" class="mb-3 p-2 rounded bg-slate-50 dark:bg-slate-800">
                        <div class="font-bold text-sm">{{ grp.leave_type }} ({{ grp.count }})</div>
                        <div class="text-xs text-slate-500">{{ grp.employees.join(', ') }}</div>
                    </div>
                    <div v-if="employeesByLeaveType.length === 0" class="text-sm text-slate-500">No employees on leave today.</div>
                </CardBox>
            </div>
        </SectionMain>
    </LayoutAuthenticated>
</template>
