<script setup>
import { ref, computed } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import {
    mdiViewDashboard,
    mdiCalendarCheck,
    mdiCalendarClock,
    mdiCurrencyInr,
    mdiDownload,
    mdiMapMarkerRadius,
    mdiOpenInNew,
} from "@mdi/js";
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
import BaseIcon from "@/components/BaseIcon.vue";

ChartJS.register(CategoryScale, LinearScale, BarElement, ArcElement, Title, Tooltip, Legend);

const props = defineProps({
    activeTab: {
        type: String,
        default: "attendance",
    },
    allowedTabs: {
        type: Array,
        default: () => [],
    },
    attendanceData: {
        type: Object,
        default: null,
    },
    leaveData: {
        type: Object,
        default: null,
    },
    payrollData: {
        type: Object,
        default: null,
    },
});

const tabMeta = [
    { key: "attendance", label: "Attendance", icon: mdiCalendarCheck },
    { key: "leave", label: "Leave", icon: mdiCalendarClock },
    { key: "payroll", label: "Payroll", icon: mdiCurrencyInr },
];

const visibleTabs = computed(() => tabMeta.filter((t) => props.allowedTabs.includes(t.key)));

const switchTab = (tabKey) => {
    if (tabKey === props.activeTab) return;
    router.get(route("hrms.dashboard"), { tab: tabKey }, { preserveScroll: true });
};

const monthNames = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December",
];

const formatCurrency = (amount) =>
    new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: 0 }).format(Number(amount || 0));

/* -------------------- ATTENDANCE TAB -------------------- */
const attFilter = ref({
    tab: "attendance",
    date: props.attendanceData?.date ?? "",
    company_id: props.attendanceData?.filters?.company_id ?? "",
    department_id: props.attendanceData?.filters?.department_id ?? "",
    section_id: props.attendanceData?.filters?.section_id ?? "",
    designation_id: props.attendanceData?.filters?.designation_id ?? "",
    category_id: props.attendanceData?.filters?.category_id ?? "",
    extra_classification_id: props.attendanceData?.filters?.extra_classification_id ?? "",
});

const attFilteredDepartments = computed(() => {
    const all = props.attendanceData?.orgOptions?.departments || [];
    if (!attFilter.value.company_id) return all;
    return all.filter((d) => !d.company_id || String(d.company_id) === String(attFilter.value.company_id));
});

const applyAttendanceFilters = () => {
    router.get(route("hrms.dashboard"), attFilter.value, { preserveState: true, preserveScroll: true });
};

const attExportParams = computed(() => {
    const { tab: _ignored, ...rest } = attFilter.value;
    return rest;
});

const scrollToGeo = () => {
    document.getElementById("employee-geo-section")?.scrollIntoView({ behavior: "smooth" });
};

const selfieModalActive = ref(false);
const selectedSelfiePunch = ref(null);
const openSelfieModal = (punch) => {
    selectedSelfiePunch.value = punch;
    selfieModalActive.value = true;
};

// Full-width Roster Modal (Attendance)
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
    const rosters = props.attendanceData?.statusRosters;
    if (!rosters) return [];
    if (selectedRosterKey.value === "all") {
        if (rosters.all?.length) return rosters.all;
        return [...(rosters.present ?? []), ...(rosters.absent ?? []), ...(rosters.on_leave ?? [])];
    }
    if (selectedRosterKey.value === "late") {
        return (rosters.present ?? []).filter((r) => r.is_late);
    }
    if (selectedRosterKey.value === "early_out") {
        return (rosters.present ?? []).filter((r) => r.is_early_out);
    }
    return rosters[selectedRosterKey.value] ?? [];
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

const shiftBarData = computed(() => {
    const list = props.attendanceData?.shiftChart ?? [];
    return {
        labels: list.map((s) => s.label),
        datasets: [
            { label: "Present", data: list.map((s) => s.present), backgroundColor: "#10B981" },
            { label: "Absent", data: list.map((s) => s.absent), backgroundColor: "#EF4444" },
            { label: "Late", data: list.map((s) => s.late), backgroundColor: "#F59E0B" },
            { label: "Early Out", data: list.map((s) => s.early_out), backgroundColor: "#6366F1" },
        ],
    };
});

