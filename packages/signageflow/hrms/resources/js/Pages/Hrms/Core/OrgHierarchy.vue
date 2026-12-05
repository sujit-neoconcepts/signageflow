<script setup>
import { computed, ref } from "vue";
import { Head, useForm, usePage, router } from "@inertiajs/vue3";
import {
    mdiSitemap,
    mdiPackageVariantPlus,
    mdiTrashCan,
    mdiFileEdit,
    mdiAlert,
    mdiUpload,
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
import FormCheckRadio from "@/components/FormCheckRadio.vue";
import Table from "@/components/DataTable/Table.vue";
import { can } from "@/utils/permissions";

const message = computed(() => usePage().props.flash.message);
const msgType = computed(() => usePage().props.flash.msg_type ?? "warning");

const props = defineProps({
    tab: String,
    records: Object,
    companies: Array,
    departments: Array,
    bankAccounts: Array,
    indianStates: Array,
    resourceNeo: Object,
});

const tabs = [
    { key: "company", label: "Companies", singular: "Company" },
    { key: "department", label: "Departments", singular: "Department" },
    { key: "section", label: "Sections", singular: "Section" },
    { key: "designation", label: "Designations", singular: "Designation" },
    { key: "category", label: "Categories", singular: "Category" },
    { key: "extra_classification", label: "Extra Classifications", singular: "Extra Classification" },
];

const currentTabMeta = computed(() => tabs.find((t) => t.key === props.tab) ?? tabs[1]);

const companyTypeOpts = [
    { id: "private_limited", label: "Private Limited" },
    { id: "proprietorship", label: "Proprietorship" },
    { id: "partnership_llp", label: "Partnership / LLP" },
    { id: "group_holding", label: "Group / Holding" },
];
const companyTypeLabels = Object.fromEntries(companyTypeOpts.map((o) => [o.id, o.label]));

const toOpt = (items, blankLabel = "-- Optional --") => [
    { id: "", label: blankLabel },
    ...(items || []).map((x) => ({ id: x.id, label: x.name })),
];

const companyOpts = computed(() => toOpt(props.companies));
const parentCompanyOpts = computed(() => [
    { id: "", label: "None (this is the main company)" },
    ...(props.companies || [])
        .filter((c) => !editingId.value || c.id !== editingId.value)
        .map((c) => ({ id: c.id, label: `${c.code ? c.code + " - " : ""}${c.name}` })),
]);
const deptOpts = computed(() => toOpt(props.departments));
const stateOpts = computed(() => [
    { id: "", label: "-- Select State --" },
    ...(props.indianStates || []).map((s) => ({ id: s.id, label: s.label })),
]);
const bankAccountOpts = computed(() => [
    { id: "", label: "Choose from bank master" },
    ...(props.bankAccounts || []).map((b) => ({
        id: b.id,
        label: `${b.account_name} (${b.bank_name}${b.account_number ? " · " + b.account_number.slice(-4) : ""})`,
    })),
]);
const findOpt = (opts, id) => opts.find((o) => o.id === id) || opts[0];

const isFormModalActive = ref(false);
const isDeleteModalActive = ref(false);
const editingId = ref(null);
const deletingId = ref(null);
const logoPreview = ref(null);
const signaturePreview = ref(null);

const form = useForm({
    code: "",
    name: "",
    legal_name: "",
    company_type: companyTypeOpts[0],
    parent_company_id: findOpt(parentCompanyOpts.value, ""),
    is_employer: true,
    logo: null,
    address: "",
    city: "",
    state_code: findOpt(stateOpts.value, ""),
    pin_code: "",
    phone_email: "",
    gstin: "",
    pan: "",
    tan: "",
    cin: "",
    pf_establishment_code: "",
    esi_employer_code: "",
    pt_reg_no: "",
    lwf_no: "",
    authorised_signatory_name: "",
    signatory_designation: "",
    signature: null,
    salary_bank_account_id: findOpt(bankAccountOpts.value, ""),
    company_id: findOpt(companyOpts.value, ""),
    department_id: findOpt(deptOpts.value, ""),
    level: 1,
    is_active: true,
});

const openCreateModal = () => {
    editingId.value = null;
    form.clearErrors();
    form.reset();
    form.company_type = companyTypeOpts[0];
    form.parent_company_id = findOpt(parentCompanyOpts.value, "");
    form.state_code = findOpt(stateOpts.value, "19");
    form.salary_bank_account_id = findOpt(bankAccountOpts.value, "");
    form.company_id = findOpt(companyOpts.value, "");
    form.department_id = findOpt(deptOpts.value, "");
    form.level = 1;
    form.is_employer = true;
    form.is_active = true;
    logoPreview.value = null;
    signaturePreview.value = null;
    isFormModalActive.value = true;
};

const openEditModal = (row) => {
    editingId.value = row.id;
    form.clearErrors();
    form.code = row.code ?? "";
    form.name = row.name ?? "";
    form.legal_name = row.legal_name ?? "";
    form.company_type = findOpt(companyTypeOpts, row.company_type ?? "private_limited");
    form.parent_company_id = findOpt(parentCompanyOpts.value, row.parent_company_id ?? "");
    form.is_employer = row.is_employer ?? true;
    form.logo = null;
    logoPreview.value = row.logo_url ?? null;
    form.address = row.address ?? "";
    form.city = row.city ?? "";
    form.state_code = findOpt(stateOpts.value, row.state_code ?? "");
    form.pin_code = row.pin_code ?? "";
    form.phone_email = row.phone_email ?? "";
    form.gstin = row.gstin ?? "";
    form.pan = row.pan ?? "";
    form.tan = row.tan ?? "";
    form.cin = row.cin ?? "";
    form.pf_establishment_code = row.pf_establishment_code ?? "";
    form.esi_employer_code = row.esi_employer_code ?? "";
    form.pt_reg_no = row.pt_reg_no ?? "";
    form.lwf_no = row.lwf_no ?? "";
    form.authorised_signatory_name = row.authorised_signatory_name ?? "";
    form.signatory_designation = row.signatory_designation ?? "";
    form.signature = null;
    signaturePreview.value = row.signature_url ?? null;
    form.salary_bank_account_id = findOpt(bankAccountOpts.value, row.salary_bank_account_id ?? "");
    form.company_id = findOpt(companyOpts.value, row.company_id ?? "");
    form.department_id = findOpt(deptOpts.value, row.department_id ?? "");
    form.level = row.level ?? 1;
    form.is_active = !!row.is_active;
    isFormModalActive.value = true;
};

const onFileChange = (field, previewRef, e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form[field] = file;
    previewRef.value = URL.createObjectURL(file);
};

const unwrap = (val) => (val && typeof val === "object" ? val.id : val) || null;

const gstinStateMismatch = computed(() => {
    const gstin = (form.gstin || "").trim().toUpperCase();
    const state = unwrap(form.state_code);
    if (!gstin || !state || gstin.length < 2) return false;
    return gstin.slice(0, 2) !== String(state).padStart(2, "0");
});

const submitForm = () => {
    const isCompany = props.tab === "company";
    const transformed = form.transform((data) => ({
        ...data,
        ...(isCompany ? { _method: editingId.value ? "put" : "post" } : {}),
        company_type: unwrap(data.company_type) || "private_limited",
        parent_company_id: unwrap(data.parent_company_id),
        state_code: unwrap(data.state_code),
        salary_bank_account_id: unwrap(data.salary_bank_account_id),
        company_id: unwrap(data.company_id),
        department_id: unwrap(data.department_id),
    }));

    if (isCompany) {
        const targetUrl = editingId.value
            ? route("hrms.org.update", { type: "company", id: editingId.value })
            : route("hrms.org.store", { type: "company" });

        transformed.post(targetUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isFormModalActive.value = false;
                editingId.value = null;
            },
        });
        return;
    }

    if (editingId.value) {
        transformed.put(route("hrms.org.update", { type: props.tab, id: editingId.value }), {
            preserveScroll: true,
            onSuccess: () => {
                isFormModalActive.value = false;
                editingId.value = null;
            },
        });
    } else {
        transformed.post(route("hrms.org.store", { type: props.tab }), {
            preserveScroll: true,
            onSuccess: () => {
                isFormModalActive.value = false;
            },
        });
    }
};

