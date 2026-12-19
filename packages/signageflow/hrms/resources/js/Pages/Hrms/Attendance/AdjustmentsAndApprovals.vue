<script setup>
import { computed, ref } from "vue";
import { Head, useForm, usePage, router } from "@inertiajs/vue3";
import {
    mdiClipboardCheckOutline,
    mdiAlert,
    mdiPackageVariantPlus,
    mdiCheck,
    mdiClose,
    mdiCoffee,
    mdiCalculator,
    mdiPencil,
} from "@mdi/js";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import CardBoxModal from "@/components/CardBoxModal.vue";
import BaseButton from "@/components/BaseButton.vue";
import NotificationBar from "@/components/NotificationBar.vue";
import FormField from "@/components/FormField.vue";
import FormControl from "@/components/FormControl.vue";
import Table from "@/components/DataTable/Table.vue";
import { can } from "@/utils/permissions";

const message = computed(() => usePage().props.flash.message);
const msgType = computed(() => usePage().props.flash.msg_type ?? "warning");

const props = defineProps({
    tab: String,
    date: String,
    month: Number,
    year: Number,
    departments: Array,
    employees: Array,
    records: Object,
    resourceNeo: Object,
});

const tabs = [
    { key: "adjust", label: "Manual Adjustments" },
    { key: "regularization", label: "Regularization Approvals" },
    { key: "ot", label: "OT Approvals" },
    { key: "allowances", label: "Attendance Allowances" },
];

const selectedDate = ref(props.date);
const isAdjustModalActive = ref(false);
const isBreakModalActive = ref(false);
const breakTargetDayId = ref(null);

const formatHM = (mins) => {
    const m = Math.max(0, Number(mins || 0));
    const hh = String(Math.floor(m / 60)).padStart(2, "0");
    const mm = String(m % 60).padStart(2, "0");
    return `${hh}:${mm}`;
};