const shiftBarOptions = {
    responsive: true,
    maintainAspectRatio: false,
    scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } },
    onClick: (_event, elements) => {
        if (!elements || elements.length === 0) return;
        const { index, datasetIndex } = elements[0];
        const shift = props.attendanceData?.shiftChart?.[index];
        if (!shift) return;
        const statusMap = ["Present", "Absent", "Late", "Early Out"];
        openRosterModal("all", {
            shiftCode: shift.shift_code ?? "",
            statusFilter: statusMap[datasetIndex] ?? "",
        });
    },
};

const attDonutData = computed(() => {
    const k = props.attendanceData?.kpis ?? { present: 0, absent: 0, on_leave: 0 };
    return {
        labels: ["Present", "Absent", "On Leave"],
        datasets: [{ data: [k.present, k.absent, k.on_leave], backgroundColor: ["#10B981", "#EF4444", "#0EA5E9"] }],
    };
});

const attDonutOptions = {
    responsive: true,
    maintainAspectRatio: false,
    onClick: (_event, elements) => {
        if (!elements || elements.length === 0) return;
        const keyMap = ["present", "absent", "on_leave"];
        openRosterModal(keyMap[elements[0].index] || "present");
    },
};

/* -------------------- LEAVE TAB -------------------- */
const leaveFilter = ref({
    tab: "leave",
    month: props.leaveData?.month ?? new Date().getMonth() + 1,
    year: props.leaveData?.year ?? new Date().getFullYear(),
    trend_range: props.leaveData?.trendRange ?? "monthly",
    company_id: props.leaveData?.filters?.company_id ?? "",
    department_id: props.leaveData?.filters?.department_id ?? "",
});

const leaveFilteredDepartments = computed(() => {
    const all = props.leaveData?.orgOptions?.departments || [];
    if (!leaveFilter.value.company_id) return all;
    return all.filter((d) => !d.company_id || String(d.company_id) === String(leaveFilter.value.company_id));
});

const applyLeaveFilters = () => {
    router.get(route("hrms.dashboard"), leaveFilter.value, { preserveState: true, preserveScroll: true });
};

const leaveDayModalActive = ref(false);
const selectedLeaveDay = ref(null);
const leaveDaySearch = ref("");
const leaveDayTypeFilter = ref("");

const openLeaveDayModal = (dayObj) => {
    if (!dayObj) return;
    selectedLeaveDay.value = dayObj;
    leaveDaySearch.value = "";
    leaveDayTypeFilter.value = "";
    leaveDayModalActive.value = true;
};

const leaveDayTypeOptions = computed(() => {
    const set = new Set();
    for (const e of selectedLeaveDay.value?.employees ?? []) {
        if (e.leave_type) set.add(e.leave_type);
    }
    return Array.from(set).sort();
});

const filteredLeaveDayEmployees = computed(() => {
    const q = leaveDaySearch.value.trim().toLowerCase();
    return (selectedLeaveDay.value?.employees ?? []).filter((e) => {
        if (leaveDayTypeFilter.value && e.leave_type !== leaveDayTypeFilter.value) return false;
        if (!q) return true;
        return [e.emp_code, e.full_name, e.leave_type, e.day_mode].filter(Boolean).some((v) => String(v).toLowerCase().includes(q));
    });
});

const leaveChartData = computed(() => {
    const dist = props.leaveData?.dailyDistribution ?? [];
    return {
        labels: dist.map((d) => d.day),
        datasets: [{ label: "Employees on Leave", data: dist.map((d) => d.count), backgroundColor: "#0EA5E9" }],
    };
});

const leaveChartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    onClick: (_evt, elements) => {
        if (!elements || elements.length === 0) return;
        const dayObj = props.leaveData?.dailyDistribution?.[elements[0].index];
        if (dayObj) openLeaveDayModal(dayObj);
    },
    plugins: {
        tooltip: {
            callbacks: {
                afterBody: (items) => {
                    const idx = items?.[0]?.dataIndex;
                    const dayObj = idx != null ? props.leaveData?.dailyDistribution?.[idx] : null;
                    if (!dayObj?.employees?.length) return [];
                    return dayObj.employees.map((e) => `• ${e.full_name} (${e.leave_type})`);
                },
            },
        },
    },
}));

