<script setup>
import { computed, ref, watch } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import {
    mdiAccountBoxMultiple,
    mdiAccountCircle,
    mdiCalendarClock,
    mdiBeach,
    mdiCashMultiple,
    mdiCardAccountDetails,
    mdiCamera,
    mdiPlus,
    mdiTrashCan,
    mdiContentCopy,
    mdiLock,
    mdiCheck,
    mdiClose,
    mdiAutoFix,
} from "@mdi/js";
import axios from "axios";
import LayoutAuthenticated from "@/layouts/LayoutAuthenticated.vue";
import SectionMain from "@/components/SectionMain.vue";
import SectionTitleLineWithButton from "@/components/SectionTitleLineWithButton.vue";
import CardBox from "@/components/CardBox.vue";
import CardBoxModal from "@/components/CardBoxModal.vue";
import BaseButton from "@/components/BaseButton.vue";
import BaseIcon from "@/components/BaseIcon.vue";
import FormField from "@/components/FormField.vue";
import FormControl from "@/components/FormControl.vue";
import FormCheckRadio from "@/components/FormCheckRadio.vue";
import FlashBanner from "@hrms/Components/FlashBanner.vue";
import { can } from "@/utils/permissions";
import Multiselect from "vue-multiselect";
import "vue-multiselect/dist/vue-multiselect.css";

const props = defineProps({
    employee: Object,
    activeSalaryStructure: Object,
    avatarUrl: String,
    documentUrls: {
        type: Object,
        default: () => ({}),
    },
    isCompanyLocked: {
        type: Boolean,
        default: false,
    },
    orgOptions: Object,
    hostUsers: Array,
    statutoryRates: {
        type: Object,
        default: () => ({
            epf_employer_rate: 12,
            epf_wage_ceiling: 15000,
            esic_employer_rate: 3.25,
            esic_wage_ceiling: 21000,
        }),
    },
});

const isEdit = !!props.employee?.id;
const creationMode = ref(isEdit ? "full" : "minimal");
const activeModule = ref("general");
const additionalSubTab = ref("personal");
const avatarPreview = ref(props.avatarUrl || null);
const aadhaarFrontPreview = ref(props.documentUrls?.aadhaar_front || null);
const aadhaarBackPreview = ref(props.documentUrls?.aadhaar_back || null);
const panCardPreview = ref(props.documentUrls?.pan_card || null);
const bankProofPreview = ref(props.documentUrls?.bank_proof || null);
const empCodeManuallyEdited = ref(isEdit && !!props.employee?.emp_code);
const ocrLoading = ref(false);
const ocrMessage = ref("");
const ctcManuallyEdited = ref(isEdit && !!props.activeSalaryStructure?.monthly_ctc);
const rejectModalActive = ref(false);
const rejectReason = ref("");

const modules = [
    { key: "general", label: "General", sub: "Company, Identity & Placement", icon: mdiAccountCircle },
    { key: "attendance", label: "Attendance", sub: "Shift, Geofence & OT", icon: mdiCalendarClock },
    { key: "leave", label: "Leave", sub: "Approval Chain", icon: mdiBeach },
    { key: "payroll", label: "Payroll & Bank", sub: "Salary, Bank & Statutory", icon: mdiCashMultiple },
    { key: "additional", label: "Additional Detail", sub: "Address, Family & Education", icon: mdiCardAccountDetails },
];

const unwrap = (val) => (val && typeof val === "object" ? val.id : val) || null;
const findOpt = (opts, id) => opts.find((o) => o.id === id) || opts[0];

const toOpt = (arr, extra = "-- None --") => [
    { id: "", label: extra },
    ...(arr || []).map((x) => ({
        id: x.id,
        label: x.full_name ? `${x.emp_code} - ${x.full_name}` : x.name,
    })),
];

const companyOpts = computed(() => [
    { id: "", label: "-- Select Employer Company --" },
    ...(props.orgOptions.companies || []).map((c) => ({
        id: c.id,
        label: c.legal_name ? `${c.name} (${c.code})` : c.name,
    })),
]);

const userOpts = computed(() => [
    { id: "", label: "-- Not Linked --" },
    ...(props.hostUsers || []).map((u) => {
        const contact = [u.email, u.phone].filter(Boolean).join(" / ") || "No email/phone";
        return { id: u.id, label: `${u.name} (${contact})` };
    }),
]);
const desigOpts = computed(() => toOpt(props.orgOptions.designations));
const catOpts = computed(() => toOpt(props.orgOptions.categories));
const extraClassOpts = computed(() => toOpt(props.orgOptions.extraClassifications));
const shiftOpts = computed(() => toOpt(props.orgOptions.shifts));
const ptStateOpts = computed(() => props.orgOptions.ptStates || [
    { id: "WB", label: "West Bengal (WB)" },
    { id: "MH", label: "Maharashtra (MH)" },
    { id: "GJ", label: "Gujarat (GJ)" },
    { id: "KA", label: "Karnataka (KA)" },
]);

const genderOpts = [
    { id: "male", label: "Male" },
    { id: "female", label: "Female" },
    { id: "other", label: "Other" },
];
const maritalOpts = [
    { id: "", label: "-- Select --" },
    { id: "single", label: "Single" },
    { id: "married", label: "Married" },
    { id: "not_reported", label: "Not Reported" },
];
const bloodGroupOpts = ["", "O+", "O-", "A+", "A-", "B+", "B-", "AB+", "AB-", "Others"].map((b) => ({ id: b, label: b || "-- N/A --" }));
const indianStateOpts = computed(() => [
    { id: "", label: "-- Select State --" },
    ...(props.orgOptions.indianStates || []),
]);
const maxAdultDob = computed(() => {
    const d = new Date();
    d.setFullYear(d.getFullYear() - 18);
    return d.toISOString().slice(0, 10);
});
const statusOpts = [
    { id: "active", label: "Active" },
    { id: "probation", label: "Probation" },
    { id: "notice", label: "Notice Period" },
    { id: "resigned", label: "Resigned" },
    { id: "terminated", label: "Terminated" },
];
const typeOpts = [
    { id: "permanent", label: "Permanent / Full Time" },
    { id: "contract", label: "Contract" },
    { id: "intern", label: "Intern" },
    { id: "daily_wage", label: "Daily Wage" },
];
const geofenceOpts = [
    { id: "inherit", label: "Inherit Location" },
    { id: "strict", label: "Strict Block" },
    { id: "flag", label: "Allow & Flag" },
    { id: "bypass", label: "Bypass" },
];
const selfieOpts = [
    { id: "inherit", label: "Inherit Location" },
    { id: "true", label: "Require Selfie (Always)" },
    { id: "false", label: "Disable Selfie (Never)" },
];
const restDayOpts = [
    { id: "", label: "-- None --" },
    ...["SUN", "MON", "TUE", "WED", "THU", "FRI", "SAT"].map((d) => ({ id: d, label: d })),
];
const otTypeOpts = [
    { id: "normal_rate", label: "Normal Rate (1.5x / 2.0x)" },
    { id: "daily_rate", label: "Daily Rate" },
    { id: "vip", label: "VIP (No OT)" },
    { id: "none", label: "None" },
];
const currencyOpts = [
    { id: "INR", label: "INR - Indian Rupee (₹)" },
    { id: "USD", label: "USD - US Dollar ($)" },
    { id: "AED", label: "AED - UAE Dirham" },
];
const paymentModeOpts = [
    { id: "bank", label: "Bank Transfer" },
    { id: "cash", label: "Cash" },
];
const accountTypeOpts = [
    { id: "savings", label: "Savings" },
    { id: "current", label: "Current" },
];
const taxRegimeOpts = [
    { id: "new", label: "New Regime" },
    { id: "old", label: "Old Regime" },
];
const educationLevelOpts = [
    { id: "", label: "-- Select --" },
    ...["SSC / 10th", "HSC / 12th", "Diploma", "ITI / Certificate", "Bachelor's Degree", "Master's Degree", "Doctorate"].map((e) => ({ id: e, label: e })),
];

const buildScopedOptions = (items, compId, labelBuilder = (x) => x.name, emptyLabel = "-- Select --") => {
    if (!compId) {
        return [{ id: "", label: "-- Select Employer Company First --" }];
    }
    const own = (items || []).filter((x) => x.company_id === compId).map((x) => ({
        id: x.id,
        label: labelBuilder(x),
    }));
    const shared = (items || []).filter((x) => x.company_id === null || x.company_id === undefined).map((x) => ({
        id: x.id,
        label: `${labelBuilder(x)} (Shared / Unassigned)`,
    }));
    return [{ id: "", label: emptyLabel }, ...own, ...shared];
};

const buildSectionOptions = (sections, dId) => {
    if (!dId) {
        return [{ id: "", label: "-- Select Department First --" }];
    }
    const list = (sections || []).filter((s) => s.department_id === dId || !s.department_id);
    return [
        { id: "", label: "-- Optional --" },
        ...list.map((s) => ({
            id: s.id,
            label: s.department_id ? s.name : `${s.name} (Shared / Unassigned)`,
        })),
    ];
};