const formatTime = (val) => {
    if (!val) return "-";
    if (/^\d{2}:\d{2}(:\d{2})?$/.test(val)) return val.slice(0, 5);
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return String(val).slice(11, 16) || "-";
    return `${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
};

const formatDate = (val) => {
    if (!val) return "-";
    if (/^\d{4}-\d{2}-\d{2}$/.test(val)) return val;
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return String(val).slice(0, 10) || "-";
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
};

// Reject & Modify Modals for Regularization, OT, and Allowances
const isRegRejectModalActive = ref(false);
const isRegModifyModalActive = ref(false);
const regTarget = ref(null);
const regRejectForm = useForm({ rejection_reason: "" });
const regModifyForm = useForm({
    approval_status: "approved",
    requested_in_time: "",
    requested_out_time: "",
    rejection_reason: "",
});

const openRegRejectModal = (row) => {
    regTarget.value = row;
    regRejectForm.rejection_reason = "";
    isRegRejectModalActive.value = true;
};
const submitRegReject = () => {
    if (!regTarget.value) return;
    regRejectForm.transform((d) => ({ action: "reject", rejection_reason: d.rejection_reason }))
        .post(route("hrms.attendance.requests.act", regTarget.value.id), {
            preserveScroll: true,
            onSuccess: () => { isRegRejectModalActive.value = false; },
        });
};
const openRegModifyModal = (row) => {
    regTarget.value = row;
    regModifyForm.approval_status = row.approval_status === "rejected" ? "approved" : "rejected";
    regModifyForm.requested_in_time = row.requested_in_at ? row.requested_in_at.slice(11, 16) : "";
    regModifyForm.requested_out_time = row.requested_out_at ? row.requested_out_at.slice(11, 16) : "";
    regModifyForm.rejection_reason = row.rejection_reason || "";
    isRegModifyModalActive.value = true;
};
const submitRegModify = () => {
    if (!regTarget.value) return;
    regModifyForm.post(route("hrms.attendance.requests.modify", regTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => { isRegModifyModalActive.value = false; },
    });
};

const isOtModalActive = ref(false);
const otTarget = ref(null);
const otForm = useForm({
    action: "approve",
    approved_ot_hm: "00:00",
    remarks: "",
});
const openOtModal = (row, action = "approve") => {
    otTarget.value = row;
    otForm.action = action;
    const mins = row.approved_ot_minutes > 0 ? row.approved_ot_minutes : row.computed_ot_minutes;
    otForm.approved_ot_hm = formatHM(mins);
    otForm.remarks = row.remarks || "";
    isOtModalActive.value = true;
};
const submitOt = () => {
    if (!otTarget.value) return;
    otForm.post(route("hrms.attendance.ot.act", otTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => { isOtModalActive.value = false; },
    });
};

const isAlwRejectModalActive = ref(false);
const isAlwModifyModalActive = ref(false);
const alwTarget = ref(null);
const alwRejectForm = useForm({ rejection_reason: "" });
const alwModifyForm = useForm({
    status: "approved",
    computed_amount: 0,
    rejection_reason: "",
});
const openAlwRejectModal = (row) => {
    alwTarget.value = row;
    alwRejectForm.rejection_reason = "";
    isAlwRejectModalActive.value = true;
};
const submitAlwReject = () => {
    if (!alwTarget.value) return;
    alwRejectForm.transform((d) => ({ status: "rejected", rejection_reason: d.rejection_reason }))
        .post(route("hrms.attendance.allowances.approve", alwTarget.value.id), {
            preserveScroll: true,
            onSuccess: () => { isAlwRejectModalActive.value = false; },
        });
};
const openAlwModifyModal = (row) => {
    alwTarget.value = row;
    alwModifyForm.status = row.status === "rejected" ? "approved" : "rejected";
    alwModifyForm.computed_amount = row.computed_amount;
    alwModifyForm.rejection_reason = row.rejection_reason || "";
    isAlwModifyModalActive.value = true;
};
const submitAlwModify = () => {
    if (!alwTarget.value) return;
    alwModifyForm.post(route("hrms.attendance.allowances.modify", alwTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => { isAlwModifyModalActive.value = false; },
    });
};

const toOpt = (items, labelFn = (x) => x.name, emptyLabel = "-- Select --") => [
    { id: "", label: emptyLabel },
    ...(items || []).map((x) => ({ id: x.id, label: labelFn(x) })),
];
const empOpts = computed(() => toOpt(props.employees, (e) => `${e.emp_code} - ${e.full_name}`));
const deptOpts = computed(() => toOpt(props.departments, (d) => d.name, "All Departments"));
const modeOpts = [
    { id: "individual", label: "By Individual" },
    { id: "department", label: "By Department" },
    { id: "filters", label: "Update By Filters" },
    { id: "bulk", label: "Staff Bulk Attendance" },
];
const statusOpts = [
    { id: "", label: "Auto-calculate Status" },
    { id: "present", label: "Present" },
    { id: "half_day", label: "Half Day" },
    { id: "absent", label: "Absent" },
];
const unwrap = (val) => (val && typeof val === "object" ? val.id : val) || null;

const adjForm = useForm({
    mode: modeOpts[0],
    attendance_date: props.date,
    employee_id: empOpts.value[0],
    department_id: deptOpts.value[0],
    in_time: "",
    out_time: "",
    status_override: statusOpts[0],
    notes: "",
});

const breakForm = useForm({
    adjusted_break_minutes: 60,
    reason: "",
});

const switchTab = (key) => {
    router.get(route("hrms.attendance.adjustments"), {
        tab: key,
        date: selectedDate.value,
        month: props.month,
        year: props.year,
    }, { preserveState: false });
};

const changeDate = () => {
    router.get(route("hrms.attendance.adjustments"), {
        tab: props.tab,
        date: selectedDate.value,
        month: props.month,
        year: props.year,
    }, { preserveState: false });
};

const submitAdjust = () => {
    adjForm.transform((d) => ({
        ...d,
        mode: unwrap(d.mode),
        employee_id: unwrap(d.employee_id),
        department_id: unwrap(d.department_id),
        status_override: unwrap(d.status_override),
    })).post(route("hrms.attendance.adjustments.apply"), {
        preserveScroll: true,
        onSuccess: () => {
            isAdjustModalActive.value = false;
        },
    });
};

const openBreakModal = (day) => {
    breakTargetDayId.value = day.id;
    breakForm.adjusted_break_minutes = day.break_minutes ?? 60;
    breakForm.reason = "";
    isBreakModalActive.value = true;
};

const submitBreak = () => {
    if (!breakTargetDayId.value) return;
    breakForm.post(route("hrms.attendance.days.break", breakTargetDayId.value), {
        preserveScroll: true,
        onSuccess: () => {
            isBreakModalActive.value = false;
            breakTargetDayId.value = null;
        },
    });
};
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Attendance Adjustments & Approvals" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiClipboardCheckOutline" title="Attendance Adjustments, OT & Approvals" main>
                <div class="flex flex-wrap items-center">
                    <BaseButton
                        v-if="tab === 'adjust' && can('hrmsAttendance_edit')"
                        class="m-1"
                        :icon="mdiPackageVariantPlus"
                        color="success"
                        rounded-full
                        small
                        label="Manual Adjustment"
                        @click="isAdjustModalActive = true"
                    />
                    <BaseButton
                        v-if="tab === 'allowances' && can('hrmsAttendance_approve')"
                        class="m-1"
                        :icon="mdiCalculator"
                        color="info"
                        rounded-full
                        small
                        label="Compute Monthly Eligibility"
                        @click="router.post(route('hrms.attendance.allowances.compute'), { year, month })"
                    />
                </div>
            </SectionTitleLineWithButton>

            <NotificationBar
                v-if="message"
                @closed="usePage().props.flash.message = ''"
                :color="msgType"
                :icon="mdiAlert"
                :outline="true"
            >
                {{ message }}
            </NotificationBar>

            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div class="flex flex-wrap gap-2">
                    <BaseButton
                        v-for="t in tabs"
                        :key="t.key"
                        :label="t.label"
                        :color="tab === t.key ? 'info' : 'white'"
                        :outline="tab !== t.key"
                        small
                        rounded-full
                        @click="switchTab(t.key)"
                    />
                </div>
                <div v-if="tab === 'adjust'" class="flex items-center gap-2 text-sm">
                    <label class="font-semibold">Date:</label>
                    <input v-model="selectedDate" type="date" @change="changeDate" class="rounded border-slate-300 dark:bg-slate-800 text-sm" />
                </div>
            </div>

            <CardBox has-table>
                <Table :resource="records" :resourceNeo="resourceNeo">
                    <template #cell(attendance_date)="{ item: r }">
                        <span>{{ formatDate(r.attendance_date) }}</span>
                    </template>
                    <template #cell(status)="{ item: r }">
                        <span class="uppercase text-xs font-bold">{{ r.status }}</span>
                    </template>
                    <template #cell(approval_status)="{ item: r }">
                        <span class="uppercase text-xs font-bold">{{ r.approval_status }}</span>
                    </template>
                    <template #cell(first_in_at)="{ item: r }">
                        <span class="font-mono">{{ formatTime(r.first_in_at) }}</span>
                    </template>
                    <template #cell(last_out_at)="{ item: r }">
                        <span class="font-mono">{{ formatTime(r.last_out_at) }}</span>
                    </template>
                    <template #cell(worked_minutes)="{ item: r }">
                        <span class="font-mono">{{ formatHM(r.worked_minutes) }}</span>
                    </template>
                    <template #cell(break_minutes)="{ item: r }">
                        <span class="font-mono">{{ formatHM(r.break_minutes) }}</span>
                    </template>
                    <template #cell(computed_ot_minutes)="{ item: r }">
                        <span class="font-mono">{{ formatHM(r.computed_ot_minutes) }}</span>
                    </template>
                    <template #cell(approved_ot_minutes)="{ item: r }">
                        <span class="font-mono">{{ formatHM(r.approved_ot_minutes) }}</span>
                    </template>
                    <template #cell(rejection_reason)="{ item: r }">
                        <span class="text-xs text-rose-600">{{ r.rejection_reason || "-" }}</span>
                    </template>
                    <template #cell(is_eligible)="{ item: r }">
                        <span>{{ r.is_eligible ? "Yes" : "No" }}</span>
                    </template>
                    <template #cell(computed_amount)="{ item: r }">
                        <span>₹{{ r.computed_amount }}</span>
                    </template>
                    <template #cell(actions)="{ item: r }">
                        <template v-if="tab === 'adjust' && can('hrmsAttendance_edit')">
                            <BaseButton color="info" :icon="mdiCoffee" small label="Break" @click="openBreakModal(r)" />
                        </template>
                        <template v-else-if="tab === 'regularization' && can('hrmsAttendance_approve')">
                            <div v-if="r.approval_status?.startsWith('pending')" class="flex gap-2">
                                <BaseButton color="success" :icon="mdiCheck" small @click="router.post(route('hrms.attendance.requests.act', r.id), { action: 'approve' })" />
                                <BaseButton color="danger" :icon="mdiClose" small @click="openRegRejectModal(r)" />
                            </div>
                            <BaseButton
                                v-else-if="r.approval_status === 'rejected' || r.approval_status === 'approved'"
                                color="warning"
                                :icon="mdiPencil"
                                small
                                label="Modify"
                                @click="openRegModifyModal(r)"
                            />
                        </template>
                        <template v-else-if="tab === 'ot' && can('hrmsAttendance_approve')">
                            <div v-if="r.approval_status === 'pending'" class="flex gap-2">
                                <BaseButton color="success" :icon="mdiCheck" small @click="openOtModal(r, 'approve')" />
                                <BaseButton color="danger" :icon="mdiClose" small @click="openOtModal(r, 'reject')" />
                            </div>
                            <BaseButton
                                v-else
                                color="warning"
                                :icon="mdiPencil"
                                small
                                label="Modify"
                                @click="openOtModal(r, r.approval_status === 'rejected' ? 'approve' : 'reject')"
                            />
                        </template>
                        <template v-else-if="tab === 'allowances' && can('hrmsAttendance_approve')">
                            <div v-if="r.status === 'pending'" class="flex gap-2">
                                <BaseButton color="success" :icon="mdiCheck" small @click="router.post(route('hrms.attendance.allowances.approve', r.id), { status: 'approved' })" />
                                <BaseButton color="danger" :icon="mdiClose" small @click="openAlwRejectModal(r)" />
                            </div>
                            <BaseButton
                                v-else-if="r.status !== 'paid'"
                                color="warning"
                                :icon="mdiPencil"
                                small
                                label="Modify"
                                @click="openAlwModifyModal(r)"
                            />
                        </template>
                    </template>
                </Table>
            </CardBox>
        </SectionMain>

        <CardBoxModal
            v-model="isAdjustModalActive"
            title="Manual Attendance Adjustment"
            buttonLabel="Apply Adjustment"
            button="info"
            has-cancel
            @confirm="submitAdjust"
        >
            <form @submit.prevent="submitAdjust" class="space-y-3">
                <FormField label="Adjustment Mode"><FormControl v-model="adjForm.mode" :options="modeOpts" /></FormField>
                <FormField label="Date"><FormControl v-model="adjForm.attendance_date" type="date" required /></FormField>
                <FormField v-if="unwrap(adjForm.mode) === 'individual'" label="Employee">
                    <FormControl v-model="adjForm.employee_id" :options="empOpts" />
                </FormField>
                <FormField v-else label="Department">
                    <FormControl v-model="adjForm.department_id" :options="deptOpts" />
                </FormField>
                <div class="grid grid-cols-2 gap-3">
                    <FormField label="In Time"><FormControl v-model="adjForm.in_time" type="time" /></FormField>
                    <FormField label="Out Time"><FormControl v-model="adjForm.out_time" type="time" /></FormField>
                </div>
                <FormField label="Status Override"><FormControl v-model="adjForm.status_override" :options="statusOpts" /></FormField>
                <FormField label="Notes"><FormControl v-model="adjForm.notes" /></FormField>
            </form>
        </CardBoxModal>

        <CardBoxModal
            v-model="isBreakModalActive"
            title="Adjust Break Minutes"
            buttonLabel="Save Break"
            button="info"
            has-cancel
            @confirm="submitBreak"
        >
            <form @submit.prevent="submitBreak" class="space-y-3">
                <FormField label="Adjusted Break (Minutes)" :error="breakForm.errors.adjusted_break_minutes">
                    <FormControl v-model="breakForm.adjusted_break_minutes" type="number" required />
                </FormField>
                <FormField label="Reason" :error="breakForm.errors.reason">
                    <FormControl v-model="breakForm.reason" required />
                </FormField>
            </form>
        </CardBoxModal>

        <CardBoxModal v-model="isRegRejectModalActive" title="Reject Regularization Request" buttonLabel="Reject" button="danger" has-cancel @confirm="submitRegReject">
            <FormField label="Rejection Reason" required>
                <FormControl v-model="regRejectForm.rejection_reason" type="textarea" placeholder="Enter reason for rejection..." />
            </FormField>
        </CardBoxModal>

        <CardBoxModal v-model="isRegModifyModalActive" title="Modify Regularization Decision" buttonLabel="Save Changes" button="info" has-cancel @confirm="submitRegModify">
            <div class="space-y-3">
                <FormField label="Decision">
                    <select v-model="regModifyForm.approval_status" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </FormField>
                <div class="grid grid-cols-2 gap-3">
                    <FormField label="In Time (HH:MM)"><FormControl v-model="regModifyForm.requested_in_time" type="time" /></FormField>
                    <FormField label="Out Time (HH:MM)"><FormControl v-model="regModifyForm.requested_out_time" type="time" /></FormField>
                </div>
                <FormField label="Reason / Remarks">
                    <FormControl v-model="regModifyForm.rejection_reason" type="textarea" />
                </FormField>
            </div>
        </CardBoxModal>

        <CardBoxModal v-model="isOtModalActive" title="OT Approval / Modification (HH:MM)" buttonLabel="Save OT Decision" button="info" has-cancel @confirm="submitOt">
            <div class="space-y-3">
                <FormField label="Decision">
                    <select v-model="otForm.action" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                        <option value="approve">Approve</option>
                        <option value="reject">Reject</option>
                    </select>
                </FormField>
                <FormField v-if="otForm.action === 'approve'" label="Approved OT (HH:MM)" help="Format HH:MM, e.g. 02:30">
                    <FormControl v-model="otForm.approved_ot_hm" placeholder="02:30" />
                </FormField>
                <FormField label="Remarks">
                    <FormControl v-model="otForm.remarks" />
                </FormField>
            </div>
        </CardBoxModal>

        <CardBoxModal v-model="isAlwRejectModalActive" title="Reject Attendance Allowance" buttonLabel="Reject" button="danger" has-cancel @confirm="submitAlwReject">
            <FormField label="Rejection Reason" required>
                <FormControl v-model="alwRejectForm.rejection_reason" type="textarea" placeholder="Enter reason for rejection..." />
            </FormField>
        </CardBoxModal>

        <CardBoxModal v-model="isAlwModifyModalActive" title="Modify Attendance Allowance" buttonLabel="Save Changes" button="info" has-cancel @confirm="submitAlwModify">
            <div class="space-y-3">
                <FormField label="Status">
                    <select v-model="alwModifyForm.status" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                        <option value="pending">Pending</option>
                    </select>
                </FormField>
                <FormField label="Amount (₹)">
                    <FormControl v-model="alwModifyForm.computed_amount" type="number" step="0.01" />
                </FormField>
                <FormField label="Rejection Reason / Remarks">
                    <FormControl v-model="alwModifyForm.rejection_reason" type="textarea" />
                </FormField>
            </div>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
