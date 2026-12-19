<script setup>
import { ref, computed } from "vue";
import { Head, router } from "@inertiajs/vue3";
import { mdiViewDashboard, mdiDownload, mdiMapMarkerRadius } from "@mdi/js";
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    ArcElement,
    Title,
    Tooltip,
    Legend,
} from "chart.js";
import { Bar, Doughnut } from "vue-chartjs";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import CardBoxModal from "@/components/CardBoxModal.vue";
import BaseButton from "@/components/BaseButton.vue";

ChartJS.register(CategoryScale, LinearScale, BarElement, ArcElement, Title, Tooltip, Legend);

const props = defineProps({
    date: String,
    filters: Object,
    kpis: Object,
    absentRoster: Array,
    statusRosters: {
        type: Object,
        default: () => ({ present: [], absent: [], on_leave: [] }),
    },
    geoPunches: {
        type: Array,
        default: () => [],
    },
    shiftChart: Array,
    lateComers: Array,
    genderBreakdown: Object,
    orgOptions: Object,
});

const filterState = ref({
    date: props.date,
    company_id: props.filters?.company_id ?? "",
    department_id: props.filters?.department_id ?? "",
    section_id: props.filters?.section_id ?? "",
    designation_id: props.filters?.designation_id ?? "",
    category_id: props.filters?.category_id ?? "",
    extra_classification_id: props.filters?.extra_classification_id ?? "",
});

const filteredDepartments = computed(() => {
    const all = props.orgOptions?.departments || [];
    if (!filterState.value.company_id) return all;
    return all.filter((d) => !d.company_id || String(d.company_id) === String(filterState.value.company_id));
});

const selfieModalActive = ref(false);
const selectedSelfiePunch = ref(null);
const openSelfieModal = (punch) => {
    selectedSelfiePunch.value = punch;
    selfieModalActive.value = true;
};

const applyFilters = () => {
    router.get(route("hrms.attendance.dashboard"), filterState.value, { preserveState: true, preserveScroll: true });
};

const rosterModalActive = ref(false);
const selectedRosterKey = ref("present");
const openRosterModal = (key) => {
    selectedRosterKey.value = key;
    rosterModalActive.value = true;
};
const rosterModalTitle = computed(() => {
    if (selectedRosterKey.value === "present") return `Present Employees (${props.statusRosters?.present?.length ?? 0})`;
    if (selectedRosterKey.value === "on_leave") return `Employees On Leave (${props.statusRosters?.on_leave?.length ?? 0})`;
    return `Absent Employees (${props.statusRosters?.absent?.length ?? 0})`;
});
const activeRosterRows = computed(() => props.statusRosters?.[selectedRosterKey.value] ?? []);

const scrollToGeo = () => {
    document.getElementById("employee-geo-section")?.scrollIntoView({ behavior: "smooth" });
};

const shiftBarData = computed(() => ({
    labels: props.shiftChart.map((s) => s.label),
    datasets: [
        { label: "Present", data: props.shiftChart.map((s) => s.present), backgroundColor: "#10B981" },
        { label: "Absent", data: props.shiftChart.map((s) => s.absent), backgroundColor: "#EF4444" },
        { label: "Late", data: props.shiftChart.map((s) => s.late), backgroundColor: "#F59E0B" },
        { label: "Early Out", data: props.shiftChart.map((s) => s.early_out), backgroundColor: "#6366F1" },
    ],
}));

const shiftBarOptions = {
    responsive: true,
    maintainAspectRatio: false,
    scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } },
};

const donutData = computed(() => ({
    labels: ["Present", "Absent", "On Leave"],
    datasets: [
        {
            data: [props.kpis.present, props.kpis.absent, props.kpis.on_leave],
            backgroundColor: ["#10B981", "#EF4444", "#0EA5E9"],
        },
    ],
}));