const emptyAddress = () => ({ address1: "", address2: "", city: "", state: "", postal_code: "", country: "India" });

const initialCompanyId = props.employee?.company_id ?? "";
const initialDeptId = props.employee?.department_id ?? "";
const initialPayGroupId = props.employee?.pay_group_id ?? props.activeSalaryStructure?.pay_group_id ?? "";

const initialDeptOpts = buildScopedOptions(props.orgOptions.departments, initialCompanyId, (d) => d.name, "-- Select Department --");
const initialSecOpts = buildSectionOptions(props.orgOptions.sections, initialDeptId);
const initialLocOpts = buildScopedOptions(props.orgOptions.workLocations, initialCompanyId, (l) => l.name, "-- Select Work Location --");
const initialPayGroupOpts = buildScopedOptions(props.orgOptions.payGroups, initialCompanyId, (p) => `${p.name} (${p.pay_frequency})`, "-- Select Pay Group --");
const initialApproverOpts = buildScopedOptions(props.orgOptions.approvers, initialCompanyId, (e) => `${e.emp_code} - ${e.full_name}`, "-- None --");

const form = useForm({
    avatar: null,
    aadhaar_front: null,
    aadhaar_back: null,
    pan_card: null,
    bank_proof: null,
    auto_create_user: !isEdit,
    initial_password: "",
    credential_channels: ["email", "whatsapp"],
    company_id: findOpt(companyOpts.value, initialCompanyId),
    emp_code: props.employee?.emp_code ?? "",
    user_id: findOpt(userOpts.value, props.employee?.user_id ?? ""),
    first_name: props.employee?.first_name ?? "",
    last_name: props.employee?.last_name ?? "",
    gender: findOpt(genderOpts, props.employee?.gender ?? "male"),
    marital_status: findOpt(maritalOpts, props.employee?.marital_status ?? ""),
    blood_group: findOpt(bloodGroupOpts, props.employee?.blood_group ?? ""),
    nationality: props.employee?.nationality ?? "Indian",
    dob: props.employee?.dob?.slice(0, 10) ?? "",
    date_of_joining: props.employee?.date_of_joining?.slice(0, 10) ?? new Date().toISOString().slice(0, 10),
    confirmation_date: props.employee?.confirmation_date?.slice(0, 10) ?? "",
    probation_months: props.employee?.probation_months ?? 0,
    resignation_date: props.employee?.resignation_date?.slice(0, 10) ?? "",
    resignation_reason: props.employee?.resignation_reason ?? "",
    date_of_exit: props.employee?.date_of_exit?.slice(0, 10) ?? "",
    employment_status: findOpt(statusOpts, props.employee?.employment_status ?? "active"),
    employment_type: findOpt(typeOpts, props.employee?.employment_type ?? "permanent"),
    department_id: findOpt(initialDeptOpts, initialDeptId),
    section_id: findOpt(initialSecOpts, props.employee?.section_id ?? ""),
    designation_id: findOpt(desigOpts.value, props.employee?.designation_id ?? ""),
    category_id: findOpt(catOpts.value, props.employee?.category_id ?? ""),
    extra_classification_id: findOpt(extraClassOpts.value, props.employee?.extra_classification_id ?? ""),
    hours_per_day: props.employee?.hours_per_day ?? "08:00",
    days_per_week: props.employee?.days_per_week ?? 6,
    currency: findOpt(currencyOpts, props.employee?.currency ?? "INR"),
    default_shift_id: findOpt(shiftOpts.value, props.employee?.default_shift_id ?? ""),
    work_location_id: findOpt(initialLocOpts, props.employee?.work_location_id ?? ""),
    pay_group_id: findOpt(initialPayGroupOpts, initialPayGroupId),
    assigned_locations: (props.employee?.assigned_work_locations || []).map((l) => ({ id: l.id, name: l.name })),
    rest_day: findOpt(restDayOpts, props.employee?.rest_day ?? "SUN"),
    ot_type: findOpt(otTypeOpts, props.employee?.ot_type ?? "normal_rate"),
    ot_rates_json: {
        ot_1_0: props.employee?.ot_rates_json?.ot_1_0 ?? 0,
        ot_1_5: props.employee?.ot_rates_json?.ot_1_5 ?? 0,
        ot_2_0: props.employee?.ot_rates_json?.ot_2_0 ?? 0,
        ot_3_0: props.employee?.ot_rates_json?.ot_3_0 ?? 0,
    },
    l1_approver_id: findOpt(initialApproverOpts, props.employee?.l1_approver_id ?? ""),
    l2_approver_id: findOpt(initialApproverOpts, props.employee?.l2_approver_id ?? ""),
    backup_approver_id: findOpt(initialApproverOpts, props.employee?.backup_approver_id ?? ""),
    geofence_mode: findOpt(geofenceOpts, props.employee?.geofence_mode ?? "inherit"),
    selfie_required: findOpt(
        selfieOpts,
        props.employee?.selfie_required === true ? "true" : props.employee?.selfie_required === false ? "false" : "inherit"
    ),
    mobile_attendance_enabled: props.employee?.mobile_attendance_enabled ?? true,
    kiosk_pin: "",
    biometric_id: props.employee?.biometric_id ?? "",
    official_email: props.employee?.official_email ?? "",
    personal_email: props.employee?.personal_email ?? "",
    phone: props.employee?.phone ?? "",
    personal_phone: props.employee?.personal_phone ?? "",
    aadhaar_number: props.employee?.aadhaar_number ?? props.employee?.aadhaar_last4 ?? "",
    pan_number: props.employee?.pan_number ?? "",
    pan_linked_aadhaar: props.employee?.pan_linked_aadhaar ?? false,
    uan_number: props.employee?.uan_number ?? "",
    esic_number: props.employee?.esic_number ?? "",
    payment_mode: findOpt(paymentModeOpts, props.employee?.payment_mode ?? "bank"),
    account_holder_name: props.employee?.account_holder_name ?? "",
    bank_name: props.employee?.bank_name ?? "",
    bank_account_no: props.employee?.bank_account_no ?? "",
    account_type: findOpt(accountTypeOpts, props.employee?.account_type ?? "savings"),
    bank_ifsc: props.employee?.bank_ifsc ?? "",
    pt_state_code: findOpt(ptStateOpts.value, props.employee?.pt_state_code ?? "WB"),
    epf_enabled: props.employee?.epf_enabled ?? true,
    esic_enabled: props.employee?.esic_enabled ?? false,
    pt_enabled: props.employee?.pt_enabled ?? true,
    lwf_enabled: props.employee?.lwf_enabled ?? false,
    tax_regime: findOpt(taxRegimeOpts, props.employee?.tax_regime ?? "new"),
    present_address: { ...emptyAddress(), ...(props.employee?.present_address || {}) },
    permanent_address: { ...emptyAddress(), ...(props.employee?.permanent_address || {}) },
    family_details: {
        spouse_name: "",
        spouse_dob: "",
        spouse_occupation: "",
        spouse_phone: "",
        father_name: "",
        father_dob: "",
        mother_name: "",
        mother_dob: "",
        ...(props.employee?.family_details || {}),
    },
    children_details: Array.isArray(props.employee?.children_details) ? [...props.employee.children_details] : [],
    education_details: Array.isArray(props.employee?.education_details) ? [...props.employee.education_details] : [],
    emergency_contact_person: props.employee?.emergency_contact_person ?? "",
    emergency_contact_relation: props.employee?.emergency_contact_relation ?? "",
    emergency_contact_phone: props.employee?.emergency_contact_phone ?? "",
    remarks: props.employee?.remarks ?? "",
    salary_pay_group_id: findOpt(toOpt(props.orgOptions.payGroups), initialPayGroupId),
    salary_monthly_gross: props.activeSalaryStructure?.monthly_gross ?? "",
    salary_basic_salary: props.activeSalaryStructure?.basic_salary ?? "",
    salary_monthly_ctc: props.activeSalaryStructure?.monthly_ctc ?? "",
    salary_effective_from: props.activeSalaryStructure?.effective_from?.slice(0, 10) ?? "",
});

const selectedCompanyId = computed(() => unwrap(form.company_id));
const selectedCompany = computed(() =>
    (props.orgOptions.companies || []).find((c) => c.id === selectedCompanyId.value) || null
);
const selectedDeptId = computed(() => unwrap(form.department_id));
const selectedDept = computed(() =>
    (props.orgOptions.departments || []).find((d) => d.id === selectedDeptId.value) || null
);

const scopeByCompany = (items, labelBuilder = (x) => x.name, emptyLabel = "-- Select --") =>
    buildScopedOptions(items, selectedCompanyId.value, labelBuilder, emptyLabel);

const deptOpts = computed(() => scopeByCompany(props.orgOptions.departments, (d) => d.name, "-- Select Department --"));
const locOpts = computed(() => scopeByCompany(props.orgOptions.workLocations, (l) => l.name, "-- Select Work Location --"));
const payGroupOpts = computed(() => scopeByCompany(props.orgOptions.payGroups, (p) => `${p.name} (${p.pay_frequency})`, "-- Select Pay Group --"));
const approverOpts = computed(() => scopeByCompany(props.orgOptions.approvers, (e) => `${e.emp_code} - ${e.full_name}`, "-- None --"));

