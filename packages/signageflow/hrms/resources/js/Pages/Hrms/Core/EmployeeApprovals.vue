<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import { mdiAccountCheck, mdiCheck, mdiClose, mdiFileEdit, mdiAlert } from "@mdi/js";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import CardBoxModal from "@/components/CardBoxModal.vue";
import BaseButton from "@/components/BaseButton.vue";
import NotificationBar from "@/components/NotificationBar.vue";
import FormField from "@/components/FormField.vue";
import FormControl from "@/components/FormControl.vue";
import { can } from "@/utils/permissions";

const props = defineProps({
    employees: {
        type: Array,
        default: () => [],
    },
});

const message = computed(() => usePage().props.flash.message);
const msgType = computed(() => usePage().props.flash.msg_type ?? "warning");

const rejectModalActive = ref(false);
const targetEmployee = ref(null);
const rejectForm = useForm({
    rejection_reason: "",
});

const openRejectModal = (emp) => {
    targetEmployee.value = emp;
    rejectForm.rejection_reason = "";
    rejectModalActive.value = true;
};

const submitReject = () => {
    if (!targetEmployee.value) return;
    rejectForm.post(route("hrms.employees.rejectProfile", targetEmployee.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            rejectModalActive.value = false;
            targetEmployee.value = null;
        },
    });
};

const badgeClass = (status) => {
    if (status === "submitted") return "bg-amber-100 text-amber-800";
    if (status === "rejected") return "bg-rose-100 text-rose-800";
    return "bg-slate-100 text-slate-700";
};
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Employee Profile Approvals" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiAccountCheck" title="Employee Profile Approvals" main>
                <Link :href="route('hrms.employees.index')">
                    <BaseButton label="Back to Employees" color="white" small rounded-full />
                </Link>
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

            <CardBox has-table>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b dark:border-slate-700 text-left">
                                <th class="p-3">Emp Code</th>
                                <th class="p-3">Employee</th>
                                <th class="p-3">Company / Dept</th>
                                <th class="p-3">Contact</th>
                                <th class="p-3">Documents</th>
                                <th class="p-3">Profile Status</th>
                                <th class="p-3">Submitted At</th>
                                <th class="p-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="employees.length === 0">
                                <td colspan="8" class="p-6 text-center text-slate-500">
                                    No pending or submitted employee onboarding profiles.
                                </td>
                            </tr>
                            <tr v-for="emp in employees" :key="emp.id" class="border-b dark:border-slate-800">
                                <td class="p-3 font-mono font-semibold">{{ emp.emp_code }}</td>
                                <td class="p-3 font-semibold">{{ emp.full_name }}</td>
                                <td class="p-3">
                                    <div>{{ emp.company ?? "-" }}</div>
                                    <div class="text-xs text-slate-500">{{ emp.department ?? "-" }} • {{ emp.work_location ?? "-" }}</div>
                                </td>
                                <td class="p-3 text-xs">
                                    <div>{{ emp.phone ?? "-" }}</div>
                                    <div class="text-slate-500">{{ emp.official_email ?? "-" }}</div>
                                </td>
                                <td class="p-3 text-xs">
                                    <div class="flex flex-wrap gap-1">
                                        <span class="px-1.5 py-0.5 rounded" :class="emp.has_avatar ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'">Photo</span>
                                        <span class="px-1.5 py-0.5 rounded" :class="emp.has_aadhaar_front && emp.has_aadhaar_back ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'">Aadhaar</span>
                                        <span class="px-1.5 py-0.5 rounded" :class="emp.has_pan_card ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'">PAN</span>
                                        <span class="px-1.5 py-0.5 rounded" :class="emp.has_bank_proof ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'">Bank</span>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase" :class="badgeClass(emp.profile_status)">
                                        {{ emp.profile_status }}
                                    </span>
                                    <div v-if="emp.profile_rejection_reason" class="text-xs text-rose-600 mt-1">
                                        {{ emp.profile_rejection_reason }}
                                    </div>
                                </td>
                                <td class="p-3 text-xs">{{ emp.profile_submitted_at ?? "-" }}</td>
                                <td class="p-3">
                                    <div class="flex flex-wrap gap-2">
                                        <Link :href="route('hrms.employees.edit', emp.id)">
                                            <BaseButton color="info" :icon="mdiFileEdit" small label="Review" />
                                        </Link>
                                        <BaseButton
                                            v-if="emp.profile_status === 'submitted' && can('hrmsEmployee_approve')"
                                            color="success"
                                            :icon="mdiCheck"
                                            small
                                            label="Approve"
                                            @click="router.post(route('hrms.employees.approveProfile', emp.id), {})"
                                        />
                                        <BaseButton
                                            v-if="emp.profile_status === 'submitted' && can('hrmsEmployee_approve')"
                                            color="danger"
                                            :icon="mdiClose"
                                            small
                                            label="Reject"
                                            @click="openRejectModal(emp)"
                                        />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardBox>
        </SectionMain>

        <CardBoxModal
            v-model="rejectModalActive"
            title="Request Profile Changes"
            buttonLabel="Send Rejection"
            button="danger"
            has-cancel
            @confirm="submitReject"
        >
            <p class="text-sm mb-3">
                Enter the reason for returning <strong>{{ targetEmployee?.emp_code }} - {{ targetEmployee?.full_name }}</strong>'s profile:
            </p>
            <FormField label="Rejection Reason" required :error="rejectForm.errors.rejection_reason">
                <FormControl v-model="rejectForm.rejection_reason" type="textarea" placeholder="e.g. Aadhaar back photo is blurry, please upload clearly." />
            </FormField>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
