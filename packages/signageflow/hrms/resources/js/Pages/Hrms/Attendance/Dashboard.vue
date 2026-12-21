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
        default: () => ({ all: [], present: [], absent: [], on_leave: [] }),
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
const modalSearch = ref("");
const modalShiftFilter = ref("");
const modalDepartmentFilter = ref("");
const modalStatusFilter = ref("");
const modalSortField = ref("emp_code");
const modalSortDir = ref("asc");

const resetModalFilters = () => {
    modalSearch.value = "";
    modalShiftFilter.value = "";
    modalDepartmentFilter.value = "";
    modalStatusFilter.value = "";
};

const openRosterModal = (key, options = {}) => {
    selectedRosterKey.value = key;
    modalSearch.value = "";
    modalShiftFilter.value = options.shiftCode ?? "";
    modalDepartmentFilter.value = "";
    modalStatusFilter.value = options.statusFilter ?? "";
    modalSortField.value = "emp_code";
    modalSortDir.value = "asc";
    rosterModalActive.value = true;
};

const baseRosterRows = computed(() => {
    if (selectedRosterKey.value === "all") {
        if (props.statusRosters?.all?.length) return props.statusRosters.all;
        return [
            ...(props.statusRosters?.present ?? []),
            ...(props.statusRosters?.absent ?? []),
            ...(props.statusRosters?.on_leave ?? []),
        ];
    }
    if (selectedRosterKey.value === "late") {
        return (props.statusRosters?.present ?? []).filter((r) => r.is_late);
    }
    if (selectedRosterKey.value === "early_out") {
        return (props.statusRosters?.present ?? []).filter((r) => r.is_early_out);
    }
    return props.statusRosters?.[selectedRosterKey.value] ?? [];
});

const modalShiftOptions = computed(() => {
    const map = new Map();
    for (const row of baseRosterRows.value) {
        if (row.shift_code && !map.has(row.shift_code)) {
            map.set(row.shift_code, row.shift_label || row.shift_code);
        }
    }
    return Array.from(map.entries())
        .map(([code, label]) => ({ code, label }))
        .sort((a, b) => a.code.localeCompare(b.code));
});

const modalDepartmentOptions = computed(() => {
    const set = new Set();
    for (const row of baseRosterRows.value) {
        if (row.department) set.add(row.department);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b));
});

const modalStatusOptions = computed(() => {
    const values = new Set();
    for (const row of baseRosterRows.value) {
        if (row.status && ["present", "half_day", "fwa"].includes(row.status)) {
            values.add("Present");
            if (row.is_late) values.add("Late");
            if (row.is_early_out) values.add("Early Out");
            if (!row.is_late) values.add("On Time");
            if (row.status === "half_day") values.add("Half Day");
            if (row.status === "fwa") values.add("FWA");
        } else if (row.status === "absent") {
            values.add("Absent");
        } else if (row.status === "on_leave") {
            values.add("On Leave");
        } else if (row.display_status) {
            values.add(row.display_status);
        }
    }
    return Array.from(values);
});

const rowMatchesStatusFilter = (row, filter) => {
    if (!filter) return true;
    const isPresent = ["present", "half_day", "fwa"].includes(row.status);
    switch (filter) {
        case "Present":
            return isPresent;
        case "On Time":
            return isPresent && !row.is_late;
        case "Late":
            return Boolean(row.is_late);
        case "Early Out":
            return Boolean(row.is_early_out);
        case "Half Day":
            return row.status === "half_day";
        case "FWA":
            return row.status === "fwa";
        case "Absent":
            return row.status === "absent";
        case "On Leave":
            return row.status === "on_leave";
        default:
            return row.display_status === filter;
    }
};