const assignedLocPool = computed(() =>
    (props.orgOptions.workLocations || []).filter((l) => !selectedCompanyId.value || l.company_id === selectedCompanyId.value || l.company_id == null)
);

const secOpts = computed(() => buildSectionOptions(props.orgOptions.sections, selectedDeptId.value));

const syncOptionFromList = (field, opts) => {
    const curId = unwrap(form[field]);
    if (!curId) {
        form[field] = opts[0];
        return;
    }
    form[field] = opts.find((o) => o.id === curId) || opts[0];
};

watch(selectedCompanyId, (newCompId) => {
    const comp = (props.orgOptions.companies || []).find((c) => c.id === newCompId);
    if (!isEdit && comp && !empCodeManuallyEdited.value) {
        form.emp_code = comp.next_emp_code || "";
    }
    if (!isEdit && comp?.pt_state_code) {
        const ptOpt = ptStateOpts.value.find((s) => s.id === comp.pt_state_code);
        if (ptOpt) form.pt_state_code = ptOpt;
    }

    syncOptionFromList("department_id", deptOpts.value);
    syncOptionFromList("section_id", secOpts.value);
    syncOptionFromList("work_location_id", locOpts.value);
    syncOptionFromList("pay_group_id", payGroupOpts.value);
    syncOptionFromList("l1_approver_id", approverOpts.value);
    syncOptionFromList("l2_approver_id", approverOpts.value);
    syncOptionFromList("backup_approver_id", approverOpts.value);
});

watch(selectedDeptId, () => {
    syncOptionFromList("section_id", secOpts.value);
});

const selectedHostUserId = computed(() => unwrap(form.user_id));
const selectedHostUser = computed(() =>
    (props.hostUsers || []).find((u) => u.id === selectedHostUserId.value) || null
);

watch(selectedHostUserId, (newUserId) => {
    if (isEdit) return;
    if (!newUserId) {
        if (creationMode.value === "minimal") {
            form.auto_create_user = true;
        }
        return;
    }

    const user = (props.hostUsers || []).find((u) => u.id === newUserId);
    if (!user) return;

    form.auto_create_user = false;
    if (user.email) {
        form.official_email = user.email;
    }
    if (user.phone) {
        form.phone = cleanIndianPhone(user.phone);
    }
    if (!String(form.first_name || "").trim() && user.name) {
        const parts = String(user.name).trim().split(/\s+/);
        form.first_name = parts.shift() || "";
        if (!String(form.last_name || "").trim() && parts.length > 0) {
            form.last_name = parts.join(" ");
        }
    }
});

const clearLinkedUser = () => {
    form.user_id = userOpts.value[0];
};

const onEmpCodeInput = (val) => {
    const str = String(val ?? "");
    if (!str.trim()) {
        empCodeManuallyEdited.value = false;
        return;
    }
    if (selectedCompany.value && str === selectedCompany.value.next_emp_code) {
        empCodeManuallyEdited.value = false;
    } else {
        empCodeManuallyEdited.value = true;
    }
};

const confirmBankAccount = ref(props.employee?.bank_account_no ?? "");
const bankAccountMismatch = computed(
    () => !!form.bank_account_no && !!confirmBankAccount.value && form.bank_account_no !== confirmBankAccount.value
);

const onAvatarChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.avatar = file;
    avatarPreview.value = URL.createObjectURL(file);
};

const onDocFileChange = (field, previewRef, e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form[field] = file;
    previewRef.value = URL.createObjectURL(file);
};

const cleanIndianPhone = (raw) => {
    let digits = String(raw || "").replace(/\D+/g, "").replace(/^0+/, "");
    if (digits.length > 10 && digits.startsWith("91")) {
        const rest = digits.slice(2).replace(/^0+/, "");
        if (rest.length === 10) digits = rest;
    }
    return digits.slice(0, 10);
};

const sanitizePhoneField = (field) => {
    form[field] = cleanIndianPhone(form[field]);
};

const runAadhaarOcr = async () => {
    if (!form.aadhaar_front) {
        ocrMessage.value = "Please select Aadhaar Front photo first.";
        return;
    }
    ocrLoading.value = true;
    ocrMessage.value = "";
    try {
        const fd = new FormData();
        fd.append("aadhaar_front", form.aadhaar_front);
        if (form.aadhaar_back) fd.append("aadhaar_back", form.aadhaar_back);
        const { data } = await axios.post(route("hrms.employees.aadhaarOcr"), fd, {
            headers: { "Content-Type": "multipart/form-data" },
        });
        const parsed = data?.data || {};
        if (parsed.aadhaar_number) form.aadhaar_number = parsed.aadhaar_number;
        if (parsed.dob && !form.dob) form.dob = parsed.dob;
        if (parsed.gender) {
            const gOpt = genderOpts.find((g) => g.id === parsed.gender);
            if (gOpt) form.gender = gOpt;
        }
        if (parsed.address) {
            const addr = parsed.address;
            if (addr.address1) form.permanent_address.address1 = addr.address1;
            if (addr.address2) form.permanent_address.address2 = addr.address2;
            if (addr.city) form.permanent_address.city = addr.city;
            if (addr.state) form.permanent_address.state = addr.state;
            if (addr.postal_code) form.permanent_address.postal_code = addr.postal_code;
        }
        ocrMessage.value = parsed.aadhaar_number
            ? `Extracted Aadhaar: ${parsed.aadhaar_number}`
            : "Could not read 12-digit Aadhaar clearly. Please upload a sharper front photo.";
    } catch (e) {
        ocrMessage.value = e?.response?.data?.message || "Aadhaar OCR failed.";
    } finally {
        ocrLoading.value = false;
    }
};

const syncConfirmationFromProbation = () => {
    if (!form.date_of_joining) return;
    const months = Number(form.probation_months || 0);
    if (months <= 0) {
        form.confirmation_date = "";
        return;
    }
    const doj = new Date(form.date_of_joining + "T00:00:00");
    if (Number.isNaN(doj.getTime())) return;
    doj.setMonth(doj.getMonth() + months);
    form.confirmation_date = doj.toISOString().slice(0, 10);
};

const syncProbationFromConfirmation = () => {
    if (!form.date_of_joining || !form.confirmation_date) return;
    const doj = new Date(form.date_of_joining + "T00:00:00");
    const conf = new Date(form.confirmation_date + "T00:00:00");
    if (Number.isNaN(doj.getTime()) || Number.isNaN(conf.getTime()) || conf < doj) return;
    const months = (conf.getFullYear() - doj.getFullYear()) * 12 + (conf.getMonth() - doj.getMonth());
    form.probation_months = Math.max(0, months);
};

watch(
    () => [form.salary_monthly_gross, form.salary_basic_salary, form.epf_enabled, form.esic_enabled],
    ([grossVal, basicVal, epfOn, esicOn]) => {
        if (ctcManuallyEdited.value) return;
        const gross = Number(grossVal || 0);
        if (gross <= 0) {
            form.salary_monthly_ctc = "";
            return;
        }
        const basic = Number(basicVal || 0) > 0 ? Number(basicVal) : Math.round(gross * 0.5);
        const rates = props.statutoryRates || {};
        let erEpf = 0;
        let erEsic = 0;
        if (epfOn) {
            const pfBase = Math.min(basic, Number(rates.epf_wage_ceiling ?? 15000));
            erEpf = Math.round(pfBase * (Number(rates.epf_employer_rate ?? 12) / 100));
        }
        if (esicOn && gross <= Number(rates.esic_wage_ceiling ?? 21000)) {
            erEsic = Math.ceil(gross * (Number(rates.esic_employer_rate ?? 3.25) / 100));
        }
        form.salary_monthly_ctc = Number((gross + erEpf + erEsic).toFixed(2));
    }
);

const approveEmployeeProfile = () => {
    form.transform((data) => ({
        pay_group_id: unwrap(data.pay_group_id) || null,
        employment_status: unwrap(data.employment_status) || null,
        employment_type: unwrap(data.employment_type) || null,
        emergency_contact_person: data.emergency_contact_person || null,
        emergency_contact_phone: cleanIndianPhone(data.emergency_contact_phone) || null,
    })).post(route("hrms.employees.approveProfile", props.employee.id), {
        preserveScroll: true,
    });
};

const submitRejectProfile = () => {
    if (!rejectReason.value.trim()) return;
    form.transform(() => ({ rejection_reason: rejectReason.value.trim() }))
        .post(route("hrms.employees.rejectProfile", props.employee.id), {
            preserveScroll: true,
            onSuccess: () => {
                rejectModalActive.value = false;
            },
        });
};

const addChild = () => form.children_details.push({ name: "", dob: "", gender: "male", birth_cert_no: "" });
const removeChild = (idx) => form.children_details.splice(idx, 1);

const addEducation = () =>
    form.education_details.push({ institution: "", period: "", level: "", country: "India", gpa: "", major: "", highest: false });