const confirmDelete = () => {
    if (deletingId.value) {
        router.delete(route("hrms.org.destroy", { type: props.tab, id: deletingId.value }), {
            preserveScroll: true,
            onFinish: () => {
                deletingId.value = null;
            },
        });
    }
};

const switchTab = (key) => {
    router.get(route("hrms.org.index"), { tab: key }, { preserveState: false });
};

const hasFormErrors = computed(() => Object.keys(form.errors).length > 0);
</script>

<template>
    <LayoutAuthenticated>
        <Head title="Organization Hierarchy" />
        <SectionMain>
            <SectionTitleLineWithButton :icon="mdiSitemap" title="Organization Hierarchy" main>
                <div class="flex">
                    <BaseButton
                        v-if="can('hrmsOrg_create')"
                        class="m-2"
                        :icon="mdiPackageVariantPlus"
                        color="success"
                        rounded-full
                        small
                        label="Add New"
                        @click="openCreateModal"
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

            <div class="flex flex-wrap gap-2 mb-4">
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

            <CardBox has-table>
                <Table :key="tab" :resource="records" :resourceNeo="resourceNeo">
                    <template #cell(company_type)="{ item: row }">
                        <div class="space-y-0.5">
                            <span class="text-xs font-medium text-gray-700 dark:text-gray-300">
                                {{ companyTypeLabels[row.company_type] ?? row.company_type ?? "-" }}
                            </span>
                            <div v-if="tab === 'company'">
                                <span
                                    class="inline-block px-1.5 py-0.5 rounded text-[10px] font-semibold uppercase"
                                    :class="row.is_employer ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-800'"
                                >
                                    {{ row.is_employer ? "Legal Employer" : "Non-Employer / Unit" }}
                                </span>
                            </div>
                        </div>
                    </template>
                    <template #cell(parent_name)="{ item: row }">
                        <span>{{ row.parent_name ?? "-" }}</span>
                    </template>
                    <template #cell(missing_payroll_fields)="{ item: row }">
                        <span
                            v-if="!row.missing_payroll_fields || row.missing_payroll_fields.length === 0"
                            class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-700"
                        >
                            Payroll Ready
                        </span>
                        <span
                            v-else
                            class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800"
                            :title="`Missing: ${row.missing_payroll_fields.join(', ')}`"
                        >
                            Missing: {{ row.missing_payroll_fields.join(", ") }}
                        </span>
                    </template>
                    <template #cell(is_active)="{ item: row }">
                        <span
                            class="px-2 py-0.5 rounded text-xs font-bold uppercase"
                            :class="row.is_active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-slate-200 text-slate-600'"
                        >
                            {{ row.is_active ? "Active" : "Inactive" }}
                        </span>
                    </template>
                    <template #cell(actions)="{ item: row }">
                        <BaseButton
                            v-if="can('hrmsOrg_edit')"
                            class="mr-2"
                            color="info"
                            :icon="mdiFileEdit"
                            small
                            @click="openEditModal(row)"
                        />
                        <BaseButton
                            v-if="can('hrmsOrg_delete')"
                            color="danger"
                            :icon="mdiTrashCan"
                            small
                            @click="deletingId = row.id; isDeleteModalActive = true;"
                        />
                    </template>
                </Table>
            </CardBox>
        </SectionMain>

        <CardBoxModal
            v-model="isFormModalActive"
            :title="`${editingId ? 'Edit' : 'Add'} ${currentTabMeta.singular}`"
            :buttonLabel="editingId ? 'Update' : 'Save'"
            button="info"
            :fullWidth="tab === 'company'"
            :hasFooter="tab !== 'company'"
            has-cancel
            @confirm="submitForm"
        >
            <!-- COMPANY 5-SECTION 24-FIELD FORM -->
            <form v-if="tab === 'company'" @submit.prevent="submitForm" class="space-y-4">
                <div v-if="hasFormErrors" class="rounded-lg border border-red-300 bg-red-50 p-3 text-xs text-red-700">
                    Please fix the highlighted errors before saving.
                </div>

                <div class="max-h-[70vh] overflow-y-auto pr-2 space-y-6">
                    <!-- Section 1: Basic details -->
                    <div class="border-b pb-4">
                        <h4 class="text-sm font-bold text-indigo-600 mb-3">1. Basic details</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Code" required :error="form.errors.code" help="Short unique code, e.g. JT">
                                <FormControl v-model="form.code" required placeholder="JT" maxlength="30" @input="form.code = String(form.code || '').toUpperCase()" />
                            </FormField>
                            <FormField label="Short name" required :error="form.errors.name" help="Name shown on screens">
                                <FormControl v-model="form.name" required placeholder="JT Steel Tube" />
                            </FormField>
                            <FormField label="Legal name" required :error="form.errors.legal_name" help="As on GST / PAN certificate">
                                <FormControl v-model="form.legal_name" required placeholder="JT Steel Tube Pvt Ltd" />
                            </FormField>
                            <FormField label="Company type" required :error="form.errors.company_type">
                                <FormControl v-model="form.company_type" :options="companyTypeOpts" />
                            </FormField>
                            <FormField label="Parent / group company" :error="form.errors.parent_company_id" help="Lets reports roll up the whole group">
                                <FormControl v-model="form.parent_company_id" :options="parentCompanyOpts" />
                            </FormField>
                            <FormField label="Logo" :error="form.errors.logo" help="Used on payslips and letters">
                                <div class="flex items-center gap-3">
                                    <label class="inline-flex items-center gap-2 px-3 py-2 rounded border border-gray-300 dark:border-slate-600 cursor-pointer text-xs font-medium hover:bg-slate-50 dark:hover:bg-slate-800">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24"><path fill="currentColor" :d="mdiUpload" /></svg>
                                        <span>Upload image</span>
                                        <input type="file" accept="image/*" class="hidden" @change="(e) => onFileChange('logo', logoPreview, e)" />
                                    </label>
                                    <img v-if="logoPreview" :src="logoPreview" alt="Logo preview" class="h-10 w-auto rounded border object-contain bg-white p-0.5" />
                                </div>
                            </FormField>
                            <FormField label="Legal Employer Eligibility" help="Only companies toggled ON appear in Add Employee">
                                <FormCheckRadio type="switch" v-model="form.is_employer" name="is_employer" :input-value="true" label="Employer (can hire staff & run payroll)" />
                            </FormField>
                        </div>
                    </div>

                    <!-- Section 2: Address and contact -->
                    <div class="border-b pb-4">
                        <h4 class="text-sm font-bold text-indigo-600 mb-3">2. Address and contact</h4>
                        <div class="space-y-3">
                            <FormField label="Registered address" required :error="form.errors.address">
                                <FormControl v-model="form.address" required placeholder="Street, area" />
                            </FormField>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <FormField label="City" required :error="form.errors.city">
                                    <FormControl v-model="form.city" required placeholder="Howrah" />
                                </FormField>
                                <FormField label="State" required :error="form.errors.state_code" help="Decides Professional Tax rules">
                                    <FormControl v-model="form.state_code" :options="stateOpts" />
                                </FormField>
                                <FormField label="PIN code" required :error="form.errors.pin_code">
                                    <FormControl v-model="form.pin_code" required maxlength="6" inputmode="numeric" placeholder="711101" @input="form.pin_code = String(form.pin_code || '').replace(/\D/g, '').slice(0, 6)" />
                                </FormField>
                                <FormField label="Phone / email" :error="form.errors.phone_email">
                                    <FormControl v-model="form.phone_email" placeholder="hr@company.com" />
                                </FormField>
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Tax registration -->
                    <div class="border-b pb-4">
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="text-sm font-bold text-indigo-600">3. Tax registration</h4>
                            <span class="text-xs text-amber-700 font-medium">PAN and TAN needed before the first payroll</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField
                                label="GSTIN"
                                :error="form.errors.gstin || (gstinStateMismatch ? 'First 2 digits of GSTIN must match the selected State' : null)"
                                help="15 chars; first 2 digits must match State"
                            >
                                <FormControl v-model="form.gstin" maxlength="15" placeholder="19ABSPT8759Q1ZY" @input="form.gstin = String(form.gstin || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15)" />
                            </FormField>
                            <FormField label="PAN" :error="form.errors.pan" help="10 chars (e.g. ABSPT8759Q)">
                                <FormControl v-model="form.pan" maxlength="10" placeholder="ABSPT8759Q" @input="form.pan = String(form.pan || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10)" />
                            </FormField>
                            <FormField label="TAN" :error="form.errors.tan" help="10 chars — needed for salary TDS and Form 16">
                                <FormControl v-model="form.tan" maxlength="10" placeholder="CALT12345A" @input="form.tan = String(form.tan || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10)" />
                            </FormField>
                            <FormField label="CIN" :error="form.errors.cin" help="Only for Pvt Ltd companies">
                                <FormControl v-model="form.cin" maxlength="21" placeholder="Only for Pvt Ltd" @input="form.cin = String(form.cin || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 21)" />
                            </FormField>
                        </div>
                    </div>

                    <!-- Section 4: Payroll statutory codes -->
                    <div class="border-b pb-4">
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="text-sm font-bold text-indigo-600">4. Payroll statutory codes</h4>
                            <span class="text-xs text-gray-500">Fill the ones that apply</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="PF establishment code" :error="form.errors.pf_establishment_code">
                                <FormControl v-model="form.pf_establishment_code" placeholder="WBCAL0012345000" />
                            </FormField>
                            <FormField label="ESI employer code" :error="form.errors.esi_employer_code">
                                <FormControl v-model="form.esi_employer_code" placeholder="41000123450001001" />
                            </FormField>
                            <FormField label="Professional Tax reg. no." :error="form.errors.pt_reg_no">
                                <FormControl v-model="form.pt_reg_no" placeholder="PT enrolment no." />
                            </FormField>
                            <FormField label="Labour Welfare Fund no." :error="form.errors.lwf_no">
                                <FormControl v-model="form.lwf_no" placeholder="If applicable" />
                            </FormField>
                        </div>
                    </div>

                    <!-- Section 5: Signatory and salary bank -->
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="text-sm font-bold text-indigo-600">5. Signatory and salary bank</h4>
                            <span class="text-xs text-amber-700 font-medium">Signatory needed before the first payroll</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Authorised signatory" :error="form.errors.authorised_signatory_name" help="Printed on payslips, Form 16, letters">
                                <FormControl v-model="form.authorised_signatory_name" placeholder="Full name" />
                            </FormField>
                            <FormField label="Signatory designation" :error="form.errors.signatory_designation" help="e.g. Director">
                                <FormControl v-model="form.signatory_designation" placeholder="Director" />
                            </FormField>
                            <FormField label="Signature image" :error="form.errors.signature">
                                <div class="flex items-center gap-3">
                                    <label class="inline-flex items-center gap-2 px-3 py-2 rounded border border-gray-300 dark:border-slate-600 cursor-pointer text-xs font-medium hover:bg-slate-50 dark:hover:bg-slate-800">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24"><path fill="currentColor" :d="mdiUpload" /></svg>
                                        <span>Upload image</span>
                                        <input type="file" accept="image/*" class="hidden" @change="(e) => onFileChange('signature', signaturePreview, e)" />
                                    </label>
                                    <img v-if="signaturePreview" :src="signaturePreview" alt="Signature preview" class="h-10 w-auto rounded border object-contain bg-white p-0.5" />
                                </div>
                            </FormField>
                            <FormField label="Salary bank account" :error="form.errors.salary_bank_account_id" help="Used by Bank & Tally GL salary file (configure in Payroll Setup → Bank Accounts)">
                                <FormControl v-model="form.salary_bank_account_id" :options="bankAccountOpts" />
                            </FormField>
                        </div>
                    </div>
                </div>

                <!-- Company Modal Footer -->
                <div class="flex items-center justify-between border-t pt-3 mt-2">
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold">Active</span>
                        <FormCheckRadio type="switch" v-model="form.is_active" name="company_is_active" :input-value="true" label="On" />
                    </div>
                    <div class="flex items-center gap-2">
                        <BaseButton label="Cancel" color="info" outline @click="isFormModalActive = false" />
                        <BaseButton
                            type="submit"
                            color="info"
                            :label="editingId ? 'Update' : 'Save'"
                            :disabled="form.processing || gstinStateMismatch"
                        />
                    </div>
                </div>
            </form>

            <!-- OTHER TABS SIMPLE MODAL -->
            <form v-else @submit.prevent="submitForm" class="space-y-4">
                <FormField label="Code" required :error="form.errors.code">
                    <FormControl v-model="form.code" required />
                </FormField>
                <FormField label="Name" required :error="form.errors.name">
                    <FormControl v-model="form.name" required />
                </FormField>
                <FormField v-if="tab === 'department'" label="Company" :error="form.errors.company_id">
                    <FormControl v-model="form.company_id" :options="companyOpts" />
                </FormField>
                <FormField v-if="tab === 'section'" label="Department" :error="form.errors.department_id">
                    <FormControl v-model="form.department_id" :options="deptOpts" />
                </FormField>
                <FormField v-if="tab === 'designation'" label="Hierarchy Level" :error="form.errors.level">
                    <FormControl v-model="form.level" type="number" />
                </FormField>
                <FormField label="Active">
                    <FormCheckRadio type="switch" v-model="form.is_active" name="is_active" :input-value="true" label="ON" prelabel="OFF" />
                </FormField>
            </form>
        </CardBoxModal>

        <CardBoxModal
            v-model="isDeleteModalActive"
            buttonLabel="Confirm"
            title="Please confirm"
            button="danger"
            has-cancel
            @confirm="confirmDelete"
        >
            <p>Are you sure you want to delete this {{ currentTabMeta.singular.toLowerCase() }}?</p>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