const daysWithLeaves = computed(() => (props.leaveData?.dailyDistribution ?? []).filter((d) => (d.employees?.length ?? 0) > 0));

/* -------------------- PAYROLL TAB -------------------- */
const payrollFilter = ref({
    tab: "payroll",
    year: props.payrollData?.year ?? new Date().getFullYear(),
    company_id: props.payrollData?.filters?.company_id ?? "",
    pay_group_id: props.payrollData?.filters?.pay_group_id ?? "",
});

const payrollFilteredGroups = computed(() => {
    const all = props.payrollData?.orgOptions?.payGroups || [];
    if (!payrollFilter.value.company_id) return all;
    return all.filter((g) => !g.company_id || String(g.company_id) === String(payrollFilter.value.company_id));
});

const applyPayrollFilters = () => {
    router.get(route("hrms.dashboard"), payrollFilter.value, { preserveState: true, preserveScroll: true });
};

const payrollBarData = computed(() => {
    const series = props.payrollData?.monthlySeries ?? [];
    return {
        labels: series.map((s) => s.label),
        datasets: [
            { label: "Gross", data: series.map((s) => s.gross), backgroundColor: "#0EA5E9" },
            { label: "Deductions", data: series.map((s) => s.deductions), backgroundColor: "#F59E0B" },
            { label: "Net Payable", data: series.map((s) => s.net), backgroundColor: "#10B981" },
        ],
    };
});

const payrollBarOptions = {
    responsive: true,
    maintainAspectRatio: false,
    scales: { y: { beginAtZero: true } },
};

const payrollStageDonutData = computed(() => {
    const st = props.payrollData?.stageBreakdown ?? { initialized: 0, pending: 0, approved: 0, published: 0 };
    return {
        labels: ["Initialized", "Pending Approval", "Approved", "Published"],
        datasets: [{ data: [st.initialized, st.pending, st.approved, st.published], backgroundColor: ["#94A3B8", "#F59E0B", "#0EA5E9", "#10B981"] }],
    };
});

const payrollStageBadge = (stage) => {
    switch (stage) {
        case "published":
            return "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300";
        case "approved":
            return "bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300";
        case "pending_l1":
        case "pending_l2":
            return "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300";
        default:
            return "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300";
    }
};

const formatStageLabel = (stage) => {
    const map = {
        initialized: "Initialized",
        pending_l1: "Pending L1",
        pending_l2: "Pending L2",
        approved: "Approved",
        published: "Published",
    };
    return map[stage] ?? stage;
};
</script>