const removeEducation = (idx) => form.education_details.splice(idx, 1);

const copyPresentToPermanent = () => {
    form.permanent_address = { ...form.present_address };
};

const submitForm = () => {
    if (bankAccountMismatch.value) {
        activeModule.value = "payroll";
        return;
    }

    const transformed = form.transform((data) => {
        const payGroupId = unwrap(data.pay_group_id);
        return {
            ...data,
            _method: isEdit ? "put" : "post",
            creation_mode: creationMode.value,
            require_emergency_contact: isEdit || creationMode.value === "full",
            company_id: unwrap(data.company_id),
            user_id: unwrap(data.user_id),
            gender: unwrap(data.gender),
            marital_status: unwrap(data.marital_status),
            blood_group: unwrap(data.blood_group),
            employment_status: unwrap(data.employment_status),
            employment_type: unwrap(data.employment_type),
            department_id: unwrap(data.department_id),
            section_id: unwrap(data.section_id),
            designation_id: unwrap(data.designation_id),
            category_id: unwrap(data.category_id),
            extra_classification_id: unwrap(data.extra_classification_id),
            currency: unwrap(data.currency) || "INR",
            default_shift_id: unwrap(data.default_shift_id),
            work_location_id: unwrap(data.work_location_id),
            pay_group_id: payGroupId,
            salary_pay_group_id: payGroupId,
            assigned_location_ids: (data.assigned_locations || []).map((l) => l.id),
            rest_day: unwrap(data.rest_day),
            ot_type: unwrap(data.ot_type),
            l1_approver_id: unwrap(data.l1_approver_id),
            l2_approver_id: unwrap(data.l2_approver_id),
            backup_approver_id: unwrap(data.backup_approver_id),
            geofence_mode: unwrap(data.geofence_mode),
            selfie_required: data.selfie_required?.id === "true" ? true : data.selfie_required?.id === "false" ? false : null,
            payment_mode: unwrap(data.payment_mode) || "bank",
            account_type: unwrap(data.account_type) || "savings",
            pt_state_code: unwrap(data.pt_state_code) || "WB",
            tax_regime: unwrap(data.tax_regime) || "new",
            phone: cleanIndianPhone(data.phone),
            personal_phone: cleanIndianPhone(data.personal_phone),
            emergency_contact_phone: cleanIndianPhone(data.emergency_contact_phone),
            family_details: {
                ...(data.family_details || {}),
                spouse_phone: cleanIndianPhone(data.family_details?.spouse_phone),
            },
        };
    });

    if (isEdit) {
        transformed.post(route("hrms.employees.update", props.employee.id), { forceFormData: true });
    } else {
        transformed.post(route("hrms.employees.store"), { forceFormData: true });
    }
};

const displayFullName = computed(() => {
    const name = `${form.first_name || ""} ${form.last_name || ""}`.trim();
    return name || "New Employee";
});

const statusBadgeClass = computed(() => {
    const st = unwrap(form.employment_status) || "active";
    if (st === "active") return "bg-emerald-100 text-emerald-800";
    if (st === "probation") return "bg-amber-100 text-amber-800";
    return "bg-rose-100 text-rose-800";
});

const hasErrors = computed(() => Object.keys(form.errors).length > 0);
</script>