const filteredRosterRows = computed(() => {
    const q = modalSearch.value.trim().toLowerCase();
    const rows = baseRosterRows.value.filter((row) => {
        if (modalShiftFilter.value && row.shift_code !== modalShiftFilter.value) return false;
        if (modalDepartmentFilter.value && row.department !== modalDepartmentFilter.value) return false;
        if (!rowMatchesStatusFilter(row, modalStatusFilter.value)) return false;
        if (!q) return true;
        return [row.emp_code, row.full_name, row.department, row.designation, row.shift_code, row.display_status]
            .filter(Boolean)
            .some((v) => String(v).toLowerCase().includes(q));
    });

    const field = modalSortField.value;
    const dir = modalSortDir.value === "asc" ? 1 : -1;
    return [...rows].sort((a, b) => {
        const av = String(a?.[field] ?? "").toLowerCase();
        const bv = String(b?.[field] ?? "").toLowerCase();
        return av.localeCompare(bv, undefined, { numeric: true }) * dir;
    });
});

const hasActiveModalFilters = computed(
    () => Boolean(modalSearch.value.trim() || modalShiftFilter.value || modalDepartmentFilter.value || modalStatusFilter.value)
);

const toggleModalSort = (field) => {
    if (modalSortField.value === field) {
        modalSortDir.value = modalSortDir.value === "asc" ? "desc" : "asc";
    } else {
        modalSortField.value = field;
        modalSortDir.value = "asc";
    }
};

const sortIndicator = (field) => {
    if (modalSortField.value !== field) return "↕";
    return modalSortDir.value === "asc" ? "▲" : "▼";
};

const statusBadgeClass = (row) => {
    if (row.status === "absent") return "bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300";
    if (row.status === "on_leave" || row.status === "holiday" || row.status === "week_off") {
        return "bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300";
    }
    if (row.is_late) return "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300";
    if (row.is_early_out) return "bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300";
    return "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300";
};