<template>
    <LayoutAuthenticated>
        <Head title="HRMS Dashboard" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiViewDashboard" title="HRMS Dashboard" main>
                <div v-if="activeTab === 'attendance' && attendanceData" class="flex flex-wrap gap-2">
                    <BaseButton
                        :icon="mdiMapMarkerRadius"
                        :label="`Employee GEO (${attendanceData.geoPunches.length})`"
                        color="info"
                        small
                        @click="scrollToGeo"
                    />
                    <BaseButton
                        :href="route('hrms.attendance.dashboard.export', attExportParams)"
                        :icon="mdiDownload"
                        label="Export KPI"
                        color="success"
                        small
                    />
                </div>
                <div v-else-if="activeTab === 'payroll'" class="flex flex-wrap gap-2">
                    <BaseButton :href="route('hrms.payroll.payruns')" :icon="mdiOpenInNew" label="Manage PayRuns" color="info" small />
                </div>
            </SectionTitleLineWithButton>

            <!-- Unified Tabs -->
            <div class="mb-5 border-b border-slate-200 dark:border-slate-700 flex flex-wrap gap-1">
                <button
                    v-for="tab in visibleTabs"
                    :key="tab.key"
                    type="button"
                    @click="switchTab(tab.key)"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-t-lg border-b-2 transition"
                    :class="
                        activeTab === tab.key
                            ? 'border-sky-600 text-sky-600 dark:text-sky-400 bg-white dark:bg-slate-900'
                            : 'border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/60'
                    "
                >
                    <BaseIcon :path="tab.icon" size="18" />
                    <span>{{ tab.label }}</span>
                </button>
            </div>

            <!-- ==================== ATTENDANCE TAB ==================== -->
            <div v-if="activeTab === 'attendance' && attendanceData">
                <CardBox class="mb-4">
                    <div class="grid grid-cols-2 md:grid-cols-7 gap-3">
                        <input v-model="attFilter.date" type="date" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                        <select v-model="attFilter.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Companies</option>
                            <option v-for="c in attendanceData.orgOptions.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <select v-model="attFilter.department_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Departments</option>
                            <option v-for="d in attFilteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                        <select v-model="attFilter.section_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Sections</option>
                            <option v-for="s in attendanceData.orgOptions.sections" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                        <select v-model="attFilter.designation_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Designations</option>
                            <option v-for="d in attendanceData.orgOptions.designations" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                        <select v-model="attFilter.category_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Categories</option>
                            <option v-for="c in attendanceData.orgOptions.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <BaseButton label="Apply" color="info" @click="applyAttendanceFilters" />
                    </div>
                </CardBox>

                <div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-6">
                    <CardBox class="cursor-pointer hover:ring-1 hover:ring-emerald-400 transition" @click="openRosterModal('present')">
                        <div class="text-xs text-slate-500 uppercase">Present</div>
                        <div class="text-2xl font-bold text-emerald-600">{{ attendanceData.kpis.present }} / {{ attendanceData.kpis.headcount }}</div>
                        <div class="text-xs text-slate-500">{{ attendanceData.kpis.attendance_rate }}% | On Time: {{ attendanceData.kpis.on_time }}</div>
                    </CardBox>
                    <CardBox class="cursor-pointer hover:ring-1 hover:ring-rose-400 transition" @click="openRosterModal('absent')">
                        <div class="text-xs text-slate-500 uppercase">Absent</div>
                        <div class="text-2xl font-bold text-rose-600">{{ attendanceData.kpis.absent }}</div>
                    </CardBox>
                    <CardBox class="cursor-pointer hover:ring-1 hover:ring-sky-400 transition" @click="openRosterModal('on_leave')">
                        <div class="text-xs text-slate-500 uppercase">On Leave</div>
                        <div class="text-2xl font-bold text-sky-600">{{ attendanceData.kpis.on_leave }}</div>
                    </CardBox>
                    <CardBox class="cursor-pointer hover:ring-1 hover:ring-amber-400 transition" @click="openRosterModal('late')">
                        <div class="text-xs text-slate-500 uppercase">Late Arrivals</div>
                        <div class="text-2xl font-bold text-amber-600">{{ attendanceData.kpis.late }}</div>
                    </CardBox>
                    <CardBox class="cursor-pointer hover:ring-1 hover:ring-indigo-400 transition" @click="openRosterModal('early_out')">
                        <div class="text-xs text-slate-500 uppercase">Early Out</div>
                        <div class="text-2xl font-bold text-indigo-600">{{ attendanceData.kpis.early_out }}</div>
                    </CardBox>
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">Pending Approvals</div>
                        <div class="text-2xl font-bold">{{ attendanceData.kpis.pending_approvals }}</div>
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
                            >
                                Total: {{ attendanceData.kpis.headcount }}
                            </button>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Click any slice or pill below to view the employee list.</p>
                        <div class="h-44 cursor-pointer">
                            <Doughnut :data="attDonutData" :options="attDonutOptions" />
                        </div>
                        <div class="mt-2 flex flex-wrap justify-center gap-2 text-xs">
                            <button type="button" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold" @click="openRosterModal('present')">
                                Present: {{ attendanceData.kpis.present }}
                            </button>
                            <button type="button" class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-semibold" @click="openRosterModal('absent')">
                                Absent: {{ attendanceData.kpis.absent }}
                            </button>
                            <button type="button" class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-semibold" @click="openRosterModal('on_leave')">
                                On Leave: {{ attendanceData.kpis.on_leave }}
                            </button>
                        </div>
                        <div class="mt-3 text-xs text-slate-500 flex justify-around border-t pt-2">
                            <span>Male: {{ attendanceData.genderBreakdown.male }}</span>
                            <span>Female: {{ attendanceData.genderBreakdown.female }}</span>
                            <span>Other: {{ attendanceData.genderBreakdown.other }}</span>
                        </div>
                    </CardBox>
                </div>

                <CardBox id="employee-geo-section" has-table class="mb-6">
                    <div class="p-3 font-bold border-b dark:border-slate-700 flex items-center justify-between">
                        <span>Employee GEO Punch Log ({{ attendanceData.geoPunches.length }})</span>
                        <span class="text-xs font-normal text-slate-500">Attendance Lat/Lng, Google Maps Link &amp; Geofence Status for {{ attendanceData.date }}</span>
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
                                <tr v-if="attendanceData.geoPunches.length === 0">
                                    <td colspan="10" class="p-4 text-center text-slate-500">No attendance punches recorded for {{ attendanceData.date }}.</td>
                                </tr>
                                <tr v-for="g in attendanceData.geoPunches" :key="g.id" class="border-b dark:border-slate-800">
                                    <td class="p-2 font-mono">{{ g.emp_code }}</td>
                                    <td class="p-2">{{ g.full_name }}</td>
                                    <td class="p-2">{{ g.work_location }}</td>
                                    <td class="p-2 uppercase text-xs font-semibold">{{ g.direction }} ({{ g.channel }})</td>
                                    <td class="p-2 font-mono">{{ g.punched_at }}</td>
                                    <td class="p-2 font-mono text-xs">{{ g.latitude && g.longitude ? `${g.latitude}, ${g.longitude}` : '-' }}</td>
                                    <td class="p-2">
                                        <a v-if="g.google_maps_url" :href="g.google_maps_url" target="_blank" rel="noopener noreferrer" class="text-sky-600 hover:underline font-semibold text-xs">
                                            Open Google Map
                                        </a>
                                        <span v-else class="text-xs text-slate-400">-</span>
                                    </td>
                                    <td class="p-2 text-xs">{{ g.distance_meters != null ? `${g.distance_meters}m` : '-' }}</td>
                                    <td class="p-2">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-xs font-semibold"
                                            :class="g.geofence_status === 'Inside Geofence' ? 'bg-emerald-100 text-emerald-800' : g.geofence_status === 'Outside Geofence' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ g.geofence_status }}
                                        </span>
                                    </td>
                                    <td class="p-2">
                                        <button v-if="g.selfie_url" type="button" class="group inline-flex items-center gap-2 focus:outline-none" @click="openSelfieModal(g)">
                                            <img :src="g.selfie_url" :alt="`Selfie - ${g.full_name}`" class="h-10 w-10 rounded object-cover border border-slate-300 dark:border-slate-600" loading="lazy" />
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
                        <div class="p-3 font-bold border-b dark:border-slate-700">Absent Today Roster ({{ attendanceData.absentRoster.length }})</div>
                        <table class="w-full text-sm">
                            <thead><tr class="border-b dark:border-slate-700 text-left"><th class="p-2">Code</th><th class="p-2">Name</th><th class="p-2">Dept</th></tr></thead>
                            <tbody>
                                <tr v-for="a in attendanceData.absentRoster.slice(0, 20)" :key="a.id" class="border-b dark:border-slate-800">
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
                                <tr v-for="l in attendanceData.lateComers" :key="l.emp_code" class="border-b dark:border-slate-800">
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
            </div>

            <!-- ==================== LEAVE TAB ==================== -->
            <div v-else-if="activeTab === 'leave' && leaveData">
                <CardBox class="mb-4">
                    <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
                        <select v-model="leaveFilter.month" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option v-for="(label, idx) in monthNames" :key="idx + 1" :value="idx + 1">{{ label }}</option>
                        </select>
                        <input v-model="leaveFilter.year" type="number" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                        <select v-model="leaveFilter.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Companies</option>
                            <option v-for="c in leaveData.orgOptions.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <select v-model="leaveFilter.department_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Departments</option>
                            <option v-for="d in leaveFilteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                        <select v-model="leaveFilter.trend_range" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="weekly">Weekly Trends</option>
                            <option value="monthly">Monthly Trends</option>
                            <option value="yearly">Yearly (FY) Trends</option>
                        </select>
                        <BaseButton label="Apply" color="info" @click="applyLeaveFilters" />
                    </div>
                </CardBox>

                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                    <CardBox><div class="text-xs text-slate-500 uppercase">Pending Approvals</div><div class="text-2xl font-bold text-amber-600">{{ leaveData.pendingApprovals }}</div></CardBox>
                    <CardBox><div class="text-xs text-slate-500 uppercase">Total Leaves Taken</div><div class="text-2xl font-bold text-sky-600">{{ leaveData.trends.total_leaves_taken }}</div></CardBox>
                    <CardBox><div class="text-xs text-slate-500 uppercase">Peak Day</div><div class="text-lg font-bold">{{ leaveData.trends.peak_day }}</div></CardBox>
                    <CardBox><div class="text-xs text-slate-500 uppercase">Full Day</div><div class="text-2xl font-bold text-emerald-600">{{ leaveData.trends.full_day_count }}</div></CardBox>
                    <CardBox><div class="text-xs text-slate-500 uppercase">Half Day</div><div class="text-2xl font-bold text-indigo-600">{{ leaveData.trends.half_day_count }}</div></CardBox>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <CardBox class="lg:col-span-2">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="font-bold">Leaves for the Month</h3>
                            <span class="text-xs text-slate-500">Click any bar to view employee list</span>
                        </div>
                        <div class="h-64 cursor-pointer"><Bar :data="leaveChartData" :options="leaveChartOptions" /></div>

                        <div v-if="daysWithLeaves.length" class="mt-4 border-t dark:border-slate-700 pt-3">
                            <div class="text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                                Leave Roster for {{ monthNames[(leaveData.month || 1) - 1] }} {{ leaveData.year }}
                            </div>
                            <div class="space-y-1 max-h-40 overflow-y-auto text-xs">
                                <div v-for="d in daysWithLeaves" :key="d.date" class="flex flex-wrap items-center gap-2">
                                    <button type="button" class="font-mono font-semibold text-sky-600 hover:underline w-24 text-left" @click="openLeaveDayModal(d)">
                                        {{ d.date }}
                                    </button>
                                    <span class="text-slate-600 dark:text-slate-300">
                                        {{ d.employees.map((e) => `${e.full_name} (${e.leave_type})`).join(", ") }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </CardBox>
                    <CardBox>
                        <h3 class="font-bold mb-3">Employees On Leave Today by Type</h3>
                        <div v-for="grp in leaveData.employeesByLeaveType" :key="grp.leave_type" class="mb-3 p-2 rounded bg-slate-50 dark:bg-slate-800">
                            <div class="font-bold text-sm">{{ grp.leave_type }} ({{ grp.count }})</div>
                            <div class="text-xs text-slate-500">{{ grp.employees.join(', ') }}</div>
                        </div>
                        <div v-if="leaveData.employeesByLeaveType.length === 0" class="text-sm text-slate-500">No employees on leave today.</div>
                    </CardBox>
                </div>
            </div>

            <!-- ==================== PAYROLL TAB ==================== -->
            <div v-else-if="activeTab === 'payroll' && payrollData">
                <CardBox class="mb-4">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <input v-model="payrollFilter.year" type="number" class="rounded border-slate-300 dark:bg-slate-800 text-sm" placeholder="Year" />
                        <select v-model="payrollFilter.company_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Companies</option>
                            <option v-for="c in payrollData.orgOptions.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                        <select v-model="payrollFilter.pay_group_id" class="rounded border-slate-300 dark:bg-slate-800 text-sm">
                            <option value="">All Pay Groups</option>
                            <option v-for="g in payrollFilteredGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                        <BaseButton label="Apply" color="info" @click="applyPayrollFilters" />
                    </div>
                </CardBox>

                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">Total Net Payable</div>
                        <div class="text-2xl font-bold text-emerald-600">{{ formatCurrency(payrollData.kpis.total_net) }}</div>
                        <div class="text-xs text-slate-500">Gross: {{ formatCurrency(payrollData.kpis.total_gross) }}</div>
                    </CardBox>
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">Total Deductions</div>
                        <div class="text-2xl font-bold text-amber-600">{{ formatCurrency(payrollData.kpis.total_deductions) }}</div>
                    </CardBox>
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">PayRuns ({{ payrollData.year }})</div>
                        <div class="text-2xl font-bold">{{ payrollData.kpis.total_runs }}</div>
                        <div class="text-xs text-slate-500">Published: {{ payrollData.kpis.published_runs }} | Pending: {{ payrollData.kpis.pending_runs }}</div>
                    </CardBox>
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">Pending E-Claims</div>
                        <div class="text-2xl font-bold text-sky-600">{{ payrollData.kpis.pending_claims_count }}</div>
                        <div class="text-xs text-slate-500">{{ formatCurrency(payrollData.kpis.pending_claims_amount) }}</div>
                    </CardBox>
                    <CardBox>
                        <div class="text-xs text-slate-500 uppercase">Active Loans</div>
                        <div class="text-2xl font-bold text-indigo-600">{{ payrollData.kpis.active_loans_count }}</div>
                        <div class="text-xs text-slate-500">Out: {{ formatCurrency(payrollData.kpis.active_loans_outstanding) }}</div>
                    </CardBox>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
                    <CardBox class="lg:col-span-2">
                        <h3 class="font-bold mb-3">Monthly Payroll Trend ({{ payrollData.year }})</h3>
                        <div class="h-64">
                            <Bar :data="payrollBarData" :options="payrollBarOptions" />
                        </div>
                    </CardBox>
                    <CardBox>
                        <h3 class="font-bold mb-3">PayRun Stages</h3>
                        <div class="h-56">
                            <Doughnut :data="payrollStageDonutData" :options="{ responsive: true, maintainAspectRatio: false }" />
                        </div>
                    </CardBox>
                </div>

                <CardBox has-table>
                    <div class="p-3 font-bold border-b dark:border-slate-700 flex items-center justify-between">
                        <span>Recent PayRuns ({{ payrollData.year }})</span>
                        <Link :href="route('hrms.payroll.payruns')" class="text-xs text-sky-600 hover:underline font-semibold">View All</Link>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b dark:border-slate-700 text-left">
                                    <th class="p-2.5">Run Code</th>
                                    <th class="p-2.5">Pay Group</th>
                                    <th class="p-2.5">Cycle</th>
                                    <th class="p-2.5">Period</th>
                                    <th class="p-2.5 text-right">Gross</th>
                                    <th class="p-2.5 text-right">Deductions</th>
                                    <th class="p-2.5 text-right">Net Payable</th>
                                    <th class="p-2.5">Stage</th>
                                    <th class="p-2.5">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="payrollData.recentPayRuns.length === 0">
                                    <td colspan="9" class="p-6 text-center text-slate-500">No pay runs found for {{ payrollData.year }}.</td>
                                </tr>
                                <tr v-for="pr in payrollData.recentPayRuns" :key="pr.id" class="border-b dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="p-2.5 font-mono font-semibold">{{ pr.run_code }}</td>
                                    <td class="p-2.5">{{ pr.pay_group_name }}</td>
                                    <td class="p-2.5 capitalize">{{ pr.pay_frequency }}</td>
                                    <td class="p-2.5 text-xs font-mono">{{ pr.period_start }} → {{ pr.period_end }}</td>
                                    <td class="p-2.5 text-right font-mono">{{ formatCurrency(pr.total_gross) }}</td>
                                    <td class="p-2.5 text-right font-mono">{{ formatCurrency(pr.total_deductions) }}</td>
                                    <td class="p-2.5 text-right font-mono font-bold text-emerald-600">{{ formatCurrency(pr.total_net) }}</td>
                                    <td class="p-2.5">
                                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold" :class="payrollStageBadge(pr.stage)">
                                            {{ formatStageLabel(pr.stage) }}
                                        </span>
                                    </td>
                                    <td class="p-2.5">
                                        <Link :href="route('hrms.payroll.payruns.show', pr.id)" class="text-sky-600 hover:underline text-xs font-semibold">Open</Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardBox>
            </div>
        </SectionMain>

        <!-- Full-width Attendance Roster Modal -->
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
                    >
                        ×
                    </button>
                </div>

                <select v-if="modalShiftOptions.length > 0" v-model="modalShiftFilter" class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8">
                    <option value="">All Shifts</option>
                    <option v-for="s in modalShiftOptions" :key="s.code" :value="s.code">{{ s.label }}</option>
                </select>

                <select v-if="modalDepartmentOptions.length > 0" v-model="modalDepartmentFilter" class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8">
                    <option value="">All Departments</option>
                    <option v-for="dept in modalDepartmentOptions" :key="dept" :value="dept">{{ dept }}</option>
                </select>

                <select v-if="modalStatusOptions.length > 0" v-model="modalStatusFilter" class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8">
                    <option value="">All Status</option>
                    <option v-for="st in modalStatusOptions" :key="st" :value="st">{{ st }}</option>
                </select>

                <BaseButton v-if="hasActiveModalFilters" label="Clear Filters" color="whiteDark" small @click="resetModalFilters" />
            </div>

            <div class="max-h-[60vh] overflow-auto rounded border border-slate-200 dark:border-slate-700">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                        <tr class="border-b dark:border-slate-700 text-left">
                            <th class="p-2.5 w-10">#</th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('emp_code')">Emp Code <span class="text-xs opacity-60">{{ sortIndicator('emp_code') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('full_name')">Employee Name <span class="text-xs opacity-60">{{ sortIndicator('full_name') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('department')">Department <span class="text-xs opacity-60">{{ sortIndicator('department') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('shift_code')">Shift <span class="text-xs opacity-60">{{ sortIndicator('shift_code') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('display_status')">Status <span class="text-xs opacity-60">{{ sortIndicator('display_status') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('in_time')">Time In <span class="text-xs opacity-60">{{ sortIndicator('in_time') }}</span></th>
                            <th class="p-2.5 cursor-pointer select-none whitespace-nowrap" @click="toggleModalSort('out_time')">Time Out <span class="text-xs opacity-60">{{ sortIndicator('out_time') }}</span></th>
                            <th class="p-2.5 whitespace-nowrap">Worked / Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="filteredRosterRows.length === 0">
                            <td colspan="9" class="p-6 text-center text-slate-500">
                                {{ hasActiveModalFilters ? 'No employees match the current search/filter criteria.' : 'No employees in this category.' }}
                            </td>
                        </tr>
                        <tr v-for="(row, idx) in filteredRosterRows" :key="row.id" class="border-b dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/60">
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

        <!-- Full-width Leave Day Modal -->
        <CardBoxModal
            v-model="leaveDayModalActive"
            :title="selectedLeaveDay ? `Employees on Leave — ${selectedLeaveDay.date} (${filteredLeaveDayEmployees.length})` : 'Employees on Leave'"
            has-cancel
            full-width
        >
            <div class="flex flex-col sm:flex-row gap-2 pb-2 border-b dark:border-slate-700">
                <input
                    v-model="leaveDaySearch"
                    type="text"
                    placeholder="Search Emp Code, Name, Leave Type..."
                    class="flex-1 rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 px-3 py-1.5 text-sm"
                />
                <select v-if="leaveDayTypeOptions.length > 0" v-model="leaveDayTypeFilter" class="rounded border border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-sm py-1.5 pr-8">
                    <option value="">All Leave Types</option>
                    <option v-for="t in leaveDayTypeOptions" :key="t" :value="t">{{ t }}</option>
                </select>
            </div>
            <div class="max-h-[60vh] overflow-auto rounded border border-slate-200 dark:border-slate-700">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-slate-100 dark:bg-slate-800">
                        <tr class="border-b dark:border-slate-700 text-left">
                            <th class="p-2.5 w-10">#</th>
                            <th class="p-2.5">Emp Code</th>
                            <th class="p-2.5">Employee Name</th>
                            <th class="p-2.5">Leave Type</th>
                            <th class="p-2.5">Mode</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="filteredLeaveDayEmployees.length === 0">
                            <td colspan="5" class="p-6 text-center text-slate-500">No employees on leave matching your filter.</td>
                        </tr>
                        <tr v-for="(e, idx) in filteredLeaveDayEmployees" :key="e.id" class="border-b dark:border-slate-800">
                            <td class="p-2.5 text-xs text-slate-500">{{ idx + 1 }}</td>
                            <td class="p-2.5 font-mono text-xs">{{ e.emp_code }}</td>
                            <td class="p-2.5 font-semibold">{{ e.full_name }}</td>
                            <td class="p-2.5">{{ e.leave_type }}</td>
                            <td class="p-2.5 capitalize text-xs">{{ e.day_mode ?? 'full' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template #footer>
                <div class="flex justify-end">
                    <BaseButton label="Close" color="info" @click="leaveDayModalActive = false" />
                </div>
            </template>
        </CardBoxModal>

        <!-- Attendance Selfie Modal -->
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