<template>
    <LayoutAuthenticated>
        <Head :title="isEdit ? `Edit ${employee.emp_code}` : 'Add Employee'" />
        <SectionMain>
            <SectionTitleLineWithButton
                :icon="mdiAccountBoxMultiple"
                :title="isEdit ? `Edit Employee: ${employee.emp_code}` : 'Add Employee'"
                main
            >
                <Link :href="route('hrms.employees.index')">
                    <BaseButton label="Back to Employees" color="white" small rounded-full />
                </Link>
            </SectionTitleLineWithButton>

            <FlashBanner />

            <!-- HR Post-Approval Banner -->
            <div
                v-if="isEdit && (employee.profile_status === 'submitted' || employee.profile_status === 'rejected' || employee.profile_status === 'pending')"
                class="mb-4 rounded-xl border p-4 flex flex-wrap items-center justify-between gap-3"
                :class="employee.profile_status === 'submitted'
                    ? 'border-amber-300 bg-amber-50 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200'
                    : employee.profile_status === 'rejected'
                        ? 'border-rose-300 bg-rose-50 text-rose-900 dark:bg-rose-950/30 dark:text-rose-200'
                        : 'border-sky-300 bg-sky-50 text-sky-900 dark:bg-sky-950/30 dark:text-sky-200'"
            >
                <div>
                    <div class="font-bold text-sm uppercase">
                        Onboarding Profile Status: {{ employee.profile_status }}
                    </div>
                    <div class="text-xs mt-0.5" v-if="employee.profile_status === 'submitted'">
                        Submitted by employee on {{ employee.profile_submitted_at?.slice(0, 16)?.replace('T', ' ') ?? 'Mobile App' }}. Review uploaded Aadhaar, PAN & Bank documents, verify Pay Group, then Approve or Reject.
                    </div>
                    <div class="text-xs mt-0.5" v-else-if="employee.profile_status === 'rejected'">
                        Rejection Reason: {{ employee.profile_rejection_reason }}
                    </div>
                    <div class="text-xs mt-0.5" v-else>
                        Employee has not submitted their self-service profile yet (can still punch attendance).
                    </div>
                </div>
                <div v-if="employee.profile_status === 'submitted' && can('hrmsEmployee_approve')" class="flex gap-2">
                    <BaseButton
                        color="success"
                        :icon="mdiCheck"
                        small
                        label="Approve Profile"
                        @click="approveEmployeeProfile"
                    />
                    <BaseButton
                        color="danger"
                        :icon="mdiClose"
                        small
                        label="Reject / Request Changes"
                        @click="rejectReason = ''; rejectModalActive = true;"
                    />
                </div>
            </div>

            <!-- Creation Mode Switcher (Create Only) -->
            <CardBox v-if="!isEdit" class="mb-4 border border-indigo-200 bg-indigo-50/40 dark:bg-indigo-950/20">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="font-bold text-sm text-indigo-800 dark:text-indigo-200">
                            Employee Onboarding Mode
                        </div>
                        <div class="text-xs text-slate-600 dark:text-slate-400">
                            Minimal mode creates the employee &amp; sends login credentials via Email/WhatsApp so the employee can punch attendance and complete their profile on mobile.
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <BaseButton
                            label="Minimal Create (Recommended)"
                            :color="creationMode === 'minimal' ? 'info' : 'white'"
                            :outline="creationMode !== 'minimal'"
                            small
                            rounded-full
                            @click="creationMode = 'minimal'; activeModule = 'general';"
                        />
                        <BaseButton
                            label="Full Employee Form"
                            :color="creationMode === 'full' ? 'info' : 'white'"
                            :outline="creationMode !== 'full'"
                            small
                            rounded-full
                            @click="creationMode = 'full'"
                        />
                    </div>
                </div>
            </CardBox>

            <div v-if="hasErrors" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300">
                Please fix the highlighted validation errors:
                <ul class="list-disc pl-5 mt-1">
                    <li v-for="(err, key) in form.errors" :key="key">{{ key }}: {{ err }}</li>
                </ul>
            </div>

            <form @submit.prevent="submitForm" class="pb-20">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <!-- Left Module Sidebar -->
                    <div class="lg:col-span-3 space-y-4">
                        <CardBox class="text-center">
                            <div class="flex flex-col items-center">
                                <div class="relative w-24 h-24 rounded-full overflow-hidden bg-slate-100 dark:bg-slate-800 border-2 border-indigo-200 flex items-center justify-center mb-3">
                                    <img v-if="avatarPreview" :src="avatarPreview" alt="Avatar" class="w-full h-full object-cover" />
                                    <BaseIcon v-else :path="mdiAccountCircle" size="56" class="text-slate-400" />
                                    <label
                                        class="absolute bottom-0 inset-x-0 bg-black/50 text-white text-[10px] py-1 cursor-pointer flex items-center justify-center gap-1 hover:bg-black/70"
                                        title="Upload Photo"
                                    >
                                        <BaseIcon :path="mdiCamera" size="12" /> Photo
                                        <input type="file" accept="image/*" class="hidden" @change="onAvatarChange" />
                                    </label>
                                </div>
                                <div class="font-bold text-base text-gray-900 dark:text-white">{{ displayFullName }}</div>
                                <div class="text-xs text-gray-500">{{ form.emp_code || "NEW EMPLOYEE" }}</div>
                                <div v-if="selectedCompany" class="text-xs font-medium text-indigo-600 mb-2">{{ selectedCompany.name }}</div>
                                <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full uppercase mt-1" :class="statusBadgeClass">
                                    {{ unwrap(form.employment_status) || "active" }}
                                </span>
                            </div>

                            <div v-if="creationMode === 'full'" class="mt-5 border-t pt-3 space-y-1 text-left">
                                <button
                                    v-for="m in modules"
                                    :key="m.key"
                                    type="button"
                                    @click="activeModule = m.key"
                                    class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-left transition"
                                    :class="activeModule === m.key
                                        ? 'bg-indigo-600 text-white shadow-sm'
                                        : 'hover:bg-slate-100 dark:hover:bg-slate-800 text-gray-700 dark:text-gray-300'"
                                >
                                    <BaseIcon :path="m.icon" size="20" class="flex-none" />
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold truncate">{{ m.label }}</div>
                                        <div class="text-[11px] truncate" :class="activeModule === m.key ? 'text-indigo-100' : 'text-gray-400'">
                                            {{ m.sub }}
                                        </div>
                                    </div>
                                </button>
                            </div>
                        </CardBox>
                    </div>

                    <!-- Right Module Content -->
                    <div class="lg:col-span-9 space-y-6">
                        <!-- MODULE 1: GENERAL -->
                        <template v-if="activeModule === 'general'">
                            <!-- Step 1: Employer Company -->
                            <CardBox class="border-2 border-indigo-400/70 bg-indigo-50/30 dark:bg-indigo-950/20">
                                <div class="flex items-center justify-between mb-2">
                                    <h3 class="text-base font-bold text-indigo-700 dark:text-indigo-300">
                                        Step 1 · Employer company <span class="text-red-500">*</span>
                                    </h3>
                                    <span
                                        v-if="isCompanyLocked"
                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800"
                                    >
                                        <BaseIcon :path="mdiLock" size="14" /> Locked (Included in PayRun)
                                    </span>
                                </div>

                                <FormField :error="form.errors.company_id">
                                    <FormControl
                                        v-model="form.company_id"
                                        :options="companyOpts"
                                        :disabled="isCompanyLocked"
                                    />
                                </FormField>

                                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">
                                    Only real employer companies appear here. Cannot be changed after the first payroll.
                                    <span v-if="isCompanyLocked" class="text-amber-700 font-medium">
                                        To transfer this employee to another legal company, process an exit and create a new joining.
                                    </span>
                                </p>

                                <div class="mt-3 pt-3 border-t border-indigo-200/70 dark:border-indigo-800">
                                    <div class="text-[11px] font-semibold text-gray-700 dark:text-gray-300 mb-2">This one choice decides:</div>
                                    <div class="flex flex-wrap gap-2">
                                        <span class="px-2.5 py-1 rounded-full border border-indigo-300 bg-white dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">Employee code series</span>
                                        <span class="px-2.5 py-1 rounded-full border border-indigo-300 bg-white dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">Department list</span>
                                        <span class="px-2.5 py-1 rounded-full border border-indigo-300 bg-white dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">PF / ESI / PT numbers</span>
                                        <span class="px-2.5 py-1 rounded-full border border-indigo-300 bg-white dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">Payroll and payslip</span>
                                        <span class="px-2.5 py-1 rounded-full border border-indigo-300 bg-white dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">Approvers</span>
                                    </div>
                                </div>
                            </CardBox>

                            <!-- Step 2: Basic Details -->
                            <CardBox>
                                <h3 class="text-base font-bold text-indigo-700 dark:text-indigo-300 mb-1">Step 2 · Basic details</h3>
                                <p class="text-xs text-gray-500 mb-4">Employee code auto-suggests from selected Employer Company (editable), identity & lifecycle dates.</p>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <FormField label="Employee code" required :error="form.errors.emp_code" :help="selectedCompany ? `Suggested series: ${selectedCompany.next_emp_code} (can edit)` : 'Select Employer Company in Step 1 to auto-suggest'">
                                        <FormControl
                                            v-model="form.emp_code"
                                            required
                                            placeholder="JT-0001"
                                            @update:modelValue="onEmpCodeInput"
                                        />
                                    </FormField>
                                    <FormField label="First name" required :error="form.errors.first_name">
                                        <FormControl v-model="form.first_name" required placeholder="Ramesh" />
                                    </FormField>
                                    <FormField label="Last name" :error="form.errors.last_name">
                                        <FormControl v-model="form.last_name" placeholder="Kumar" />
                                    </FormField>
                                    <FormField label="Join date" required :error="form.errors.date_of_joining">
                                        <FormControl v-model="form.date_of_joining" type="date" required @change="syncConfirmationFromProbation" />
                                    </FormField>
                                </div>

                                <!-- Minimal Create: Essential Login + Placement Fields -->
                                <div v-if="!isEdit && creationMode === 'minimal'" class="space-y-4 border-t pt-4">
                                    <div class="rounded-lg border border-indigo-200 dark:border-indigo-800 p-4 bg-indigo-50/40 dark:bg-indigo-950/20 space-y-3">
                                        <div class="flex flex-wrap items-end gap-3">
                                            <FormField
                                                class="flex-1 min-w-[240px]"
                                                label="Link Existing User (Optional)"
                                                :error="form.errors.user_id"
                                                help="Choose an existing SignageFlow user to prefill email, phone & name and reuse their login"
                                            >
                                                <FormControl v-model="form.user_id" :options="userOpts" />
                                            </FormField>
                                            <BaseButton
                                                v-if="selectedHostUser"
                                                type="button"
                                                color="white"
                                                small
                                                rounded-full
                                                label="Clear"
                                                class="mb-4"
                                                @click="clearLinkedUser"
                                            />
                                        </div>

                                        <div
                                            v-if="selectedHostUser"
                                            class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200"
                                        >
                                            Linking existing login: <strong>{{ selectedHostUser.name }}</strong>. Email and phone have been prefilled from Users.
                                        </div>

                                        <template v-else>
                                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-indigo-200/60 dark:border-indigo-800/60 pt-3">
                                                <FormCheckRadio
                                                    type="switch"
                                                    v-model="form.auto_create_user"
                                                    name="auto_create_user"
                                                    :input-value="true"
                                                    label="Auto-create Mobile Login & Send Credentials"
                                                />
                                                <div v-if="form.auto_create_user" class="flex items-center gap-4 text-xs">
                                                    <label class="inline-flex items-center gap-1.5">
                                                        <input type="checkbox" value="whatsapp" v-model="form.credential_channels" class="rounded" />
                                                        <span>WhatsApp</span>
                                                    </label>
                                                    <label class="inline-flex items-center gap-1.5">
                                                        <input type="checkbox" value="email" v-model="form.credential_channels" class="rounded" />
                                                        <span>Email</span>
                                                    </label>
                                                </div>
                                            </div>
                                            <div v-if="form.auto_create_user" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <FormField label="Initial Password (Optional)" help="Leave blank to auto-generate a secure password">
                                                    <FormControl v-model="form.initial_password" placeholder="Auto-generated if blank" />
                                                </FormField>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <FormField label="Official Mobile (10 digits)" :error="form.errors.phone" help="Used for Mobile Login & WhatsApp credentials (without 0 or +91)">
                                            <FormControl v-model="form.phone" maxlength="10" inputmode="numeric" placeholder="10-digit mobile (no 0 or +91)" @blur="sanitizePhoneField('phone')" />
                                        </FormField>
                                        <FormField label="Official Email" :error="form.errors.official_email" help="Used for Login & Email credentials">
                                            <FormControl v-model="form.official_email" type="email" placeholder="name@company.com" />
                                        </FormField>
                                        <FormField label="Department" required :error="form.errors.department_id">
                                            <FormControl v-model="form.department_id" :options="deptOpts" />
                                        </FormField>
                                        <FormField label="Work Location" required :error="form.errors.work_location_id">
                                            <FormControl v-model="form.work_location_id" :options="locOpts" />
                                        </FormField>
                                        <FormField label="Default Shift" :error="form.errors.default_shift_id">
                                            <FormControl v-model="form.default_shift_id" :options="shiftOpts" />
                                        </FormField>
                                        <FormField label="Pay Group (Optional)" :error="form.errors.pay_group_id" help="Can also be assigned during HR Profile Approval">
                                            <FormControl v-model="form.pay_group_id" :options="payGroupOpts" />
                                        </FormField>
                                    </div>
                                </div>

                                <div v-else class="grid grid-cols-1 md:grid-cols-3 gap-4 border-t pt-4">
                                    <FormField label="Gender" :error="form.errors.gender">
                                        <FormControl v-model="form.gender" :options="genderOpts" />
                                    </FormField>
                                    <FormField label="Marital Status" :error="form.errors.marital_status">
                                        <FormControl v-model="form.marital_status" :options="maritalOpts" />
                                    </FormField>
                                    <FormField label="Birth Date (DOB)" :error="form.errors.dob" help="Minimum age 18 years">
                                        <FormControl v-model="form.dob" type="date" :max="maxAdultDob" />
                                    </FormField>
                                    <FormField label="Confirmation Date" :error="form.errors.confirmation_date" help="Auto-syncs with Probation Months">
                                        <FormControl v-model="form.confirmation_date" type="date" @change="syncProbationFromConfirmation" />
                                    </FormField>
                                    <FormField label="Probation (Months)" :error="form.errors.probation_months" help="Auto-syncs with Confirmation Date">
                                        <FormControl v-model="form.probation_months" type="number" min="0" max="60" @input="syncConfirmationFromProbation" />
                                    </FormField>
                                    <FormField label="Official Email" :error="form.errors.official_email">
                                        <FormControl v-model="form.official_email" type="email" />
                                    </FormField>
                                    <FormField label="Official Mobile (10 digits)" :error="form.errors.phone" help="10 digits without 0 or +91">
                                        <FormControl v-model="form.phone" maxlength="10" inputmode="numeric" placeholder="10-digit mobile (no 0 or +91)" @blur="sanitizePhoneField('phone')" />
                                    </FormField>
                                    <FormField label="Aadhaar Number" :error="form.errors.aadhaar_number" help="Upload front/back photos below or extract via OCR">
                                        <FormControl
                                            v-model="form.aadhaar_number"
                                            maxlength="12"
                                            inputmode="numeric"
                                            placeholder="123456789012"
                                            @input="form.aadhaar_number = String(form.aadhaar_number || '').replace(/\D/g, '').slice(0, 12)"
                                        />
                                    </FormField>
                                    <FormField label="Biometric / Face ID (Optional)" :error="form.errors.biometric_id">
                                        <FormControl v-model="form.biometric_id" placeholder="Device User ID" />
                                    </FormField>
                                    <FormField label="Link SignageFlow Login" :error="form.errors.user_id">
                                        <FormControl v-model="form.user_id" :options="userOpts" />
                                    </FormField>
                                    <FormField label="Employment Status" required :error="form.errors.employment_status">
                                        <FormControl v-model="form.employment_status" :options="statusOpts" />
                                    </FormField>
                                    <FormField label="Employee Type" required :error="form.errors.employment_type">
                                        <FormControl v-model="form.employment_type" :options="typeOpts" />
                                    </FormField>
                                    <FormField label="Resignation Date" :error="form.errors.resignation_date">
                                        <FormControl v-model="form.resignation_date" type="date" />
                                    </FormField>
                                    <FormField label="Resignation Reason" :error="form.errors.resignation_reason">
                                        <FormControl v-model="form.resignation_reason" />
                                    </FormField>
                                    <FormField label="Last Working Date" :error="form.errors.date_of_exit">
                                        <FormControl v-model="form.date_of_exit" type="date" />
                                    </FormField>
                                </div>

                                <!-- Aadhaar Front & Back Photo Upload + AI OCR -->
                                <div v-if="creationMode === 'full'" class="mt-4 pt-4 border-t">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <div>
                                            <div class="text-sm font-bold text-gray-800 dark:text-gray-200">Aadhaar Card Photos (Front &amp; Back)</div>
                                            <div class="text-xs text-gray-500">Employees upload these from mobile (no manual typing); HR can also upload or run AI OCR here.</div>
                                        </div>
                                        <BaseButton
                                            :icon="mdiAutoFix"
                                            color="info"
                                            small
                                            rounded-full
                                            :label="ocrLoading ? 'Reading Aadhaar...' : 'Read from Aadhaar Photo'"
                                            :disabled="ocrLoading || !form.aadhaar_front"
                                            @click="runAadhaarOcr"
                                        />
                                    </div>
                                    <div v-if="ocrMessage" class="mb-3 text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ ocrMessage }}</div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="border rounded-lg p-3 dark:border-slate-700">
                                            <label class="block text-xs font-semibold mb-2">Aadhaar Front Photo</label>
                                            <input type="file" accept="image/*" class="text-xs w-full" @change="onDocFileChange('aadhaar_front', aadhaarFrontPreview, $event)" />
                                            <img v-if="aadhaarFrontPreview" :src="aadhaarFrontPreview" alt="Aadhaar Front" class="mt-2 h-32 w-full object-contain rounded border bg-slate-50" />
                                        </div>
                                        <div class="border rounded-lg p-3 dark:border-slate-700">
                                            <label class="block text-xs font-semibold mb-2">Aadhaar Back Photo</label>
                                            <input type="file" accept="image/*" class="text-xs w-full" @change="onDocFileChange('aadhaar_back', aadhaarBackPreview, $event)" />
                                            <img v-if="aadhaarBackPreview" :src="aadhaarBackPreview" alt="Aadhaar Back" class="mt-2 h-32 w-full object-contain rounded border bg-slate-50" />
                                        </div>
                                    </div>
                                </div>
                            </CardBox>

                            <!-- Step 3: Placement in the Company -->
                            <CardBox v-if="creationMode === 'full'">
                                <h3 class="text-base font-bold text-indigo-700 dark:text-indigo-300 mb-1">Step 3 · Placement in the company</h3>
                                <p class="text-xs text-gray-500 mb-4">Department, work location, pay group, and reporting manager filter by the chosen Employer Company.</p>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <FormField
                                        label="Department"
                                        required
                                        :error="form.errors.department_id"
                                        :help="selectedCompany ? `Shows ${selectedCompany.name} departments` : 'Choose Employer Company first'"
                                    >
                                        <FormControl v-model="form.department_id" :options="deptOpts" />
                                    </FormField>
                                    <FormField
                                        label="Section"
                                        :error="form.errors.section_id"
                                        :help="selectedDept ? `Shows sections of ${selectedDept.name}` : 'Select Department first'"
                                    >
                                        <FormControl v-model="form.section_id" :options="secOpts" />
                                    </FormField>
                                    <FormField label="Designation" :error="form.errors.designation_id">
                                        <FormControl v-model="form.designation_id" :options="desigOpts" />
                                    </FormField>
                                    <FormField
                                        label="Work location"
                                        required
                                        :error="form.errors.work_location_id"
                                        help="Places like 14 No. or 7 No. go here, not in Department"
                                    >
                                        <FormControl v-model="form.work_location_id" :options="locOpts" />
                                    </FormField>
                                    <FormField label="Category" :error="form.errors.category_id">
                                        <FormControl v-model="form.category_id" :options="catOpts" />
                                    </FormField>
                                    <FormField
                                        label="Pay group"
                                        required
                                        :error="form.errors.pay_group_id"
                                        help="Cash-paid staff go in a pay group, not a company"
                                    >
                                        <FormControl v-model="form.pay_group_id" :options="payGroupOpts" />
                                    </FormField>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 border-t pt-4">
                                    <FormField label="Extra Classification" :error="form.errors.extra_classification_id">
                                        <FormControl v-model="form.extra_classification_id" :options="extraClassOpts" />
                                    </FormField>
                                    <FormField label="Hours Worked / Day" :error="form.errors.hours_per_day">
                                        <FormControl v-model="form.hours_per_day" placeholder="08:00" />
                                    </FormField>
                                    <FormField label="Days Worked / Week" :error="form.errors.days_per_week">
                                        <FormControl v-model="form.days_per_week" type="number" step="0.5" min="1" max="7" />
                                    </FormField>
                                    <FormField label="Currency" :error="form.errors.currency">
                                        <FormControl v-model="form.currency" :options="currencyOpts" />
                                    </FormField>
                                    <FormField label="Reporting Manager (L1)" :error="form.errors.l1_approver_id">
                                        <FormControl v-model="form.l1_approver_id" :options="approverOpts" />
                                    </FormField>
                                </div>
                            </CardBox>

                            <CardBox v-if="creationMode === 'full'">
                                <div class="flex items-center justify-between mb-3">
                                    <div>
                                        <h3 class="text-base font-bold">Dependant Children Details</h3>
                                        <p class="text-xs text-gray-500">Optional dependant records.</p>
                                    </div>
                                    <BaseButton :icon="mdiPlus" label="Add Child" color="info" small rounded-full @click="addChild" />
                                </div>
                                <div v-if="form.children_details.length === 0" class="text-xs text-gray-400 py-3">
                                    No dependant children added.
                                </div>
                                <div v-for="(child, idx) in form.children_details" :key="idx" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end mb-2 border-b pb-2">
                                    <FormField label="Name"><FormControl v-model="child.name" /></FormField>
                                    <FormField label="DOB"><FormControl v-model="child.dob" type="date" /></FormField>
                                    <FormField label="Gender">
                                        <select v-model="child.gender" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                                            <option value="male">Male</option>
                                            <option value="female">Female</option>
                                        </select>
                                    </FormField>
                                    <FormField label="Birth Cert No"><FormControl v-model="child.birth_cert_no" /></FormField>
                                    <div>
                                        <BaseButton :icon="mdiTrashCan" color="danger" small rounded-full @click="removeChild(idx)" />
                                    </div>
                                </div>
                            </CardBox>
                        </template>

                        <!-- MODULE 2: ATTENDANCE -->
                        <template v-else-if="activeModule === 'attendance'">
                            <CardBox>
                                <h3 class="text-base font-bold mb-1">Shift, Location & Attendance Rules</h3>
                                <p class="text-xs text-gray-500 mb-4">Working shift, GPS geofencing, selfie and kiosk settings.</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField label="Default Shift" :error="form.errors.default_shift_id">
                                        <FormControl v-model="form.default_shift_id" :options="shiftOpts" />
                                    </FormField>
                                    <FormField label="Rest Day" :error="form.errors.rest_day">
                                        <FormControl v-model="form.rest_day" :options="restDayOpts" />
                                    </FormField>
                                    <FormField label="Primary Work Location" required :error="form.errors.work_location_id" help="Synced with General tab Step 3">
                                        <FormControl v-model="form.work_location_id" :options="locOpts" />
                                    </FormField>
                                    <FormField label="Assigned Work Locations">
                                        <Multiselect
                                            v-model="form.assigned_locations"
                                            :options="assignedLocPool"
                                            :multiple="true"
                                            track-by="id"
                                            label="name"
                                            placeholder="Select Work Locations"
                                            select-label=""
                                        />
                                    </FormField>
                                    <FormField label="Geofence Mode" required :error="form.errors.geofence_mode">
                                        <FormControl v-model="form.geofence_mode" :options="geofenceOpts" />
                                    </FormField>
                                    <FormField label="Selfie Requirement" :error="form.errors.selfie_required" help="Inherit from Work Location, or force Enable/Disable">
                                        <FormControl v-model="form.selfie_required" :options="selfieOpts" />
                                    </FormField>
                                    <FormField label="Kiosk PIN" help="Leave blank to keep existing PIN" :error="form.errors.kiosk_pin">
                                        <FormControl v-model="form.kiosk_pin" type="password" autocomplete="new-password" />
                                    </FormField>
                                    <FormField label="Mobile Attendance">
                                        <FormCheckRadio type="switch" v-model="form.mobile_attendance_enabled" name="mobile_att" :input-value="true" label="ON" prelabel="OFF" />
                                    </FormField>
                                </div>
                            </CardBox>

                            <CardBox>
                                <h3 class="text-base font-bold mb-1">Overtime (OT) Configuration</h3>
                                <p class="text-xs text-gray-500 mb-4">OT calculation mode and optional custom hourly rates (₹).</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <FormField label="OT Type" :error="form.errors.ot_type">
                                        <FormControl v-model="form.ot_type" :options="otTypeOpts" />
                                    </FormField>
                                    <FormField label="OT 1.0 Fixed Rate (₹)"><FormControl v-model="form.ot_rates_json.ot_1_0" type="number" step="0.01" /></FormField>
                                    <FormField label="OT 1.5 Fixed Rate (₹)"><FormControl v-model="form.ot_rates_json.ot_1_5" type="number" step="0.01" /></FormField>
                                    <FormField label="OT 2.0 Fixed Rate (₹)"><FormControl v-model="form.ot_rates_json.ot_2_0" type="number" step="0.01" /></FormField>
                                    <FormField label="OT 3.0 Fixed Rate (₹)"><FormControl v-model="form.ot_rates_json.ot_3_0" type="number" step="0.01" /></FormField>
                                </div>
                            </CardBox>
                        </template>

                        <!-- MODULE 3: LEAVE -->
                        <template v-else-if="activeModule === 'leave'">
                            <CardBox>
                                <h3 class="text-base font-bold mb-1">Leave & Attendance Approval Chain</h3>
                                <p class="text-xs text-gray-500 mb-4">Multi-tier approvers for Leave, Regularization, and FWA requests (filtered by Employer Company).</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <FormField label="L1 Approver (First)" :error="form.errors.l1_approver_id">
                                        <FormControl v-model="form.l1_approver_id" :options="approverOpts" />
                                    </FormField>
                                    <FormField label="L2 Approver (Final)" :error="form.errors.l2_approver_id">
                                        <FormControl v-model="form.l2_approver_id" :options="approverOpts" />
                                    </FormField>
                                    <FormField label="Backup / Delegation Officer" :error="form.errors.backup_approver_id">
                                        <FormControl v-model="form.backup_approver_id" :options="approverOpts" />
                                    </FormField>
                                </div>
                            </CardBox>
                        </template>

                        <!-- MODULE 4: PAYROLL & BANK -->
                        <template v-else-if="activeModule === 'payroll'">
                            <CardBox>
                                <h3 class="text-base font-bold mb-1">Salary Structure Assignment (Optional)</h3>
                                <p class="text-xs text-gray-500 mb-4">Pay Group syncs with General tab Step 3; enter Monthly Gross here to auto-create the initial Salary Structure.</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <FormField label="Pay Group" required :error="form.errors.pay_group_id" help="Synced with General tab Step 3">
                                        <FormControl v-model="form.pay_group_id" :options="payGroupOpts" />
                                    </FormField>
                                    <FormField label="Effective From" :error="form.errors.salary_effective_from">
                                        <FormControl v-model="form.salary_effective_from" type="date" />
                                    </FormField>
                                    <FormField label="Monthly Gross (₹)" :error="form.errors.salary_monthly_gross">
                                        <FormControl v-model="form.salary_monthly_gross" type="number" step="0.01" placeholder="e.g. 30000" />
                                    </FormField>
                                    <FormField label="Basic Salary (₹)" help="Defaults to 50% of Gross if blank">
                                        <FormControl v-model="form.salary_basic_salary" type="number" step="0.01" />
                                    </FormField>
                                    <FormField label="Monthly CTC (₹)" help="Auto-updates from Gross + Employer EPF/ESIC">
                                        <FormControl
                                            v-model="form.salary_monthly_ctc"
                                            type="number"
                                            step="0.01"
                                            @input="ctcManuallyEdited = true"
                                        />
                                    </FormField>
                                </div>
                            </CardBox>

                            <CardBox>
                                <h3 class="text-base font-bold mb-1">Bank Account Details</h3>
                                <p class="text-xs text-gray-500 mb-4">Used for NEFT / Bank Submission exports.</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <FormField label="Payment Mode">
                                        <FormControl v-model="form.payment_mode" :options="paymentModeOpts" />
                                    </FormField>
                                    <FormField label="Account Holder Name">
                                        <FormControl v-model="form.account_holder_name" />
                                    </FormField>
                                    <FormField label="Bank Name" :error="form.errors.bank_name">
                                        <FormControl v-model="form.bank_name" />
                                    </FormField>
                                    <FormField label="Account Number" :error="form.errors.bank_account_no">
                                        <FormControl v-model="form.bank_account_no" />
                                    </FormField>
                                    <FormField label="Re-enter Account Number" :error="bankAccountMismatch ? 'Account numbers do not match' : null">
                                        <FormControl v-model="confirmBankAccount" />
                                    </FormField>
                                    <FormField label="IFSC Code" :error="form.errors.bank_ifsc">
                                        <FormControl v-model="form.bank_ifsc" />
                                    </FormField>
                                    <FormField label="Account Type">
                                        <FormControl v-model="form.account_type" :options="accountTypeOpts" />
                                    </FormField>
                                    <FormField label="Cancelled Cheque / Passbook Photo" :error="form.errors.bank_proof">
                                        <input type="file" accept="image/*" class="text-xs w-full" @change="onDocFileChange('bank_proof', bankProofPreview, $event)" />
                                    </FormField>
                                </div>
                                <img v-if="bankProofPreview" :src="bankProofPreview" alt="Cheque or Passbook" class="mt-3 h-32 object-contain rounded border bg-slate-50" />
                            </CardBox>

                            <CardBox>
                                <h3 class="text-base font-bold mb-1">India Statutory & Tax Identity</h3>
                                <p class="text-xs text-gray-500 mb-4">PAN, UAN, ESIC, PT state (auto-defaults from Company State), and statutory applicability.</p>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <FormField label="PAN Number" :error="form.errors.pan_number">
                                        <FormControl v-model="form.pan_number" placeholder="ABCDE1234F" />
                                    </FormField>
                                    <FormField label="UAN Number" :error="form.errors.uan_number">
                                        <FormControl v-model="form.uan_number" />
                                    </FormField>
                                    <FormField label="ESIC Number" :error="form.errors.esic_number">
                                        <FormControl v-model="form.esic_number" />
                                    </FormField>
                                    <FormField label="PT State">
                                        <FormControl v-model="form.pt_state_code" :options="ptStateOpts" />
                                    </FormField>
                                    <FormField label="Tax Regime">
                                        <FormControl v-model="form.tax_regime" :options="taxRegimeOpts" />
                                    </FormField>
                                    <FormField label="PAN Linked with Aadhaar">
                                        <FormCheckRadio type="switch" v-model="form.pan_linked_aadhaar" name="pan_aadhaar" :input-value="true" label="Yes" prelabel="No" />
                                    </FormField>
                                    <FormField label="PAN Card Photo" :error="form.errors.pan_card">
                                        <input type="file" accept="image/*" class="text-xs w-full" @change="onDocFileChange('pan_card', panCardPreview, $event)" />
                                    </FormField>
                                </div>
                                <img v-if="panCardPreview" :src="panCardPreview" alt="PAN Card" class="mt-3 h-32 object-contain rounded border bg-slate-50" />
                                <div class="flex flex-wrap gap-6 pt-4 border-t mt-4">
                                    <FormCheckRadio type="switch" v-model="form.epf_enabled" name="epf_enabled" :input-value="true" label="EPF Enabled" />
                                    <FormCheckRadio type="switch" v-model="form.esic_enabled" name="esic_enabled" :input-value="true" label="ESIC Enabled" />
                                    <FormCheckRadio type="switch" v-model="form.pt_enabled" name="pt_enabled" :input-value="true" label="PT Enabled" />
                                    <FormCheckRadio type="switch" v-model="form.lwf_enabled" name="lwf_enabled" :input-value="true" label="LWF Enabled" />
                                </div>
                            </CardBox>
                        </template>

                        <!-- MODULE 5: ADDITIONAL DETAIL -->
                        <template v-else-if="activeModule === 'additional'">
                            <div class="flex gap-2 mb-2">
                                <BaseButton
                                    label="Personal, Address & Family"
                                    :color="additionalSubTab === 'personal' ? 'contrast' : 'white'"
                                    :outline="additionalSubTab !== 'personal'"
                                    small
                                    rounded-full
                                    @click="additionalSubTab = 'personal'"
                                />
                                <BaseButton
                                    label="Education & Remarks"
                                    :color="additionalSubTab === 'education' ? 'contrast' : 'white'"
                                    :outline="additionalSubTab !== 'education'"
                                    small
                                    rounded-full
                                    @click="additionalSubTab = 'education'"
                                />
                            </div>

                            <template v-if="additionalSubTab === 'personal'">
                                <CardBox>
                                    <h3 class="text-base font-bold mb-3">Personal Contact & Demographics</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                        <FormField label="Personal Email" :error="form.errors.personal_email">
                                            <FormControl v-model="form.personal_email" type="email" />
                                        </FormField>
                                        <FormField label="Personal Mobile" :error="form.errors.personal_phone" help="10 digits without 0 or +91">
                                            <FormControl v-model="form.personal_phone" maxlength="10" inputmode="numeric" placeholder="10-digit mobile (no 0 or +91)" @blur="sanitizePhoneField('personal_phone')" />
                                        </FormField>
                                        <FormField label="Blood Group">
                                            <FormControl v-model="form.blood_group" :options="bloodGroupOpts" />
                                        </FormField>
                                        <FormField label="Nationality">
                                            <FormControl v-model="form.nationality" />
                                        </FormField>
                                    </div>
                                </CardBox>

                                <CardBox>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <div>
                                            <h3 class="text-base font-bold mb-3">Present Address</h3>
                                            <div class="space-y-3">
                                                <FormField label="Address Line 1"><FormControl v-model="form.present_address.address1" /></FormField>
                                                <FormField label="Address Line 2"><FormControl v-model="form.present_address.address2" /></FormField>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <FormField label="City"><FormControl v-model="form.present_address.city" /></FormField>
                                                    <FormField label="State">
                                                        <select v-model="form.present_address.state" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                                                            <option v-for="st in indianStateOpts" :key="st.id" :value="st.id">{{ st.label }}</option>
                                                        </select>
                                                    </FormField>
                                                </div>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <FormField label="Postal Code"><FormControl v-model="form.present_address.postal_code" /></FormField>
                                                    <FormField label="Country"><FormControl v-model="form.present_address.country" /></FormField>
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="flex items-center justify-between mb-3">
                                                <h3 class="text-base font-bold">Permanent Address</h3>
                                                <BaseButton :icon="mdiContentCopy" label="Same as Present" color="info" small rounded-full @click="copyPresentToPermanent" />
                                            </div>
                                            <div class="space-y-3">
                                                <FormField label="Address Line 1"><FormControl v-model="form.permanent_address.address1" /></FormField>
                                                <FormField label="Address Line 2"><FormControl v-model="form.permanent_address.address2" /></FormField>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <FormField label="City"><FormControl v-model="form.permanent_address.city" /></FormField>
                                                    <FormField label="State">
                                                        <select v-model="form.permanent_address.state" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                                                            <option v-for="st in indianStateOpts" :key="st.id" :value="st.id">{{ st.label }}</option>
                                                        </select>
                                                    </FormField>
                                                </div>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <FormField label="Postal Code"><FormControl v-model="form.permanent_address.postal_code" /></FormField>
                                                    <FormField label="Country"><FormControl v-model="form.permanent_address.country" /></FormField>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </CardBox>

                                <CardBox>
                                    <h3 class="text-base font-bold mb-3">Family & Emergency Contact</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
                                        <FormField label="Spouse Name"><FormControl v-model="form.family_details.spouse_name" /></FormField>
                                        <FormField label="Spouse DOB"><FormControl v-model="form.family_details.spouse_dob" type="date" /></FormField>
                                        <FormField label="Spouse Occupation"><FormControl v-model="form.family_details.spouse_occupation" /></FormField>
                                        <FormField label="Spouse Phone" :error="form.errors['family_details.spouse_phone']">
                                            <FormControl v-model="form.family_details.spouse_phone" maxlength="10" inputmode="numeric" placeholder="10-digit mobile (no 0 or +91)" @blur="form.family_details.spouse_phone = cleanIndianPhone(form.family_details.spouse_phone)" />
                                        </FormField>
                                        <FormField label="Father Name"><FormControl v-model="form.family_details.father_name" /></FormField>
                                        <FormField label="Father DOB"><FormControl v-model="form.family_details.father_dob" type="date" /></FormField>
                                        <FormField label="Mother Name"><FormControl v-model="form.family_details.mother_name" /></FormField>
                                        <FormField label="Mother DOB"><FormControl v-model="form.family_details.mother_dob" type="date" /></FormField>
                                    </div>
                                    <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <FormField label="Emergency Contact Person" required :error="form.errors.emergency_contact_person">
                                            <FormControl v-model="form.emergency_contact_person" required />
                                        </FormField>
                                        <FormField label="Relationship" :error="form.errors.emergency_contact_relation">
                                            <FormControl v-model="form.emergency_contact_relation" />
                                        </FormField>
                                        <FormField label="Emergency Phone" required :error="form.errors.emergency_contact_phone" help="10 digits without 0 or +91">
                                            <FormControl v-model="form.emergency_contact_phone" required maxlength="10" inputmode="numeric" placeholder="10-digit mobile (no 0 or +91)" @blur="sanitizePhoneField('emergency_contact_phone')" />
                                        </FormField>
                                    </div>
                                </CardBox>
                            </template>

                            <template v-else>
                                <CardBox>
                                    <div class="flex items-center justify-between mb-3">
                                        <div>
                                            <h3 class="text-base font-bold">Employee Education Details</h3>
                                            <p class="text-xs text-gray-500">Academic qualifications and certifications.</p>
                                        </div>
                                        <BaseButton :icon="mdiPlus" label="Add Education" color="info" small rounded-full @click="addEducation" />
                                    </div>
                                    <div v-if="form.education_details.length === 0" class="text-xs text-gray-400 py-3">
                                        No education details added yet.
                                    </div>
                                    <div v-for="(edu, idx) in form.education_details" :key="idx" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end mb-3 border-b pb-3">
                                        <FormField label="Institution"><FormControl v-model="edu.institution" /></FormField>
                                        <FormField label="From-To"><FormControl v-model="edu.period" placeholder="2018-2022" /></FormField>
                                        <FormField label="Level">
                                            <select v-model="edu.level" class="w-full rounded border-gray-300 dark:bg-slate-800 text-sm">
                                                <option v-for="l in educationLevelOpts" :key="l.id" :value="l.id">{{ l.label }}</option>
                                            </select>
                                        </FormField>
                                        <FormField label="Major / Course"><FormControl v-model="edu.major" /></FormField>
                                        <FormField label="GPA / Grade"><FormControl v-model="edu.gpa" /></FormField>
                                        <div>
                                            <BaseButton :icon="mdiTrashCan" color="danger" small rounded-full @click="removeEducation(idx)" />
                                        </div>
                                    </div>
                                </CardBox>

                                <CardBox>
                                    <FormField label="Remarks / Internal Notes" :error="form.errors.remarks">
                                        <FormControl v-model="form.remarks" type="textarea" placeholder="Any onboarding notes or remarks..." />
                                    </FormField>
                                </CardBox>
                            </template>
                        </template>
                    </div>
                </div>

                <!-- Sticky Footer Bar -->
                <div class="fixed bottom-0 right-0 left-0 lg:left-60 bg-white dark:bg-slate-900 border-t border-gray-200 dark:border-slate-700 px-6 py-3 flex items-center justify-end gap-3 z-30 shadow-lg">
                    <Link :href="route('hrms.employees.index')">
                        <BaseButton label="Cancel" color="danger" outline small />
                    </Link>
                    <BaseButton
                        type="submit"
                        color="info"
                        small
                        :label="isEdit ? 'Update Employee' : 'Save employee'"
                        :disabled="form.processing || bankAccountMismatch"
                    />
                </div>
            </form>
        </SectionMain>

        <CardBoxModal
            v-model="rejectModalActive"
            title="Reject / Request Profile Changes"
            buttonLabel="Send Rejection"
            button="danger"
            has-cancel
            @confirm="submitRejectProfile"
        >
            <FormField label="Rejection Reason" required>
                <FormControl v-model="rejectReason" type="textarea" placeholder="Specify what the employee needs to update..." />
            </FormField>
        </CardBoxModal>
    </LayoutAuthenticated>
</template>