const rosterModalTitle = computed(() => {
    const shown = filteredRosterRows.value.length;
    const total = baseRosterRows.value.length;
    const countLabel = hasActiveModalFilters.value ? `${shown} of ${total}` : `${total}`;
    const titles = {
        all: "All Employees",
        present: "Present Employees",
        absent: "Absent Employees",
        on_leave: "Employees On Leave",
        late: "Late Arrivals",
        early_out: "Early Out Employees",
    };
    const base = titles[selectedRosterKey.value] ?? "Employees";
    return modalShiftFilter.value ? `${base} — Shift ${modalShiftFilter.value} (${countLabel})` : `${base} (${countLabel})`;
});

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
    onClick: (_event, elements) => {
        if (!elements || elements.length === 0) return;
        const { index, datasetIndex } = elements[0];
        const shift = props.shiftChart?.[index];
        if (!shift) return;
        const statusMap = ["Present", "Absent", "Late", "Early Out"];
        openRosterModal("all", {
            shiftCode: shift.shift_code ?? "",
            statusFilter: statusMap[datasetIndex] ?? "",
        });
    },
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
                    <div class="flex items-center justify-between mb-1">
                        <h3 class="font-bold">Daily Shifts / Schedules</h3>
                        <span class="text-[11px] text-slate-500">Click any bar segment to view employees</span>
                    </div>
                    <div class="h-64 cursor-pointer">
                        <Bar :data="shiftBarData" :options="shiftBarOptions" />
                    </div>
                </CardBox>
                <CardBox>
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="font-bold">Employees Attendance &amp; Gender</h3>
                        <button
                            type="button"
                            class="px-2 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800 hover:bg-indigo-200 transition"
                            @click="openRosterModal('all')"
                            title="View all employees"
                        >
                            Total: {{ kpis.headcount }}
                        </button>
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

        <CardBoxModal v-model="rosterModalActive" :title="rosterModalTitle" has-cancel full-width>
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2 pb-2 border-b dark:border-slate-700">
                <div class="relative flex-1 min-w-[220px]">
                    <input
                        v-model="modalSearch"
                        type="text"
                        placeholder="Search Emp Code, Name, Dept, Shift..."
                        class="w-full rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 pl-3 pr-8 py-1.5 text-sm focus:border-sky-500 focus:ring-sky-500"
                    />
                    <button
                        v-if="modalSearch"
                        type="button"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                        @click="modalSearch = ''"
                        title="Clear search"
                    >
                        ×
                    </button>
                </div>

                <select
                    v-if="modalShiftOptions.length > 0"
                    v-model="modalShiftFilter"
                    class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8"
                >
                    <option value="">All Shifts</option>
                    <option v-for="s in modalShiftOptions" :key="s.code" :value="s.code">{{ s.label }}</option>
                </select>

                <select
                    v-if="modalDepartmentOptions.length > 0"
                    v-model="modalDepartmentFilter"
                    class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8"
                >
                    <option value="">All Departments</option>
                    <option v-for="dept in modalDepartmentOptions" :key="dept" :value="dept">{{ dept }}</option>
                </select>

                <select
                    v-if="modalStatusOptions.length > 0"
                    v-model="modalStatusFilter"
                    class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8"
                >
                    <option value="">All Status</option>
                    <option v-for="st in modalStatusOptions" :key="st" :value="st">{{ st }}</option>
                </select>

                <BaseButton
                    v-if="hasActiveModalFilters"
                    label="Clear Filters"
                    color="whiteDark"
                    small
                    @click="resetModalFilters"
                />
            </div>

            <div class="max-h-[60vh] overflow-auto rounded border border-slate-200 dark:border-slate-700">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                        <tr class="border-b dark:border-slate-700 text-left">
                            <th class="p-2.5 w-10">#</th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('emp_code')">
                                Emp Code <span class="text-xs opacity-60">{{ sortIndicator('emp_code') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('full_name')">
                                Employee Name <span class="text-xs opacity-60">{{ sortIndicator('full_name') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('department')">
                                Department <span class="text-xs opacity-60">{{ sortIndicator('department') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('shift_code')">
                                Shift <span class="text-xs opacity-60">{{ sortIndicator('shift_code') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('display_status')">
                                Status <span class="text-xs opacity-60">{{ sortIndicator('display_status') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('in_time')">
                                Time In <span class="text-xs opacity-60">{{ sortIndicator('in_time') }}</span>
                            </th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('out_time')">
                                Time Out <span class="text-xs opacity-60">{{ sortIndicator('out_time') }}</span>
                            </th>
                            <th class="p-2.5 whitespace-nowrap">Worked / Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="filteredRosterRows.length === 0">
                            <td colspan="9" class="p-6 text-center text-slate-500">
                                {{ hasActiveModalFilters ? 'No employees match the current search/filter criteria.' : 'No employees in this category.' }}
                            </td>
                        </tr>
                        <tr
                            v-for="(row, idx) in filteredRosterRows"
                            :key="row.id"
                            class="border-b dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/60"
                        >
                            <td class="p-2.5 text-xs text-slate-500">{{ idx + 1 }}</td>
                            <td class="p-2.5 font-mono text-xs whitespace-nowrap">{{ row.emp_code }}</td>
                            <td class="p-2.5 font-semibold whitespace-nowrap">{{ row.full_name }}</td>
                            <td class="p-2.5 whitespace-nowrap">{{ row.department ?? '-' }}</td>
                            <td class="p-2.5 font-mono text-xs whitespace-nowrap">{{ row.shift_code ?? '-' }}</td>
                            <td class="p-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold" :class="statusBadgeClass(row)">
                                    {{ row.display_status ?? row.status ?? '-' }}
                                </span>
                            </td>
                            <td class="p-2.5 font-mono text-xs whitespace-nowrap">{{ row.in_time ?? '-' }}</td>
                            <td class="p-2.5 font-mono text-xs whitespace-nowrap">{{ row.out_time ?? '-' }}</td>
                            <td class="p-2.5 text-xs whitespace-nowrap">
                                <span v-if="['present', 'half_day', 'fwa'].includes(row.status)">{{ row.worked_hm ?? '-' }}</span>
                                <span v-else-if="row.status === 'on_leave'">{{ row.leave_code ?? 'Leave' }}</span>
                                <span v-else>{{ row.designation ?? '-' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template #footer>
                <div class="flex items-center justify-between">
                    <span class="text-xs text-slate-500">
                        Showing {{ filteredRosterRows.length }} of {{ baseRosterRows.length }} employee{{ baseRosterRows.length === 1 ? '' : 's' }}
                    </span>
                    <BaseButton label="Close" color="info" @click="rosterModalActive = false" />
                </div>
            </template>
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