const donutOptions = {
    responsive: true,
    maintainAspectRatio: false,
    onClick: (_event, elements) => {
        if (!elements || elements.length === 0) return;
        const idx = elements[0].index;
        const keyMap = ["present", "absent", "on_leave"];
        openRosterModal(keyMap[idx] || "present");
    },
};
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Attendance Dashboard" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiViewDashboard" title="Attendance Dashboard" main>
                <div class="flex flex-wrap gap-2">
                    <BaseButton :icon="mdiMapMarkerRadius" :label="`Employee GEO (${geoPunches.length})`" color="info" small @click="scrollToGeo" />
                    <BaseButton :href="route('hrms.attendance.dashboard.export', filterState)" :icon="mdiDownload" label="Export KPI" color="success" small />
                </div>
            </SectionTitleLineWithButton>

            <CardBox class="mb-4">
                <div class="grid grid-cols-2 md:grid-cols-7 gap-3">
                    <input v-model="filterState.date" type="date" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                    <select v-model="filterState.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Companies</option>
                        <option v-for="c in orgOptions.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <select v-model="filterState.department_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Departments</option>
                        <option v-for="d in filteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <select v-model="filterState.section_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Sections</option>
                        <option v-for="s in orgOptions.sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                    <select v-model="filterState.designation_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Designations</option>
                        <option v-for="d in orgOptions.designations" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <select v-model="filterState.category_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                        <option value="">All Categories</option>
                        <option v-for="c in orgOptions.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <BaseButton label="Apply" color="info" @click="applyFilters" />
                </div>
            </CardBox>

            <div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-6">
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">Present</div>
                    <div class="text-2xl font-bold text-emerald-600">{{ kpis.present }} / {{ kpis.headcount }}</div>
                    <div class="text-xs text-slate-500">{{ kpis.attendance_rate }}% | On Time: {{ kpis.on_time }}</div>
                </CardBox>
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">Absent</div>
                    <div class="text-2xl font-bold text-rose-600">{{ kpis.absent }}</div>
                </CardBox>
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">On Leave</div>
                    <div class="text-2xl font-bold text-sky-600">{{ kpis.on_leave }}</div>
                </CardBox>
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">Late Arrivals</div>
                    <div class="text-2xl font-bold text-amber-600">{{ kpis.late }}</div>
                </CardBox>
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">Early Out</div>
                    <div class="text-2xl font-bold text-indigo-600">{{ kpis.early_out }}</div>
                </CardBox>
                <CardBox>
                    <div class="text-xs text-slate-500 uppercase">Pending Approvals</div>
                    <div class="text-2xl font-bold">{{ kpis.pending_approvals }}</div>
                </CardBox>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
                <CardBox class="lg:col-span-2">
                    <h3 class="font-bold mb-3">Daily Shifts / Schedules</h3>
                    <div class="h-64">
                        <Bar :data="shiftBarData" :options="shiftBarOptions" />
                    </div>
                </CardBox>
                <CardBox>
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-bold">Employees Attendance &amp; Gender</h3>
                        <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800">
                            Total: {{ kpis.headcount }}
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 mb-2">Click any slice or pill below to view the employee list.</p>
                    <div class="h-44 cursor-pointer">
                        <Doughnut :data="donutData" :options="donutOptions" />
                    </div>
                    <div class="mt-2 flex flex-wrap justify-center gap-2 text-xs">
                        <button type="button" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold" @click="openRosterModal('present')">
                            Present: {{ kpis.present }}
                        </button>
                        <button type="button" class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-semibold" @click="openRosterModal('absent')">
                            Absent: {{ kpis.absent }}
                        </button>
                        <button type="button" class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-semibold" @click="openRosterModal('on_leave')">
                            On Leave: {{ kpis.on_leave }}
                        </button>
                    </div>
                    <div class="mt-3 text-xs text-slate-500 flex justify-around border-t pt-2">
                        <span>Male: {{ genderBreakdown.male }}</span>
                        <span>Female: {{ genderBreakdown.female }}</span>
                        <span>Other: {{ genderBreakdown.other }}</span>
                    </div>
                </CardBox>
            </div>

            <!-- Employee GEO Section -->
            <CardBox id="employee-geo-section" has-table class="mb-6">
                <div class="p-3 font-bold border-b dark:border-slate-700 flex items-center justify-between">
                    <span>Employee GEO Punch Log ({{ geoPunches.length }})</span>
                    <span class="text-xs font-normal text-slate-500">Attendance Lat/Lng, Google Maps Link &amp; Geofence Status for {{ date }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b dark:border-slate-700 text-left">
                                <th class="p-2">Emp Code</th>
                                <th class="p-2">Employee</th>
                                <th class="p-2">Work Location</th>
                                <th class="p-2">Punch</th>
                                <th class="p-2">Time</th>
                                <th class="p-2">Lat, Lng</th>
                                <th class="p-2">Map</th>
                                <th class="p-2">Distance</th>
                                <th class="p-2">Geofence Status</th>
                                <th class="p-2">Selfie</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="geoPunches.length === 0">
                                <td colspan="10" class="p-4 text-center text-slate-500">No attendance punches recorded for {{ date }}.</td>
                            </tr>
                            <tr v-for="g in geoPunches" :key="g.id" class="border-b dark:border-slate-800">
                                <td class="p-2 font-mono">{{ g.emp_code }}</td>
                                <td class="p-2">{{ g.full_name }}</td>
                                <td class="p-2">{{ g.work_location }}</td>
                                <td class="p-2 uppercase text-xs font-semibold">{{ g.direction }} ({{ g.channel }})</td>
                                <td class="p-2 font-mono">{{ g.punched_at }}</td>
                                <td class="p-2 font-mono text-xs">{{ g.latitude && g.longitude ? `${g.latitude}, ${g.longitude}` : '-' }}</td>
                                <td class="p-2">
                                    <a
                                        v-if="g.google_maps_url"
                                        :href="g.google_maps_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-sky-600 hover:underline font-semibold text-xs"
                                    >
                                        Open Google Map
                                    </a>
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>
                                <td class="p-2 text-xs">{{ g.distance_meters != null ? `${g.distance_meters}m` : '-' }}</td>
                                <td class="p-2">
                                    <span
                                        class="px-2 py-0.5 rounded-full text-xs font-semibold"
                                        :class="g.geofence_status === 'Inside Geofence'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : g.geofence_status === 'Outside Geofence'
                                                ? 'bg-rose-100 text-rose-800'
                                                : 'bg-slate-100 text-slate-600'"
                                    >
                                        {{ g.geofence_status }}
                                    </span>
                                </td>
                                <td class="p-2">
                                    <button
                                        v-if="g.selfie_url"
                                        type="button"
                                        class="group inline-flex items-center gap-2 focus:outline-none"
                                        @click="openSelfieModal(g)"
                                        title="View Attendance Selfie"
                                    >
                                        <img
                                            :src="g.selfie_url"
                                            :alt="`Selfie - ${g.full_name}`"
                                            class="h-10 w-10 rounded object-cover border border-slate-300 dark:border-slate-600 group-hover:ring-2 group-hover:ring-sky-500"
                                            loading="lazy"
                                        />
                                        <span class="text-sky-600 group-hover:underline font-semibold text-xs whitespace-nowrap">View</span>
                                    </button>
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardBox>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <CardBox has-table>
                    <div class="p-3 font-bold border-b dark:border-slate-700">Absent Today Roster ({{ absentRoster.length }})</div>
                    <table class="w-full text-sm">
                        <thead><tr class="border-b dark:border-slate-700 text-left"><th class="p-2">Code</th><th class="p-2">Name</th><th class="p-2">Dept</th></tr></thead>
                        <tbody>
                            <tr v-for="a in absentRoster.slice(0, 20)" :key="a.id" class="border-b dark:border-slate-800">
                                <td class="p-2 font-mono">{{ a.emp_code }}</td>
                                <td class="p-2">{{ a.full_name }}</td>
                                <td class="p-2">{{ a.department ?? '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </CardBox>
                <CardBox has-table>
                    <div class="p-3 font-bold border-b dark:border-slate-700">Late Comers (Rolling 30 Days)</div>
                    <table class="w-full text-sm">
                        <thead><tr class="border-b dark:border-slate-700 text-left"><th class="p-2">Name</th><th class="p-2">Dept</th><th class="p-2">30d Lates</th><th class="p-2">Trend</th></tr></thead>
                        <tbody>
                            <tr v-for="l in lateComers" :key="l.emp_code" class="border-b dark:border-slate-800">
                                <td class="p-2">{{ l.full_name }}</td>
                                <td class="p-2">{{ l.department ?? '-' }}</td>
                                <td class="p-2 font-bold">{{ l.count_30d }}</td>
                                <td class="p-2 font-bold" :class="l.trend === 'up' ? 'text-rose-600' : l.trend === 'down' ? 'text-emerald-600' : 'text-slate-400'">
                                    {{ l.trend === 'up' ? '▲' : l.trend === 'down' ? '▼' : '—' }} ({{ l.prev_30d }})
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </CardBox>
            </div>
        </SectionMain>

        <CardBoxModal v-model="rosterModalActive" :title="rosterModalTitle" buttonLabel="Close">
            <div class="max-h-80 overflow-y-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="p-2">Emp Code</th>
                            <th class="p-2">Name</th>
                            <th class="p-2">Department</th>
                            <th class="p-2">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="activeRosterRows.length === 0">
                            <td colspan="4" class="p-4 text-center text-slate-500">No employees in this category.</td>
                        </tr>
                        <tr v-for="row in activeRosterRows" :key="row.id" class="border-b">
                            <td class="p-2 font-mono">{{ row.emp_code }}</td>
                            <td class="p-2 font-semibold">{{ row.full_name }}</td>
                            <td class="p-2">{{ row.department ?? '-' }}</td>
                            <td class="p-2">
                                <span v-if="selectedRosterKey === 'present'">
                                    {{ row.in_time ?? '-' }} - {{ row.out_time ?? '-' }} ({{ row.worked_hm }})
                                </span>
                                <span v-else-if="selectedRosterKey === 'on_leave'">{{ row.leave_code ?? 'Leave' }}</span>
                                <span v-else>{{ row.designation ?? 'Absent' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </CardBoxModal>

        <CardBoxModal
            v-model="selfieModalActive"
            :title="selectedSelfiePunch ? `${selectedSelfiePunch.full_name} (${selectedSelfiePunch.emp_code}) - ${selectedSelfiePunch.direction?.toUpperCase()} @ ${selectedSelfiePunch.punched_at}` : 'Attendance Selfie'"
            buttonLabel="Close"
        >
            <div v-if="selectedSelfiePunch?.selfie_url" class="flex flex-col items-center gap-3">
                <img
                    :src="selectedSelfiePunch.selfie_url"
                    :alt="`Selfie - ${selectedSelfiePunch.full_name}`"
                    class="max-h-96 w-auto rounded-lg border dark:border-slate-700 object-contain"
                />
                <div class="text-xs text-slate-500">
                    {{ selectedSelfiePunch.work_location }} &bull; {{ selectedSelfiePunch.geofence_status }}
                </div>
            </div>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
