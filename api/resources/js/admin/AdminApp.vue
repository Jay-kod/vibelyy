<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import AppContentEditor from './AppContentEditor.vue';
import ApiIntegrations from './ApiIntegrations.vue';
import DeliveryPointsMap from './DeliveryPointsMap.vue';
import EmailApiSettings from './EmailApiSettings.vue';
import ServiceAreaEditor from './ServiceAreaEditor.vue';
import ServiceAreaOverview from './ServiceAreaOverview.vue';
import { testGoogleMapsBrowserKey } from './googleMapsKeyTest.js';
import { NIGERIAN_CITIES_BY_STATE, NIGERIAN_STATES } from './nigeriaLocationOptions.js';

const root = document.getElementById('admin-app');
const currentSection = ref(root?.dataset.section || 'dashboard');
const isLocalDevelopment = root?.dataset.local === '1';
const user = ref(root?.dataset.user ? JSON.parse(root.dataset.user) : null);
const errorsFromServer = ref(root?.dataset.errors ? JSON.parse(root.dataset.errors) : []);
const demoEmail = root?.dataset.demoEmail || '';
const demoPassword = root?.dataset.demoPassword || '';
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
const initialEmail = new URLSearchParams(window.location.search).get('email') || '';
const projectIconUrl = ref(root?.dataset.projectIconUrl || '/admin/branding-assets/icon');
const faviconUrl = ref('/admin/branding-assets/favicon');
const theme = ref(localStorage.getItem('pikit-admin-theme') || 'dark');
const sidebarOpen = ref(false);
const sidebarNav = ref(null);
const loading = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const adminNotificationUnreadCount = ref(null);
const adminNotificationError = ref('');
const pageData = ref(null);
const dashboardActivity = ref({ data: [], current_page: 1, last_page: 1, per_page: 20, total: 0 });
const dashboardActivitySearch = ref('');
const dashboardActivityPage = ref(1);
const dashboardActivityLoading = ref(false);
const dashboardActivityError = ref('');
const query = ref('');
const selectedStatus = ref('');
const kycStatusDropdownOpen = ref(false);
const kycStatusDropdown = ref(null);
const kycStatusTrigger = ref(null);
const selectedDepot = ref('');
const selectedRider = ref('');
const selectedCustomer = ref('');
const startDate = ref('');
const endDate = ref('');
const modal = ref(null);
const modalData = reactive({});
const detail = ref(null);
const detailLoading = ref(false);
const customerDetail = ref(null);
const customerDetailLoading = ref(false);
const customerAuditLoading = ref('');
const riderActivity = ref(null);
const riderActivityLoading = ref(false);
const kycReview = ref(null);
const kycDocumentUrl = ref('');
const kycDocumentMimeType = ref('');
const kycReviewLoading = ref(false);
const kycReviewSubmitting = ref(false);
const kycReviewReason = ref('');
const kycReviewCheckSaving = ref(false);
const kycReviewHoldSaving = ref(false);
const sensitiveRefund = ref(null);
const passkeyPassword = ref('');
const showLoginPassword = ref(false);
const showPasskeyPassword = ref(false);
const showModalPassword = ref(false);
const showRiderPassword = ref(false);
const passkeyLoading = ref(false);
const totpPassword = ref('');
const showTotpPassword = ref(false);
const totpFieldErrors = reactive({
    password: '',
    resetCode: '',
    setupCode: '',
    deleteCode: '',
    resetConfirmation: '',
    deleteConfirmation: '',
});
const totpCode = ref('');
const totpQr = ref('');
const totpSecret = ref('');
const totpEnabled = ref(false);
const totpLoading = ref(false);
const totpResetMode = ref(false);
const totpResetCode = ref('');
const totpResetConfirmed = ref(false);
const totpResetConfirmedAgain = ref(false);
const totpDeleteMode = ref(false);
const totpDeleteCode = ref('');
const totpDeleteConfirmed = ref(false);
const totpVerification = ref(null);
const totpInputRefs = [];
let resolveTotpVerification = null;
const serviceAreasSaving = ref(false);
const depotMapEditing = ref(false);
const depotMapSaving = ref(false);
const depotMapSelectedId = ref('');
const depotMapDrafts = reactive({});
const depotEditor = ref(null);
const depotEditorSaving = ref(false);
const depotEditorData = reactive({
    name: '',
    city: '',
    state: '',
    address_text: '',
    landmark: '',
    lat: '',
    lng: '',
    is_active: false,
});
const integrationTesting = reactive({});
const integrationResults = reactive({});
const integrationCredentialsSaving = reactive({});
const integrationCredentialsSavedAt = reactive({});
const integrationCredentials = reactive({
    'google-routes': { api_key: '' },
    'google-maps-browser': { api_key: '' },
    'google-signin': { client_id_web: '', client_id_android: '', client_id_ios: '' },
    paystack: { public_key: '', secret_key: '' },
    'brevo-email': { api_key: '', sender_email: '', sender_name: '' },
});
let liveRefreshInterval = null;

function depotCoordinates(depot) {
    if (!depot || depot.lat === null || depot.lat === undefined || depot.lat === ''
        || depot.lng === null || depot.lng === undefined || depot.lng === '') return null;

    const lat = Number(depot.lat);
    const lng = Number(depot.lng);
    if (!Number.isFinite(lat) || lat < -90 || lat > 90 || !Number.isFinite(lng) || lng < -180 || lng > 180) {
        return null;
    }

    return { lat, lng };
}

function mapDistanceKm(first, second) {
    const radians = degrees => degrees * Math.PI / 180;
    const latitudeDelta = radians(second.lat - first.lat);
    const longitudeDelta = radians(second.lng - first.lng);
    const haversine = Math.min(1, Math.max(0,
        Math.sin(latitudeDelta / 2) ** 2
        + Math.cos(radians(first.lat)) * Math.cos(radians(second.lat))
        * Math.sin(longitudeDelta / 2) ** 2,
    ));

    return 6371 * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
}

const navigation = [
    { group: 'Operations', items: [
        { id: 'dashboard', label: 'Dashboard', icon: '◷' },
        { id: 'notifications', label: 'Notifications', icon: '♧' },
        { id: 'assign-queue', label: 'Unassigned jobs', icon: '⇄' },
        { id: 'jobs', label: 'Jobs', icon: '▤' },
        { id: 'riders', label: 'Riders', icon: '♙' },
        { id: 'disputes', label: 'Disputes', icon: '!' },
    ] },
    { group: 'Finance', items: [
        { id: 'payouts', label: 'Payouts', icon: '↗' },
        { id: 'payments', label: 'Payments', icon: '▣' },
        { id: 'refunds', label: 'Refunds', icon: '↶' },
    ] },
    { group: 'People', items: [
        { id: 'customers', label: 'Customers', icon: '♧' },
        { id: 'kyc', label: 'ID checks', icon: '▣' },
    ] },
    { group: 'Configurations', items: [
        { id: 'webhooks', label: 'Webhook activity', icon: '⌁' },
        { id: 'depots', label: 'Depots', icon: '⌂' },
        { id: 'service-areas', label: 'Service areas', icon: '⌖' },
        { id: 'integrations', label: 'Integrations', icon: '⌁' },
        { id: 'email-api', label: 'Email API', icon: '✉' },
        { id: 'pricing', label: 'Pricing', icon: '⚙' },
        { id: 'branding', label: 'Branding', icon: '✦' },
        { id: 'app-content', label: 'App content', icon: '▧' },
    ] },
    { group: 'Administration', items: [
        { id: 'admins', label: 'Team access', icon: '♢' },
        { id: 'admin-security', label: 'Security', icon: '⌑' },
        { id: 'audit-logs', label: 'Audit log', icon: '≡' },
    ] },
];

const pageTitle = computed(() => {
    if (depotEditor.value) return depotEditorIsNew.value ? 'Add depot' : 'Edit depot';
    if (kycReviewLoading.value || kycReview.value) return 'Identity review';
    if (currentSection.value === 'rider-create') return 'Create rider account';
    if (pageData.value?.title) return pageData.value.title;
    return navigation.flatMap(group => group.items).find(item => item.id === currentSection.value)?.label || 'Operations';
});

const isLogin = computed(() => !user.value || currentSection.value === 'login');
const notificationBellLabel = computed(() => {
    if (adminNotificationError.value) return `Notifications unavailable: ${adminNotificationError.value}`;
    const unreadCount = Number(adminNotificationUnreadCount.value) || 0;
    return unreadCount > 0 ? `${unreadCount} unread notifications` : 'Notifications';
});
const isDemoAvailable = computed(() => demoEmail.endsWith('@pikit.test') && demoPassword.length >= 12);
const currentDate = computed(() => new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' }));
const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'morning' : (hour < 17 ? 'afternoon' : 'evening');
});
const currentYear = new Date().getFullYear();
const sectionDescription = computed(() => ({
    notifications: 'Delivery requests and status changes reported to the operations team.',
    jobs: 'Review delivery requests, status history, and operational actions.',
    'assign-queue': 'Paid jobs without a rider, ready for manual dispatch.',
    riders: 'Create rider accounts, review applications, manage availability, and track delivery performance.',
    'rider-create': 'Create a rider login and pending profile. The rider must verify their email before approval.',
    payouts: 'Completed-job earnings and payout references.',
    payments: 'Payment attempts and reasoned refunds.',
    refunds: 'Recorded payment refunds.',
    webhooks: 'Incoming payment webhook events. Failed processing is not durably recorded yet.',
    disputes: 'Investigate open customer issues and resolve with a written note.',
    customers: 'Review complete customer account records and resolve pending customer work.',
    depots: 'Manage pickup locations available to customers.',
    'service-areas': 'Draw and manage the named delivery areas that define where Pikit accepts destinations.',
    integrations: 'Monitor provider configuration and test server-side API connectivity.',
    'email-api': 'Configure Brevo delivery for customer and rider email-verification messages.',
    branding: 'Update the project icon and browser tab favicon.',
    'app-content': 'Edit welcome screens, announcements, help, legal copy, and notification templates.',
    admins: 'Manage administrator access.',
    kyc: 'Review customer identity submissions. Each record and document requires Google Authenticator.',
    'admin-security': 'Manage Google Authenticator for serious administrative actions.',
    'audit-logs': 'A read-only record of administrative changes.',
}[currentSection.value] || 'Review live operations data.'));
const actionFields = computed(() => modal.value?.fields || []);
const riderFormFields = [
    { key: 'name', label: 'Rider full name', type: 'text', required: true },
    { key: 'email', label: 'Rider email', type: 'email', required: true },
    { key: 'phone', label: 'Phone number', type: 'tel', required: true },
    { key: 'password', label: 'Initial password (12+ characters)', type: 'password', required: true, hint: 'Use at least 12 characters with lowercase, uppercase, a number, and a symbol.' },
    { key: 'password_confirmation', label: 'Confirm initial password', type: 'password', required: true },
    { key: 'vehicle_type', label: 'Vehicle type', type: 'select', required: true, options: [
        { value: 'bike', label: 'Bike' },
        { value: 'tricycle', label: 'Tricycle' },
        { value: 'car', label: 'Car' },
    ] },
    { key: 'guarantor_name', label: 'Guarantor name', type: 'text', required: true },
    { key: 'guarantor_phone', label: 'Guarantor phone', type: 'tel', required: true },
];
const riderFormData = reactive({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    vehicle_type: '',
    guarantor_name: '',
    guarantor_phone: '',
});
const riderFormSubmitting = ref(false);
const depotEditorIsNew = computed(() => Boolean(depotEditor.value && !depotEditor.value.id));
const kycDocumentIsImage = computed(() => kycDocumentMimeType.value.toLowerCase().startsWith('image/'));
const kycDocumentPreviewUrl = computed(() => `${kycDocumentUrl.value}#zoom=page-fit&toolbar=0&navpanes=0`);
const depotFormPoint = computed(() => {
    if (!modal.value || !['depot.create', 'depot.update'].includes(modal.value.action)) return null;

    return {
        id: modal.value.row?.id,
        name: modalData.name || modal.value.row?.name || 'New depot',
        address_text: modalData.address_text || modal.value.row?.address_text || '',
        city: modalData.city || modal.value.row?.city || '',
        state: modalData.state || modal.value.row?.state || '',
        lat: modalData.lat,
        lng: modalData.lng,
    };
});
const depotMapCenter = computed(() => {
    const depot = (pageData.value?.rows || []).find(row => {
        const lat = Number(row.lat);
        const lng = Number(row.lng);
        return row.lat !== null && row.lat !== '' && row.lng !== null && row.lng !== ''
            && Number.isFinite(lat) && lat >= -90 && lat <= 90
            && Number.isFinite(lng) && lng >= -180 && lng <= 180;
    });

    return depot ? [Number(depot.lat), Number(depot.lng)] : [];
});
const depotMapPoints = computed(() => (pageData.value?.rows || []).map(depot => {
    const draft = depotMapDrafts[depot.id];
    return draft ? { ...depot, ...draft } : depot;
}));
const depotMapEditablePoints = computed(() => depotMapPoints.value.filter(depot => depotCoordinates(depot)));
const depotMapChangedCount = computed(() => Object.keys(depotMapDrafts).length);
const depotMapDraftRows = computed(() => Object.entries(depotMapDrafts)
    .map(([id, location]) => {
        const depot = (pageData.value?.rows || []).find(row => String(row.id) === id);
        return depot ? { ...depot, ...location } : null;
    })
    .filter(Boolean));
const depotEditorLocationContext = computed(() => {
    if (!depotEditor.value) return { center: null, points: [], needsRelocation: false };

    const city = String(depotEditorData.city || depotEditor.value.city || '').trim().toLowerCase();
    const state = String(depotEditorData.state || depotEditor.value.state || '').trim().toLowerCase();
    const candidates = (pageData.value?.rows || [])
        .filter(depot => String(depot.id) !== String(depotEditor.value.id)
            && String(depot.city || '').trim().toLowerCase() === city
            && String(depot.state || '').trim().toLowerCase() === state)
        .map(depot => {
            const coordinates = depotCoordinates(depot);
            return coordinates ? { ...depot, ...coordinates } : null;
        })
        .filter(Boolean);
    const current = depotCoordinates(depotEditorData);
    const currentHasNearbyDepot = current
        && candidates.some(point => mapDistanceKm(current, point) <= 50);

    if (current && (currentHasNearbyDepot || !candidates.length)) {
        return {
            center: current,
            points: candidates.filter(point => mapDistanceKm(current, point) <= 50),
            needsRelocation: false,
        };
    }

    if (!candidates.length) {
        const fallback = depotCoordinates((pageData.value?.rows || []).find(depotCoordinates));
        return { center: fallback, points: [], needsRelocation: Boolean(current && fallback) };
    }

    const anchor = candidates.reduce((best, candidate) => {
        const totalDistance = candidates.reduce((total, point) => total + mapDistanceKm(candidate, point), 0);
        return !best || totalDistance < best.totalDistance
            ? { point: candidate, totalDistance }
            : best;
    }, null).point;

    return {
        center: anchor,
        points: candidates.filter(point => mapDistanceKm(anchor, point) <= 50),
        needsRelocation: Boolean(current && mapDistanceKm(current, anchor) > 50),
    };
});
const depotEditorReferencePoints = computed(() => depotEditorLocationContext.value.points);
const depotEditorMapCenter = computed(() => {
    const center = depotEditorLocationContext.value.center || depotMapCenter.value;
    return center ? [center.lat, center.lng] : [];
});
const depotEditorPinNeedsRelocation = computed(() => depotEditorLocationContext.value.needsRelocation);
const depotEditorPoint = computed(() => {
    if (!depotEditor.value) return null;

    return {
        id: depotEditor.value.id,
        name: depotEditorData.name || depotEditor.value.name || 'Depot location',
        address_text: depotEditorData.address_text || depotEditor.value.address_text || '',
        city: depotEditorData.city || depotEditor.value.city || '',
        state: depotEditorData.state || depotEditor.value.state || '',
        lat: depotEditorData.lat,
        lng: depotEditorData.lng,
    };
});
const kycReviewChecks = computed(() => kycReview.value?.security_checks || []);
const kycChecksRecorded = computed(() => kycReviewChecks.value.length > 0
    && kycReviewChecks.value.every(check => ['passed', 'failed'].includes(check.result)));
const kycAllChecksPassed = computed(() => kycChecksRecorded.value
    && kycReviewChecks.value.every(check => check.result === 'passed'));
const kycHasFailedCheck = computed(() => kycReviewChecks.value.some(check => check.result === 'failed'));
const kycReviewOnHold = computed(() => kycReview.value?.security_check_progress?.on_hold === true);
const filteredRows = computed(() => {
    const rows = pageData.value?.rows || [];
    const term = query.value.trim().toLowerCase();
    return rows.filter(row => {
        const matchesText = !term || Object.values(row).some(value => String(value ?? '').toLowerCase().includes(term));
        const matchesStatus = !selectedStatus.value || String(row.status || row.payout_status || '') === selectedStatus.value;
        const matchesDepot = !selectedDepot.value || String(row.depot_id || '') === selectedDepot.value;
        const matchesRider = !selectedRider.value || String(row.rider_id || '') === selectedRider.value;
        const matchesCustomer = !selectedCustomer.value || String(row.customer_id || '') === selectedCustomer.value;
        const rowDate = String(row.created_at || '').slice(0, 10);
        const matchesStart = !startDate.value || rowDate >= startDate.value;
        const matchesEnd = !endDate.value || rowDate <= endDate.value;
        return matchesText && matchesStatus && matchesDepot && matchesRider && matchesCustomer && matchesStart && matchesEnd;
    });
});
const riderRows = computed(() => pageData.value?.rows || []);
const riderStatusOptions = computed(() => [...new Set(riderRows.value.map(row => String(row.status || '')).filter(Boolean))].sort());
const riderSummaryCards = computed(() => {
    const rows = riderRows.value;
    return [
        { label: 'Riders shown', value: rows.length, note: 'Latest 100 profiles' },
        { label: 'Pending approval', value: rows.filter(row => row.status === 'pending').length, note: 'Awaiting review' },
        { label: 'Approved', value: rows.filter(row => row.status === 'approved').length, note: 'Eligible for assignments' },
        { label: 'Available now', value: rows.filter(row => row.status === 'approved' && row.available).length, note: 'Ready for jobs' },
    ];
});
const kycStatusOptions = computed(() => {
    const rows = pageData.value?.rows || [];
    const statuses = [...new Set(rows.map(row => String(row.status || '')).filter(Boolean))].sort();
    return [
        { value: '', label: 'All statuses', count: rows.length },
        ...statuses.map(status => ({
            value: status,
            label: status.replaceAll('_', ' '),
            count: rows.filter(row => String(row.status || '') === status).length,
        })),
    ];
});
const selectedKycStatusLabel = computed(() => (
    kycStatusOptions.value.find(option => option.value === selectedStatus.value)?.label || 'All statuses'
));

function setTheme(next = theme.value === 'dark' ? 'light' : 'dark') {
    theme.value = next;
    document.documentElement.dataset.theme = next;
    localStorage.setItem('pikit-admin-theme', next);
}

function toggleKycStatusDropdown() {
    kycStatusDropdownOpen.value = !kycStatusDropdownOpen.value;
}

function openKycStatusDropdownWithKeyboard(event) {
    if (event.key === 'Escape' && kycStatusDropdownOpen.value) {
        event.preventDefault();
        kycStatusDropdownOpen.value = false;
        return;
    }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    event.preventDefault();
    kycStatusDropdownOpen.value = true;
    nextTick(() => {
        const options = [...(kycStatusDropdown.value?.querySelectorAll('[role="option"]') || [])];
        const selectedIndex = kycStatusOptions.value.findIndex(option => option.value === selectedStatus.value);
        options[Math.max(0, selectedIndex)]?.focus();
    });
}

function handleKycStatusMenuKeydown(event) {
    const options = [...(kycStatusDropdown.value?.querySelectorAll('[role="option"]') || [])];
    const currentIndex = options.indexOf(document.activeElement);
    let nextIndex = currentIndex;

    if (event.key === 'Escape') {
        event.preventDefault();
        kycStatusDropdownOpen.value = false;
        kycStatusTrigger.value?.focus();
        return;
    }
    if (event.key === 'Tab') {
        kycStatusDropdownOpen.value = false;
        return;
    }
    if (event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % options.length;
    else if (event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + options.length) % options.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = options.length - 1;
    else return;

    event.preventDefault();
    options[nextIndex]?.focus();
}

function selectKycStatus(status) {
    selectedStatus.value = status;
    kycStatusDropdownOpen.value = false;
    nextTick(() => kycStatusTrigger.value?.focus());
}

function closeKycStatusDropdownOnOutsidePointer(event) {
    if (kycStatusDropdownOpen.value && !kycStatusDropdown.value?.contains(event.target)) {
        kycStatusDropdownOpen.value = false;
    }
}

function navigate(section) {
    const sectionChanged = currentSection.value !== section;
    currentSection.value = section;
    pageData.value = null;
    const path = section === 'dashboard'
        ? '/admin'
        : (section === 'rider-create' ? '/admin/riders/create' : `/admin/${section}`);
    window.history.pushState({}, '', path);
    sidebarOpen.value = false;
    query.value = '';
    selectedStatus.value = '';
    selectedDepot.value = '';
    selectedRider.value = '';
    selectedCustomer.value = '';
    startDate.value = '';
    endDate.value = '';
    if (!sectionChanged) loadSection();
}

function revealActiveSidebarLink() {
    const nav = sidebarNav.value;
    const activeLink = nav?.querySelector('.admin-nav-link-active');
    if (!nav || !activeLink) return;

    const navRect = nav.getBoundingClientRect();
    const linkRect = activeLink.getBoundingClientRect();
    const topOffset = linkRect.top - navRect.top;
    const bottomOffset = linkRect.bottom - navRect.bottom;
    if (topOffset < 0 || bottomOffset > 0) {
        nav.scrollTo({
            top: Math.max(0, nav.scrollTop + topOffset - (nav.clientHeight - activeLink.offsetHeight) / 2),
            behavior: 'smooth',
        });
    }
}

watch([currentSection, sidebarOpen], async () => {
    await nextTick();
    requestAnimationFrame(revealActiveSidebarLink);
}, { flush: 'post' });

function readPageFromLocation() {
    const path = window.location.pathname;
    const match = path.match(/^\/admin(?:\/([^/]+))?$/);
    if (path === '/admin/riders/create' || (match && match[1] !== 'login')) {
        const section = path === '/admin/riders/create' ? 'rider-create' : (match[1] || 'dashboard');
        const sectionChanged = currentSection.value !== section;
        currentSection.value = section;
        pageData.value = null;
        if (!sectionChanged) loadSection();
    }
}

function refreshLiveDataWhenVisible() {
    if (document.hidden || isLogin.value) return;
    refreshAdminUnreadCount();
    if (currentSection.value === 'dashboard' && pageData.value && !dashboardActivityLoading.value) {
        loadDashboardActivity(dashboardActivityPage.value);
        return;
    }
    if (['customers', 'notifications'].includes(currentSection.value) && !loading.value) {
        loadSection();
    }
}

async function refreshAdminUnreadCount() {
    if (isLogin.value || document.hidden) return;
    try {
        const response = await requestJson('/admin/api/notifications/unread-count', { cache: 'no-store' });
        adminNotificationUnreadCount.value = Number(response.unread_count) || 0;
        adminNotificationError.value = '';
    } catch (error) {
        adminNotificationError.value = error.message || 'Notification status is unavailable.';
    }
}

async function requestJson(url, options = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken,
        ...(options.headers || {}),
    };
    const response = await fetch(url, { credentials: 'same-origin', ...options, headers });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = payload.errors ? Object.values(payload.errors).flat().join(' ') : '';
        const error = new Error(validation || payload.message || `Request failed (${response.status}).`);
        error.validationErrors = payload.errors || {};
        throw error;
    }
    return payload;
}

async function loadDashboardActivity(page = 1) {
    if (isLogin.value) return;
    dashboardActivityLoading.value = true;
    dashboardActivityError.value = '';
    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: String(dashboardActivity.value.per_page),
        });
        const search = dashboardActivitySearch.value.trim();
        if (search) params.set('search', search);
        const response = await requestJson(`/admin/api/dashboard/activity?${params.toString()}`);
        dashboardActivity.value = response;
        dashboardActivityPage.value = response.current_page;
    } catch (error) {
        dashboardActivityError.value = error.message || 'Activity history could not be loaded.';
    } finally {
        dashboardActivityLoading.value = false;
    }
}

function searchDashboardActivity() {
    loadDashboardActivity(1);
}

function clearDashboardActivitySearch() {
    dashboardActivitySearch.value = '';
    loadDashboardActivity(1);
}

async function loadSection() {
    if (isLogin.value || currentSection.value === 'rider-create') return;
    loading.value = true;
    errorMessage.value = '';
    try {
        const params = new URLSearchParams();
        if (currentSection.value === 'jobs') {
            if (selectedStatus.value) params.set('status', selectedStatus.value);
            if (selectedDepot.value) params.set('depot_id', selectedDepot.value);
            if (selectedRider.value) params.set('rider_id', selectedRider.value);
            if (selectedCustomer.value) params.set('customer_id', selectedCustomer.value);
            if (startDate.value) params.set('from', startDate.value);
            if (endDate.value) params.set('to', endDate.value);
        }
        const suffix = params.toString() ? `?${params.toString()}` : '';
        const response = await requestJson(`/admin/api/sections/${encodeURIComponent(currentSection.value)}${suffix}`);
        pageData.value = response;
        if (currentSection.value === 'dashboard') {
            await loadDashboardActivity(1);
        }
        if (currentSection.value === 'notifications') {
            adminNotificationUnreadCount.value = Number(response.unread_count) || 0;
        }
        if (['integrations', 'email-api'].includes(currentSection.value)) {
            const credentialResponse = await requestJson('/admin/api/integrations/credentials', { cache: 'no-store' });
            if (!credentialResponse.credentials || typeof credentialResponse.credentials !== 'object') {
                throw new Error('Saved integration credentials could not be loaded.');
            }
            Object.assign(integrationCredentials, credentialResponse.credentials);
        }
        if (currentSection.value === 'admin-security') {
            const totpStatus = await requestJson('/admin/api/admin-security/totp/status');
            totpEnabled.value = totpStatus.enabled;
        }
        if (currentSection.value === 'branding') {
            const cacheBust = `?v=${Date.now()}`;
            projectIconUrl.value = `${response.project_icon_url}${cacheBust}`;
            faviconUrl.value = `${response.favicon_url}${cacheBust}`;
            const favicon = document.querySelector('link[rel="icon"]');
            if (favicon) favicon.href = faviconUrl.value;
        }
        return response;
    } catch (error) {
        errorMessage.value = error.message || 'Could not load this page. Please try again.';
    } finally {
        loading.value = false;
    }
    return null;
}

async function markNotificationRead(notificationId) {
    errorMessage.value = '';
    successMessage.value = '';
    try {
        await requestJson(`/admin/api/notifications/${encodeURIComponent(notificationId)}/read`, {
            method: 'PATCH',
        });
        await Promise.all([loadSection(), refreshAdminUnreadCount()]);
        successMessage.value = 'Notification marked as read.';
    } catch (error) {
        errorMessage.value = error.message || 'Could not mark this notification as read.';
    }
}

async function uploadBrandingAsset(kind, event) {
    const file = event.target.files?.[0];
    if (!file) return;

    const field = kind === 'project-icon' ? 'project_icon' : 'favicon';
    const formData = new FormData();
    formData.append(field, file);
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await requestJson(`/admin/api/actions/branding.${kind}`, {
            method: 'POST',
            body: formData,
        });
        const refreshed = await loadSection();
        if (refreshed) {
            successMessage.value = kind === 'project-icon'
                ? 'Project icon updated.'
                : 'Browser favicon updated.';
        }
    } catch (error) {
        errorMessage.value = error.message || 'Could not update this branding image.';
    } finally {
        event.target.value = '';
    }
}

function actionDefinition(action, row = {}) {
    const definitions = {
        'job.assign': { title: 'Assign rider', submit: 'Assign rider', fields: [
            { key: 'rider_id', label: 'Available rider', type: 'select', required: true, options: (pageData.value?.riders || []).map(rider => ({ value: rider.id, label: rider.name })) },
            { key: 'reason', label: 'Assignment reason', type: 'textarea', required: true },
        ] },
        'job.reassign': { title: 'Reassign rider', submit: 'Reassign rider', fields: [
            { key: 'rider_id', label: 'Available rider', type: 'select', required: true, options: (pageData.value?.riders || []).filter(rider => rider.user_id !== row.rider_id).map(rider => ({ value: rider.id, label: rider.name })) },
            { key: 'reason', label: 'Reassignment reason', type: 'textarea', required: true },
        ] },
        'job.cancel': { title: 'Cancel job', submit: 'Confirm cancellation', danger: true, fields: [{ key: 'reason', label: 'Cancellation reason', type: 'textarea', required: true }] },
        'job.fail': { title: 'Mark job failed', submit: 'Mark failed', danger: true, fields: [{ key: 'reason', label: 'Failure reason', type: 'textarea', required: true }] },
        'job.refund': { title: 'Refund job', submit: 'Process refund', danger: true, fields: [
            { key: 'amount_kobo', label: 'Amount in kobo (leave blank for full refund)', type: 'number', min: 1 },
            { key: 'via_paystack', label: 'Refund method', type: 'select', options: [
                { value: '0', label: 'Record manual refund only' },
                { value: '1', label: 'Issue refund via Paystack API' },
            ] },
            { key: 'reason', label: 'Refund reason', type: 'textarea', required: true },
        ] },
        'refund.request-details': { title: 'Request customer bank details', submit: 'Send request', fields: [
            { key: 'reason', label: 'Reason for bank transfer', type: 'textarea', required: true },
        ] },
        'job.open-dispute': { title: 'Open dispute', submit: 'Open dispute', fields: [{ key: 'reason', label: 'Dispute reason', type: 'textarea', required: true }] },
        'job.add-note': { title: 'Add internal note', submit: 'Add note', fields: [{ key: 'body', label: 'Internal note', type: 'textarea', required: true }] },
        'kyc.request-document': { title: 'Request replacement document', submit: 'Request resubmission', danger: true, fields: [
            { key: 'reason', label: 'Reason for replacement request', type: 'textarea', required: true },
        ] },
        'rider.suspend': { title: 'Suspend rider', submit: 'Suspend rider', danger: true, fields: [{ key: 'reason', label: 'Suspension reason', type: 'textarea', required: true }] },
        'rider.password-reset': {
            title: 'Send password reset link',
            submit: 'Send reset link',
            description: 'A secure password reset link will be emailed to this rider. Their current password will not be shown or changed by the admin.',
            fields: [],
        },
        'customer.suspend': { title: 'Suspend customer', submit: 'Suspend account', danger: true, fields: [{ key: 'reason', label: 'Suspension reason', type: 'textarea', required: true }] },
        'payout.pay': { title: 'Record payout', submit: 'Mark paid', fields: [{ key: 'reference', label: 'Payment reference', type: 'text', required: true }] },
        'payment.refund': { title: 'Refund payment', submit: 'Process refund', danger: true, fields: [
            { key: 'amount_kobo', label: 'Amount in kobo (leave blank for full refund)', type: 'number', min: 1 },
            { key: 'via_paystack', label: 'Refund method', type: 'select', options: [
                { value: '0', label: 'Record manual refund only' },
                { value: '1', label: 'Issue refund via Paystack API' },
            ] },
            { key: 'reason', label: 'Refund reason', type: 'textarea', required: true },
        ] },
        'dispute.resolve': { title: 'Resolve dispute', submit: 'Resolve dispute', fields: [
            { key: 'job_outcome', label: 'Job outcome (optional)', type: 'select', options: [
                { value: '', label: 'Keep job disputed' },
                { value: 'completed', label: 'Mark job completed' },
                { value: 'cancelled', label: 'Cancel job' },
            ] },
            { key: 'note', label: 'Resolution note', type: 'textarea', required: true },
        ] },
        'dispute.refund': { title: 'Refund disputed job', submit: 'Process refund', danger: true, fields: [
            { key: 'amount_kobo', label: 'Amount in kobo (leave blank for full refund)', type: 'number', min: 1 },
            { key: 'via_paystack', label: 'Refund method', type: 'select', options: [
                { value: '0', label: 'Record manual refund only' },
                { value: '1', label: 'Issue refund via Paystack API' },
            ] },
            { key: 'reason', label: 'Refund reason', type: 'textarea', required: true },
        ] },
    };
    return definitions[action];
}

function openAction(action, row = null, override = {}) {
    const definition = actionDefinition(action, row || {});
    if (!definition) {
        showMessage('That action is not available.');
        return;
    }
    Object.keys(modalData).forEach(key => delete modalData[key]);
    showModalPassword.value = false;
    modal.value = { action, row, ...definition, ...override };
}

function openForm(action, row = null, fields = [], title = 'Create record', submit = 'Save') {
    Object.keys(modalData).forEach(key => delete modalData[key]);
    showModalPassword.value = false;
    for (const field of fields) {
        if (row && row[field.key] !== undefined) modalData[field.key] = row[field.key];
    }
    modal.value = { action, row, title, submit, fields };
}

function openPricingForm(kind, row = null) {
    const feeField = {
        key: 'fee_naira',
        label: 'Customer fee (Naira)',
        type: 'money-naira',
        required: true,
        hint: 'Enter naira; the two digits after the decimal are kobo. Example: 1,250.50.',
    };
    const forms = {
        distance: [
            { key: 'min_km', label: 'Range starts at (km)', type: 'number', step: '0.01', required: true },
            { key: 'max_km', label: 'Range ends at (km)', type: 'number', step: '0.01', required: true },
            feeField,
        ],
        speed: [
            { key: 'name', label: 'Name', type: 'text', required: true },
            feeField,
            { key: 'sla_minutes', label: 'SLA (minutes)', type: 'number', required: true },
            { key: 'is_active', label: 'Active', type: 'checkbox' },
        ],
        size: [
            { key: 'name', label: 'Name', type: 'text', required: true },
            feeField,
            { key: 'max_weight_kg', label: 'Maximum weight (kg)', type: 'number', step: '0.01', min: '0.01' },
            { key: 'description', label: 'Description', type: 'textarea' },
            { key: 'is_active', label: 'Active', type: 'checkbox' },
        ],
        setting: [
            { key: 'key', label: 'Setting', type: 'select', required: true, options: [
                { value: 'base_fee_kobo', label: 'Base fee (Naira)' },
                { value: 'commission_percent', label: 'Commission percent' },
                { value: 'free_waiting_minutes', label: 'Free waiting minutes' },
                { value: 'waiting_fee_per_10min_kobo', label: 'Waiting fee per 10 minutes (Naira)' },
                { value: 'unpaid_job_expiry_minutes', label: 'Unpaid job expiry (minutes)' },
            ] },
            { key: 'value', label: 'Value', type: 'number', required: true },
        ],
    };
    const action = row ? `pricing.${kind}.update` : `pricing.${kind}.create`;
    const settingIsMoney = kind === 'setting' && row?.key.endsWith('_kobo');
    const fields = kind === 'setting' && row
        ? (settingIsMoney
            ? [{ key: 'value_naira', label: 'Amount (Naira)', type: 'money-naira', required: true, hint: 'Enter naira; the two digits after the decimal are kobo.' }]
            : forms.setting.filter(field => field.key !== 'key'))
        : forms[kind];
    const formRow = row && kind === 'setting' && settingIsMoney
        ? { ...row, value_naira: koboToNairaInput(row.value) }
        : (row && kind !== 'setting' ? { ...row, fee_naira: koboToNairaInput(row.fee_kobo) } : row);
    openForm(action, formRow, fields, row ? `Edit ${kind}` : `Add ${kind}`, 'Save');
}

function openDepotForm(row = null) {
    if (depotMapSaving.value) return;
    if (depotMapEditing.value && depotMapChangedCount.value) {
        errorMessage.value = 'Save or cancel staged map pin changes before editing a depot.';
        return;
    }

    cancelDepotMapEditing();
    modal.value = null;
    depotEditor.value = row || {};
    Object.assign(depotEditorData, {
        name: row?.name || '',
        city: row?.city || '',
        state: row?.state || '',
        address_text: row?.address_text || '',
        landmark: row?.landmark || '',
        lat: row?.lat ?? '',
        lng: row?.lng ?? '',
        is_active: row ? Boolean(row.is_active) : true,
    });
    errorMessage.value = '';
    successMessage.value = '';
}

function updateDepotMapCoordinates(point) {
    modalData.lat = point.lat;
    modalData.lng = point.lng;
}

function updateDepotEditorMapCoordinates(point) {
    depotEditorData.lat = point.lat;
    depotEditorData.lng = point.lng;
}

function closeDepotEditor() {
    if (depotEditorSaving.value) return;
    depotEditor.value = null;
}

async function saveDepotEditor() {
    if (!depotEditor.value || depotEditorSaving.value) return;

    const creating = depotEditorIsNew.value;
    const endpoint = creating
        ? '/admin/api/actions/depot.create'
        : `/admin/api/actions/depot.update/${encodeURIComponent(depotEditor.value.id)}`;
    depotEditorSaving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await requestJson(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name: depotEditorData.name,
                city: depotEditorData.city,
                state: depotEditorData.state,
                address_text: depotEditorData.address_text,
                landmark: depotEditorData.landmark || null,
                lat: depotEditorData.lat === '' ? null : depotEditorData.lat,
                lng: depotEditorData.lng === '' ? null : depotEditorData.lng,
                is_active: depotEditorData.is_active,
            }),
        });

        const refreshed = await loadSection();
        depotEditor.value = null;
        if (refreshed) {
            successMessage.value = creating
                ? 'Depot created. The pickup map now shows its location.'
                : 'Depot saved. The pickup map now shows its updated location.';
        } else {
            errorMessage.value = creating
                ? 'Depot created, but the depot list could not be refreshed. Use Refresh to update the map.'
                : 'Depot saved, but the depot list could not be refreshed. Use Refresh to update the map.';
        }
    } catch (error) {
        errorMessage.value = error.message || 'The depot could not be saved.';
    } finally {
        depotEditorSaving.value = false;
    }
}

function stageDepotMapCoordinate(point) {
    const depot = (pageData.value?.rows || []).find(row => String(row.id) === String(point.id));
    if (!depot) return;

    const lat = Number(point.lat);
    const lng = Number(point.lng);
    if (Number(depot.lat) === lat && Number(depot.lng) === lng) {
        delete depotMapDrafts[depot.id];
        return;
    }

    depotMapDrafts[depot.id] = { lat, lng };
}

function startDepotMapEditing() {
    depotMapSelectedId.value = '';
    depotMapEditing.value = true;
}

function cancelDepotMapEditing() {
    if (depotMapSaving.value) return;

    Object.keys(depotMapDrafts).forEach(id => delete depotMapDrafts[id]);
    depotMapEditing.value = false;
    depotMapSelectedId.value = '';
}

async function saveDepotMapLocations() {
    const pending = Object.entries(depotMapDrafts);
    if (!pending.length || depotMapSaving.value) return;

    depotMapSaving.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    let savedCount = 0;

    try {
        for (const [id, location] of pending) {
            const depot = (pageData.value?.rows || []).find(row => String(row.id) === id);
            if (!depot) throw new Error(`Depot ${id} is no longer available. Reload the page and try again.`);

            await requestJson(`/admin/api/actions/depot.update/${encodeURIComponent(id)}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    name: depot.name,
                    city: depot.city,
                    state: depot.state,
                    address_text: depot.address_text,
                    landmark: depot.landmark,
                    lat: location.lat,
                    lng: location.lng,
                    is_active: depot.is_active,
                }),
            });

            depot.lat = location.lat;
            depot.lng = location.lng;
            delete depotMapDrafts[id];
            savedCount += 1;
        }

        depotMapEditing.value = false;
        depotMapSelectedId.value = '';
        const refreshed = await loadSection();
        if (refreshed) {
            successMessage.value = `${savedCount} depot location${savedCount === 1 ? '' : 's'} saved to the database; the overview map is refreshed.`;
        }
    } catch (error) {
        const progress = savedCount
            ? `${savedCount} of ${pending.length} depot locations were saved before the next update failed. `
            : '';
        errorMessage.value = `${progress}${error.message || 'Depot locations could not be saved.'}`;
    } finally {
        depotMapSaving.value = false;
    }
}

function openAdminForm(row = null) {
    const fields = [
        { key: 'name', label: 'Name', type: 'text', required: true },
        { key: 'email', label: 'Email', type: 'email', required: true },
    ];
    if (!row) fields.push({ key: 'password', label: 'Temporary password (minimum 12 characters)', type: 'password', required: true });
    openForm(row ? 'admin.update' : 'admin.create', row, fields, row ? 'Edit admin user' : 'Add admin user');
}

function openRiderPage() {
    Object.keys(riderFormData).forEach(key => { riderFormData[key] = ''; });
    showRiderPassword.value = false;
    errorMessage.value = '';
    successMessage.value = '';
    navigate('rider-create');
}

async function submitRiderPage() {
    if (riderFormSubmitting.value) return;
    riderFormSubmitting.value = true;
    try {
        await runAction('rider.create', null, { ...riderFormData });
    } finally {
        riderFormSubmitting.value = false;
    }
}

function rowActions(row) {
    if (currentSection.value === 'notifications') {
        return row.read_at
            ? []
            : [{ label: 'Mark read', run: () => markNotificationRead(row.id) }];
    }
    if (currentSection.value === 'jobs') {
        const actions = [{ label: 'Open details', inline: true, run: () => openJobDetail(row.id) }];
        if (row.status === 'paid' && !row.rider_id) actions.push({ label: 'Assign', run: () => openAction('job.assign', row) });
        if (row.status === 'rider_assigned') actions.push({ label: 'Reassign', run: () => openAction('job.reassign', row) });
        if (['awaiting_payment', 'paid', 'rider_assigned', 'at_depot'].includes(row.status)) actions.push({ label: 'Cancel', danger: true, run: () => openAction('job.cancel', row) });
        if (['at_depot', 'arrived'].includes(row.status)) actions.push({ label: 'Mark failed', danger: true, run: () => openAction('job.fail', row) });
        if (row.status === 'delivered') actions.push({ label: 'Mark completed', primary: true, run: () => runAction('job.complete', row.id, {}) });
        if (['paid', 'failed_pickup', 'failed_delivery', 'disputed', 'cancelled'].includes(row.status)) actions.push({ label: 'Refund', danger: true, run: () => openAction('job.refund', row) });
        if (!['completed', 'refunded', 'awaiting_payment', 'cancelled'].includes(row.status)) actions.push({ label: 'Open dispute', run: () => openAction('job.open-dispute', row) });
        return actions;
    }
    if (currentSection.value === 'assign-queue') return [{ label: 'Assign rider', primary: true, run: () => openAction('job.assign', row) }];
    if (currentSection.value === 'riders') {
        const actions = [];
        actions.push({ label: 'View activity', inline: true, run: () => openRiderActivity(row.id) });
        actions.push({ label: 'Reset password', run: () => openAction('rider.password-reset', row) });
        if (row.status === 'pending' && row.email_verified) actions.push({ label: 'Approve', primary: true, run: () => runAction('rider.approve', row.id, {}) });
        if (row.status === 'pending' && !row.email_verified) actions.push({ label: 'Verify email first', disabled: true });
        if (row.status !== 'suspended') actions.push({ label: 'Suspend', danger: true, run: () => openAction('rider.suspend', row) });
        if (row.status === 'approved') actions.push({ label: row.available ? 'Set unavailable' : 'Set available', run: () => runAction('rider.availability', row.id, { available: !row.available }) });
        return actions;
    }
    if (currentSection.value === 'payouts' && row.payout_status !== 'paid') return [{ label: 'Mark paid', primary: true, run: () => openAction('payout.pay', row) }];
    if (currentSection.value === 'payments' && row.status === 'success') return [{ label: 'Refund', danger: true, run: () => openAction('payment.refund', row) }];
    if (currentSection.value === 'refunds') {
        if (row.details_request_status === 'submitted') {
            return [{ label: 'View bank details', primary: true, run: () => openSensitiveRefundDetails(row) }];
        }
        if (row.details_request_status === 'requested') return [];
        return [{ label: 'Request bank details', run: () => openAction('refund.request-details', row) }];
    }
    if (currentSection.value === 'kyc') return [{ label: 'Review identity', primary: row.status === 'pending', run: () => openKycReview(row) }];
    if (currentSection.value === 'disputes' && row.status === 'open') return [
        { label: 'View evidence', run: () => openJobDetail(row.job_id) },
        { label: 'Resolve', primary: true, run: () => openAction('dispute.resolve', row) },
        { label: 'Refund job', danger: true, run: () => openAction('dispute.refund', row) },
    ];
    if (currentSection.value === 'customers') {
        const actions = [{ label: 'Audit customer', inline: true, run: () => openCustomerAudit(row.id) }];
        if (row.status === 'active') actions.push({ label: 'Suspend account', danger: true, run: () => openAction('customer.suspend', row) });
        return actions;
    }
    if (currentSection.value === 'depots') return [
        { label: 'Edit', run: () => openDepotForm(row) },
        { label: row.is_active ? 'Deactivate' : 'Activate', danger: row.is_active, run: () => runAction('depot.toggle', row.id, {}) },
    ];
    if (currentSection.value === 'admins') return [
        { label: 'Edit', run: () => openAdminForm(row) },
        { label: row.status === 'active' ? 'Suspend' : 'Restore', danger: row.status === 'active', run: () => openForm('admin.status', row, [{ key: 'status', label: 'Access status', type: 'select', required: true, options: [{ value: row.status === 'active' ? 'suspended' : 'active', label: row.status === 'active' ? 'Suspend access' : 'Restore access' }] }], 'Change admin access', 'Confirm') },
    ];
    return [];
}

async function runAction(action, recordId, values) {
    const isKycReplacementRequest = action === 'kyc.request-document';
    const isRiderPasswordReset = action === 'rider.password-reset';
    const path = isKycReplacementRequest
        ? `/admin/api/kyc/${recordId}/replacement-request`
        : (isRiderPasswordReset
            ? `/admin/api/riders/${recordId}/password-reset`
        : (action === 'rider.create'
            ? '/admin/api/riders'
            : `/admin/api/actions/${encodeURIComponent(action)}${recordId ? `/${recordId}` : ''}`));
    try {
        if (isKycReplacementRequest) {
            if (! await requestTotpVerification(`kyc:${recordId}`)) return;
        } else if ([
            'payout.pay',
            'payment.refund',
            'dispute.refund',
            'job.refund',
            'admin.create',
            'admin.update',
            'admin.status',
            'rider.create',
            'google-maps.browser-key',
            'google-maps.routes-key',
            'paystack.keys',
        ].includes(action)) {
            if (! await requestTotpVerification(`admin-action:${action}`)) return;
        }
        const response = await requestJson(path, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(values),
        });
        if (action === 'rider.create') {
            Object.keys(riderFormData).forEach(key => { riderFormData[key] = ''; });
            navigate('riders');
            successMessage.value = 'Rider account created. They must verify their email before signing in; approve and mark them available before assigning jobs.';
            return;
        }
        modal.value = null;
        detail.value = null;
        await loadSection();
        if (isKycReplacementRequest) {
            successMessage.value = 'The customer has been asked to resubmit their identity document.';
        } else if (isRiderPasswordReset) {
            successMessage.value = response.message;
        }
    } catch (error) {
        errorMessage.value = error.message || 'The action could not be completed.';
    }
}

async function saveServiceAreas(areas) {
    serviceAreasSaving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        await requestJson('/admin/api/actions/service-areas.update', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ areas }),
        });
        successMessage.value = 'Service areas saved.';
        await loadSection();
    } catch (error) {
        errorMessage.value = error.message || 'Could not save service areas.';
    } finally {
        serviceAreasSaving.value = false;
    }
}

async function saveIntegrationCredentials(provider, credentials) {
    const actions = {
        'google-maps-browser': 'google-maps.browser-key',
        'google-routes': 'google-maps.routes-key',
        'google-signin': 'google-signin.client-ids',
        paystack: 'paystack.keys',
        'brevo-email': 'brevo.email',
    };
    const action = actions[provider];
    if (!action) {
        errorMessage.value = 'This provider does not support credential updates here.';
        return;
    }

    integrationCredentialsSaving[provider] = true;
    errorMessage.value = '';
    successMessage.value = '';

    try {
        if (! await requestTotpVerification(`admin-action:${action}`)) return;
        await requestJson(`/admin/api/actions/${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(credentials),
        });
        integrationCredentialsSavedAt[provider] = (integrationCredentialsSavedAt[provider] || 0) + 1;
        const refreshed = await loadSection();
        if (refreshed) {
            successMessage.value = provider === 'paystack'
                ? 'Paystack keys saved securely.'
                : provider === 'google-signin'
                    ? 'Google Sign-In client IDs saved securely.'
                    : provider === 'brevo-email'
                        ? 'Brevo email settings saved securely.'
                    : 'API key saved securely.';
        }
    } catch (error) {
        errorMessage.value = error.message || 'Could not save these integration credentials.';
    } finally {
        integrationCredentialsSaving[provider] = false;
    }
}

async function testIntegration(provider) {
    integrationTesting[provider] = true;
    delete integrationResults[provider];

    try {
        if (provider === 'google-maps-browser') {
            const config = await requestJson('/api/v1/maps-config');
            integrationResults[provider] = await testGoogleMapsBrowserKey(config.api_key);
        } else {
            integrationResults[provider] = await requestJson(`/admin/api/integrations/${encodeURIComponent(provider)}/test`, {
                method: 'POST',
            });
        }
    } catch (error) {
        integrationResults[provider] = {
            success: false,
            message: error.message || 'The connection test could not be completed.',
            tested_at: new Date().toISOString(),
        };
    } finally {
        integrationTesting[provider] = false;
    }
}

function base64UrlToBytes(value) {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    const decoded = atob(base64 + '='.repeat((4 - base64.length % 4) % 4));
    return Uint8Array.from(decoded, character => character.charCodeAt(0));
}

function bytesToBase64Url(value) {
    const bytes = new Uint8Array(value);
    let binary = '';
    bytes.forEach(byte => { binary += String.fromCharCode(byte); });
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
}

function prepareCredentialOptions(options, isRegistration = false) {
    const publicKey = { ...options, challenge: base64UrlToBytes(options.challenge) };
    if (publicKey.authenticatorSelection) {
        publicKey.authenticatorSelection = Object.fromEntries(
            Object.entries(publicKey.authenticatorSelection)
                .filter(([, value]) => value !== null && value !== undefined),
        );
    }
    if (isRegistration) {
        publicKey.user = { ...options.user, id: base64UrlToBytes(options.user.id) };
        publicKey.excludeCredentials = (options.excludeCredentials || []).map(item => ({ ...item, id: base64UrlToBytes(item.id) }));
    } else {
        publicKey.allowCredentials = (options.allowCredentials || []).map(item => ({ ...item, id: base64UrlToBytes(item.id) }));
    }
    return publicKey;
}

function serializeCredential(credential) {
    const response = {
        clientDataJSON: bytesToBase64Url(credential.response.clientDataJSON),
    };
    if (credential.response.attestationObject) {
        response.attestationObject = bytesToBase64Url(credential.response.attestationObject);
        response.transports = credential.response.getTransports?.() || [];
    } else {
        response.authenticatorData = bytesToBase64Url(credential.response.authenticatorData);
        response.signature = bytesToBase64Url(credential.response.signature);
        response.userHandle = credential.response.userHandle ? bytesToBase64Url(credential.response.userHandle) : null;
    }
    return {
        id: credential.id,
        rawId: bytesToBase64Url(credential.rawId),
        type: credential.type,
        response,
    };
}

async function registerAdminPasskey() {
    if (!window.PublicKeyCredential || !navigator.credentials) {
        errorMessage.value = 'This browser does not support platform passkeys.';
        return;
    }
    passkeyLoading.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    try {
        const result = await requestJson('/admin/api/admin-security/passkey/options', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ password: passkeyPassword.value }),
        });
        const credential = await navigator.credentials.create({ publicKey: prepareCredentialOptions(result.options, true) });
        if (!credential) throw new Error('Passkey registration was cancelled.');
        await requestJson('/admin/api/admin-security/passkey', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ credential: serializeCredential(credential) }),
        });
        passkeyPassword.value = '';
        showPasskeyPassword.value = false;
        successMessage.value = 'Passkey registered for this administrator account.';
        await loadSection();
    } catch (error) {
        errorMessage.value = error.message || 'Could not register this passkey.';
    } finally {
        passkeyLoading.value = false;
    }
}

async function startTotpSetup() {
    totpLoading.value = true;
    errorMessage.value = '';
    clearTotpFieldErrors();
    try {
        const resetting = totpResetMode.value;
        if (resetting) {
            if (!totpResetConfirmed.value || !totpResetConfirmedAgain.value) {
                totpFieldErrors.resetConfirmation = 'Confirm both reset acknowledgements.';
                return;
            }
            if (!/^\d{6}$/.test(totpResetCode.value)) {
                totpFieldErrors.resetCode = 'Enter the current 6-digit Google Authenticator code.';
                return;
            }
        }
        const result = await requestJson('/admin/api/admin-security/totp/setup', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                password: totpPassword.value,
                reset: resetting,
                ...(resetting ? {
                    code: totpResetCode.value,
                    reset_confirmed: true,
                    reset_confirmed_again: true,
                } : {}),
            }),
        });
        totpQr.value = result.qr;
        totpSecret.value = result.secret;
        showTotpPassword.value = false;
    } catch (error) {
        showTotpRequestError(error, totpResetMode.value ? 'reset' : 'setup', 'Could not start Google Authenticator setup.');
    } finally {
        totpLoading.value = false;
    }
}

async function enableTotp() {
    totpLoading.value = true;
    errorMessage.value = '';
    clearTotpFieldErrors();
    try {
        await requestJson('/admin/api/admin-security/totp/enable', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ code: totpCode.value }),
        });
        totpEnabled.value = true;
        totpQr.value = '';
        totpSecret.value = '';
        totpCode.value = '';
        totpPassword.value = '';
        successMessage.value = 'Google Authenticator registered.';
    } catch (error) {
        showTotpRequestError(error, 'enrollment', 'Could not enable Google Authenticator.');
    } finally {
        totpLoading.value = false;
    }
}

async function reverifyTotp() {
    if (await requestTotpVerification('admin-security:reverify')) {
        successMessage.value = 'Google Authenticator reverified successfully.';
    }
}

async function deleteTotp() {
    errorMessage.value = '';
    clearTotpFieldErrors();
    if (!totpDeleteConfirmed.value) {
        totpFieldErrors.deleteConfirmation = 'Confirm that you want to delete Google Authenticator.';
        return;
    }
    if (!/^\d{6}$/.test(totpDeleteCode.value)) {
        totpFieldErrors.deleteCode = 'Enter the current 6-digit Google Authenticator code.';
        return;
    }

    totpLoading.value = true;
    try {
        await requestJson('/admin/api/admin-security/totp/delete', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                password: totpPassword.value,
                code: totpDeleteCode.value,
                confirmed: true,
            }),
        });
        totpEnabled.value = false;
        totpDeleteMode.value = false;
        totpDeleteCode.value = '';
        totpDeleteConfirmed.value = false;
        totpPassword.value = '';
        showTotpPassword.value = false;
        successMessage.value = 'Google Authenticator deleted. Set up a new authenticator when ready.';
    } catch (error) {
        showTotpRequestError(error, 'delete', 'Google Authenticator could not be deleted.');
    } finally {
        totpLoading.value = false;
    }
}

function clearTotpFieldErrors() {
    Object.keys(totpFieldErrors).forEach(key => { totpFieldErrors[key] = ''; });
}

function showTotpRequestError(error, context, fallback) {
    const codeField = {
        reset: 'resetCode',
        enrollment: 'setupCode',
        delete: 'deleteCode',
    }[context];
    const validationFields = {
        password: 'password',
        code: codeField,
        reset_confirmed: 'resetConfirmation',
        reset_confirmed_again: 'resetConfirmation',
        confirmed: 'deleteConfirmation',
    };
    const validationErrors = error.validationErrors || {};
    const validationKeys = Object.keys(validationErrors);
    let mappedCount = 0;

    validationKeys.forEach(key => {
        const field = validationFields[key];
        if (!field) return;
        const messages = Array.isArray(validationErrors[key]) ? validationErrors[key] : [validationErrors[key]];
        totpFieldErrors[field] = [...new Set([totpFieldErrors[field], ...messages].filter(Boolean))].join(' ');
        mappedCount += 1;
    });

    if (validationKeys.length && mappedCount === validationKeys.length) return;

    const message = error.message || fallback;
    if (/password/i.test(message)) {
        totpFieldErrors.password = message;
        return;
    }
    if (codeField && /(?:6-digit|authenticator code|verification code)/i.test(message)) {
        totpFieldErrors[codeField] = message;
        return;
    }
    if (context === 'reset' && /confirmation|acknowledg/i.test(message)) {
        totpFieldErrors.resetConfirmation = message;
        return;
    }
    if (context === 'delete' && /confirm/i.test(message)) {
        totpFieldErrors.deleteConfirmation = message;
        return;
    }
    errorMessage.value = message;
}

function requestTotpVerification(purpose) {
    const descriptions = {
        'admin-security:reverify': 'Confirm that your Google Authenticator is working.',
        'app-content:publish': 'Verify before publishing changes to the Pikit app.',
    };
    const description = purpose.startsWith('kyc:')
        ? 'Verify to open this customer identity record.'
        : purpose.startsWith('refund-details:')
            ? 'Verify to view the customer’s refund bank details.'
            : purpose.startsWith('admin-action:')
                ? `Verify to continue with ${purpose.slice('admin-action:'.length).replaceAll('.', ' ')}.`
                : descriptions[purpose] || 'Enter your current Google Authenticator code to continue.';

    return new Promise(resolve => {
        resolveTotpVerification = resolve;
        totpVerification.value = {
            purpose,
            description,
            digits: Array(6).fill(''),
            error: '',
            loading: false,
            status: 'idle',
        };
        nextTick(() => totpInputRefs[0]?.focus());
    });
}

function closeTotpVerification(verified = false) {
    if (!totpVerification.value) return;
    if (totpVerification.value.loading && !verified) return;
    const resolve = resolveTotpVerification;
    resolveTotpVerification = null;
    totpVerification.value = null;
    totpInputRefs.length = 0;
    resolve?.(verified);
}

function setTotpInputRef(element, index) {
    totpInputRefs[index] = element;
}

function focusTotpInput(index) {
    const input = totpInputRefs[index];
    input?.focus();
    input?.select();
}

function handleTotpDigitInput(index, event) {
    const prompt = totpVerification.value;
    if (!prompt || prompt.loading) return;

    const entered = event.target.value.replace(/\D/g, '').slice(0, 6);
    event.target.value = '';
    prompt.error = '';
    prompt.status = 'idle';

    if (!entered) {
        prompt.digits[index] = '';
        return;
    }

    const startIndex = entered.length === 6 ? 0 : index;
    for (let offset = 0; offset < entered.length && startIndex + offset < 6; offset++) {
        prompt.digits[startIndex + offset] = entered[offset];
    }

    const nextEmptyIndex = prompt.digits.findIndex(digit => !digit);
    if (nextEmptyIndex === -1) {
        void submitTotpVerification();
        return;
    }

    focusTotpInput(Math.min(startIndex + entered.length, 5));
}

function handleTotpDigitKeydown(index, event) {
    const prompt = totpVerification.value;
    if (!prompt || prompt.loading) return;

    if (event.key === 'ArrowLeft' && index > 0) {
        event.preventDefault();
        focusTotpInput(index - 1);
    } else if (event.key === 'ArrowRight' && index < 5) {
        event.preventDefault();
        focusTotpInput(index + 1);
    } else if (event.key === 'Backspace') {
        event.preventDefault();
        if (prompt.digits[index]) {
            prompt.digits[index] = '';
            prompt.error = '';
            prompt.status = 'idle';
        } else if (index > 0) {
            prompt.digits[index - 1] = '';
            focusTotpInput(index - 1);
            prompt.error = '';
            prompt.status = 'idle';
        }
    }
}

async function submitTotpVerification() {
    const prompt = totpVerification.value;
    if (!prompt || prompt.loading) return;
    const code = prompt.digits.join('');
    if (!/^\d{6}$/.test(code)) {
        focusTotpInput(prompt.digits.findIndex(digit => !digit));
        return;
    }

    prompt.loading = true;
    prompt.status = 'verifying';
    prompt.error = '';
    try {
        await requestJson('/admin/api/admin-security/totp/verify', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ purpose: prompt.purpose, code }),
        });
        prompt.status = 'verified';
        await new Promise(resolve => window.setTimeout(resolve, 300));
        closeTotpVerification(true);
    } catch (error) {
        prompt.error = error.message || 'The code could not be verified. Try the latest code in your authenticator app.';
        prompt.digits = Array(6).fill('');
        prompt.status = 'invalid';
        prompt.loading = false;
        await nextTick();
        focusTotpInput(0);
    }
}

function withCredentialTimeout(operation, timeoutMs) {
    let timeoutId;
    const timeout = new Promise((_, reject) => {
        timeoutId = window.setTimeout(
            () => reject(new Error('The passkey prompt timed out. Try again or use a supported browser.')),
            timeoutMs,
        );
    });

    return Promise.race([operation, timeout]).finally(() => window.clearTimeout(timeoutId));
}

async function detectKycDocumentMimeType(blob) {
    const signature = new Uint8Array(await blob.slice(0, 8).arrayBuffer());
    if (signature[0] === 0xff && signature[1] === 0xd8 && signature[2] === 0xff) return 'image/jpeg';
    if (
        signature[0] === 0x89
        && signature[1] === 0x50
        && signature[2] === 0x4e
        && signature[3] === 0x47
        && signature[4] === 0x0d
        && signature[5] === 0x0a
        && signature[6] === 0x1a
        && signature[7] === 0x0a
    ) return 'image/png';
    if (String.fromCharCode(...signature.slice(0, 5)) === '%PDF-') return 'application/pdf';

    return blob.type;
}

async function openKycReview(row) {
    kycReview.value = null;
    kycReviewLoading.value = true;
    errorMessage.value = '';
    try {
        if (! await requestTotpVerification(`kyc:${row.id}`)) return;
        const response = await requestJson(`/admin/api/kyc/${row.id}`);
        const documentResponse = await fetch(`/admin/api/kyc/${row.id}/document`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/octet-stream', 'X-CSRF-TOKEN': csrfToken },
        });
        if (!documentResponse.ok) {
            const payload = await documentResponse.json().catch(() => ({}));
            throw new Error(payload.message || `Could not load identity document (${documentResponse.status}).`);
        }
        if (kycDocumentUrl.value) URL.revokeObjectURL(kycDocumentUrl.value);
        const documentBlob = await documentResponse.blob();
        kycDocumentMimeType.value = await detectKycDocumentMimeType(documentBlob);
        kycDocumentUrl.value = URL.createObjectURL(documentBlob);
        kycReviewReason.value = '';
        kycReview.value = response.submission;
    } catch (error) {
        errorMessage.value = error.message || 'Could not open this identity submission.';
    } finally {
        kycReviewLoading.value = false;
    }
}

async function updateKycSecurityCheck(checkKey, result) {
    if (!kycReview.value || kycReviewCheckSaving.value) return;
    kycReviewCheckSaving.value = true;
    errorMessage.value = '';
    try {
        const response = await requestJson(`/admin/api/kyc/${kycReview.value.id}/security-checks`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ check_key: checkKey, result }),
        });
        kycReview.value.security_checks = response.security_checks;
        kycReview.value.security_check_progress = response.progress;
        successMessage.value = 'Security check recorded.';
    } catch (error) {
        errorMessage.value = error.message || 'Could not record this security check.';
    } finally {
        kycReviewCheckSaving.value = false;
    }
}

async function holdKycReview() {
    if (!kycReview.value || kycReviewHoldSaving.value) return;
    kycReviewHoldSaving.value = true;
    errorMessage.value = '';
    try {
        const response = await requestJson(`/admin/api/kyc/${kycReview.value.id}/hold`, {
            method: 'POST',
        });
        kycReview.value.security_check_progress = response.progress;
        successMessage.value = response.message;
    } catch (error) {
        errorMessage.value = error.message || 'Could not place this identity review on hold.';
    } finally {
        kycReviewHoldSaving.value = false;
    }
}

async function submitKycReview(decision) {
    if (!kycReview.value || !kycChecksRecorded.value || !kycReviewReason.value.trim()) return;
    if (decision === 'approved' && !kycAllChecksPassed.value) return;
    kycReviewSubmitting.value = true;
    errorMessage.value = '';
    try {
        await requestJson(`/admin/api/kyc/${kycReview.value.id}/review`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ decision, reason: kycReviewReason.value.trim() }),
        });
        closeKycReview();
        await loadSection();
        successMessage.value = `Identity submission ${decision}.`;
    } catch (error) {
        errorMessage.value = error.message || 'Could not save this identity review.';
    } finally {
        kycReviewSubmitting.value = false;
    }
}

function closeKycReview() {
    kycReview.value = null;
    if (kycDocumentUrl.value) URL.revokeObjectURL(kycDocumentUrl.value);
    kycDocumentUrl.value = '';
    kycDocumentMimeType.value = '';
}

async function openSensitiveRefundDetails(row) {
    errorMessage.value = '';
    try {
        if (! await requestTotpVerification(`refund-details:${row.details_request_id}`)) return;
        const response = await requestJson(`/admin/api/refund-details/${row.details_request_id}`);
        sensitiveRefund.value = response.request;
    } catch (error) {
        errorMessage.value = error.message || 'Could not access refund bank details.';
    }
}

function closeSensitiveRefund() {
    sensitiveRefund.value = null;
}

async function submitModal() {
    if (!modal.value) return;
    errorMessage.value = '';
    const action = modal.value.action;
    let recordId = modal.value.row?.id || null;
    if (action === 'payment.refund') recordId = modal.value.row?.id;
    if (action === 'dispute.resolve' || action === 'dispute.refund') recordId = modal.value.row?.id;
    const values = { ...modalData };
    if (values.fee_naira !== undefined) {
        const feeKobo = nairaToKobo(values.fee_naira);
        if (feeKobo === null) {
            errorMessage.value = 'Enter a valid Naira amount with no more than two kobo digits.';
            return;
        }
        values.fee_kobo = feeKobo;
        delete values.fee_naira;
    }
    if (action === 'pricing.setting.update' && modal.value.row?.key.endsWith('_kobo')) {
        const valueKobo = nairaToKobo(values.value_naira);
        if (valueKobo === null) {
            errorMessage.value = 'Enter a valid Naira amount with no more than two kobo digits.';
            return;
        }
        values.value = valueKobo;
        delete values.value_naira;
    }
    if (values.amount_kobo === '' || values.amount_kobo === undefined) delete values.amount_kobo;
    for (const field of actionFields.value) {
        if (field.type === 'checkbox' && values[field.key] === undefined) values[field.key] = false;
    }
    await runAction(action, recordId, values);
}

async function openJobDetail(id) {
    detail.value = null;
    detailLoading.value = true;
    try {
        detail.value = await requestJson(`/admin/api/jobs/${id}`);
    } catch (error) {
        errorMessage.value = error.message || 'Could not load job details.';
    } finally {
        detailLoading.value = false;
    }
}

async function openCustomerAudit(id) {
    customerDetail.value = null;
    customerDetailLoading.value = true;
    try {
        customerDetail.value = await requestJson(`/admin/api/customers/${id}`);
    } catch (error) {
        errorMessage.value = error.message || 'Could not load the customer audit.';
    } finally {
        customerDetailLoading.value = false;
    }
}

async function openRiderActivity(id) {
    riderActivity.value = null;
    riderActivityLoading.value = true;
    try {
        riderActivity.value = await requestJson(`/admin/api/riders/${id}/activity`);
    } catch (error) {
        errorMessage.value = error.message || 'Could not load the rider activity report.';
    } finally {
        riderActivityLoading.value = false;
    }
}

async function loadMoreRiderActivity() {
    if (!riderActivity.value || riderActivityLoading.value) return;
    if (riderActivity.value.current_page >= riderActivity.value.last_page) return;

    riderActivityLoading.value = true;
    errorMessage.value = '';
    try {
        const nextPage = riderActivity.value.current_page + 1;
        const response = await requestJson(`/admin/api/riders/${riderActivity.value.rider.id}/activity?page=${nextPage}`);
        riderActivity.value = {
            ...riderActivity.value,
            data: [...riderActivity.value.data, ...response.data],
            current_page: response.current_page,
            last_page: response.last_page,
            total: response.total,
        };
    } catch (error) {
        errorMessage.value = error.message || 'Could not load more rider activity.';
    } finally {
        riderActivityLoading.value = false;
    }
}

async function loadMoreCustomerAudit(collection) {
    if (!customerDetail.value || customerAuditLoading.value) return;
    const paginationKey = `${collection}_pagination`;
    const pagination = customerDetail.value[paginationKey];
    if (!pagination || pagination.current_page >= pagination.last_page) return;

    customerAuditLoading.value = collection;
    errorMessage.value = '';
    try {
        const pageKey = collection === 'audit_logs'
            ? 'audit_page'
            : (collection === 'notifications' ? 'notifications_page' : 'jobs_page');
        const nextPage = pagination.current_page + 1;
        const response = await requestJson(`/admin/api/customers/${customerDetail.value.customer.id}?${pageKey}=${nextPage}`);
        customerDetail.value = {
            ...customerDetail.value,
            [collection]: [...customerDetail.value[collection], ...response[collection]],
            [paginationKey]: response[paginationKey],
        };
    } catch (error) {
        errorMessage.value = error.message || 'Could not load more customer audit records.';
    } finally {
        customerAuditLoading.value = '';
    }
}

function reviewCustomerIdentity(submission) {
    customerDetail.value = null;
    openKycReview({ id: submission.id });
}

function openCustomerRefundDetails(request) {
    customerDetail.value = null;
    openSensitiveRefundDetails({ details_request_id: request.id });
}

function openCustomerJob(id) {
    customerDetail.value = null;
    openJobDetail(id);
}

function openCustomerAttention(item) {
    if (item.type === 'identity') {
        openKycReview({ id: item.id });
    } else if (item.type === 'dispute' && item.job_id) {
        openJobDetail(item.job_id);
    } else {
        openCustomerAudit(item.customer_id);
    }
}

async function exportPayouts() {
    try {
        const response = await requestJson('/admin/api/sections/payouts');
        const rows = response.rows || [];
        const headings = ['Job reference', 'Rider', 'Amount kobo', 'Status', 'Reference', 'Completed'];
        const escape = value => {
            let text = String(value ?? '');
            if (/^[=+\-@]/.test(text)) text = `'${text}`;
            return `"${text.replaceAll('"', '""')}"`;
        };
        const csv = [headings, ...rows.map(row => [row.reference, row.rider, row.rider_earning_kobo, row.payout_status, row.payout_reference, row.completed_at])]
            .map(line => line.map(escape).join(',')).join('\r\n');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        link.download = 'rider-payouts.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    } catch (error) {
        errorMessage.value = error.message || 'Could not export payouts.';
    }
}

function showMessage(message) {
    errorMessage.value = message;
}

function formatValue(value, column) {
    if (value === null || value === undefined || value === '') return '—';
    if (column.format === 'money') return formatMoney(value);
    if (column.format === 'date' || column.key.endsWith('_at')) return new Date(value).toLocaleString();
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (column.key === 'status' || column.key === 'payout_status') return String(value).replaceAll('_', ' ');
    return value;
}

function formatMoney(kobo) {
    const amount = Number(kobo || 0) / 100;
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(amount);
}

function koboToNairaInput(kobo) {
    const amount = BigInt(String(kobo ?? 0));
    return `${amount / 100n}.${String(amount % 100n).padStart(2, '0')}`;
}

function nairaToKobo(naira) {
    const amount = String(naira ?? '').trim();
    if (!/^(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,2})?$/.test(amount)) return null;

    const [nairaWhole, koboPart = ''] = amount.replaceAll(',', '').split('.');
    return (BigInt(nairaWhole) * 100n + BigInt(koboPart.padEnd(2, '0'))).toString();
}

function formatPricingValue(row, key) {
    const value = row[key];
    if (value === null || value === undefined || value === '') return '—';
    if (key === 'fee_kobo' || (key === 'value' && String(row.key).endsWith('_kobo'))) {
        return formatMoney(value);
    }
    if (key === 'min_km' || key === 'max_km') return `${formatDistance(value)} km`;
    if (key === 'max_weight_kg') return `${formatDistance(value)} kg`;
    if (key === 'sla_minutes') return `${value} min`;
    if (key === 'value' && row.key === 'commission_percent') return `${value}%`;
    if (key === 'value' && ['free_waiting_minutes', 'unpaid_job_expiry_minutes'].includes(row.key)) return `${value} min`;
    return value;
}

function formatDistance(distance) {
    return new Intl.NumberFormat('en-NG', { maximumFractionDigits: 2 }).format(Number(distance));
}

function formatPricingName(name) {
    return String(name || '').replaceAll('_', ' ').replace(/\b\w/g, character => character.toUpperCase());
}

function formatPricingSetting(key) {
    const labels = {
        base_fee_kobo: 'Base delivery fee',
        commission_percent: 'Rider commission',
        free_waiting_minutes: 'Free waiting time',
        waiting_fee_per_10min_kobo: 'Waiting fee per 10 minutes',
        unpaid_job_expiry_minutes: 'Unpaid request expiry',
    };
    return labels[key] || String(key).replaceAll('_', ' ');
}

function formatAuditValues(values) {
    return JSON.stringify(values || {}, null, 2);
}

function statusClass(value) {
    const status = String(value || '').toLowerCase();
    if (['completed', 'delivered', 'approved', 'paid', 'processed', 'active', 'available'].includes(status)) return 'admin-badge-success';
    if (['pending', 'paid', 'arrived', 'at_depot', 'in_transit', 'rider_assigned', 'unprocessed', 'open'].includes(status)) return 'admin-badge-warning';
    if (['failed_pickup', 'failed_delivery', 'suspended', 'cancelled', 'refunded', 'disputed', 'failed', 'rejected'].includes(status)) return 'admin-badge-danger';
    return '';
}

function fillDemo() {
    const email = document.getElementById('login-email');
    const password = document.getElementById('login-password');
    if (email && password) {
        email.value = demoEmail;
        password.value = demoPassword;
        showLoginPassword.value = false;
        email.dispatchEvent(new Event('input', { bubbles: true }));
        password.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

function loginTheme() {
    return `admin-login ${theme.value === 'light' ? 'theme-light' : 'theme-dark'}`;
}

watch(theme, value => setTheme(value));
watch(modal, value => {
    if (!value) showModalPassword.value = false;
});
watch(() => currentSection.value, (section, previousSection) => {
    if (previousSection === 'depots' && section !== 'depots') cancelDepotMapEditing();
    if (section !== 'depots') depotEditor.value = null;
    showPasskeyPassword.value = false;
    showTotpPassword.value = false;
    if (!isLogin.value) loadSection();
});

onMounted(() => {
    setTheme(theme.value);
    window.addEventListener('popstate', readPageFromLocation);
    document.addEventListener('visibilitychange', refreshLiveDataWhenVisible);
    document.addEventListener('pointerdown', closeKycStatusDropdownOnOutsidePointer);
    requestAnimationFrame(revealActiveSidebarLink);
    if (!isLogin.value) {
        refreshLiveDataWhenVisible();
        liveRefreshInterval = window.setInterval(refreshLiveDataWhenVisible, 30000);
    }
    if (!isLogin.value) loadSection();
});

onUnmounted(() => {
    window.removeEventListener('popstate', readPageFromLocation);
    document.removeEventListener('visibilitychange', refreshLiveDataWhenVisible);
    document.removeEventListener('pointerdown', closeKycStatusDropdownOnOutsidePointer);
    if (liveRefreshInterval) window.clearInterval(liveRefreshInterval);
    if (kycDocumentUrl.value) URL.revokeObjectURL(kycDocumentUrl.value);
});
</script>

<template>
    <div v-if="isLogin" class="admin-login-page">
        <div class="login-glow login-glow-one"></div>
        <div class="login-glow login-glow-two"></div>
        <header class="login-header">
            <a href="/admin/login" class="brand-lockup">
                <img :src="projectIconUrl" class="brand-mark brand-icon-image" alt="">
                <span><strong>Pikit</strong><small>OPERATIONS</small></span>
            </a>
            <button type="button" class="admin-button theme-toggle" @click="setTheme()">
                <span aria-hidden="true">{{ theme === 'dark' ? '☼' : '◐' }}</span>
                {{ theme === 'dark' ? 'Light mode' : 'Dark mode' }}
            </button>
        </header>
        <main class="login-content">
            <div class="login-copy">
                <p class="admin-kicker">Operations console</p>
                <h1>Move every delivery<br><span>forward.</span></h1>
                <p class="login-description">A clear view of jobs, riders, payments, and the work that needs your attention today.</p>
                <div class="login-proof">
                    <span class="proof-dot"></span>
                    <span>Secure administrator access</span>
                </div>
            </div>
            <form method="post" action="/admin/login" class="login-form admin-panel">
                <input type="hidden" name="_token" :value="csrfToken">
                <div>
                    <p class="admin-kicker">Welcome back</p>
                    <h2>Sign in to Pikit</h2>
                    <p class="admin-muted">Use your administrator account to continue.</p>
                </div>
                <div v-if="errorsFromServer.length" class="login-error" role="alert">
                    <span aria-hidden="true">!</span>
                    <span>{{ errorsFromServer.join(' ') }}</span>
                </div>
                <label class="field-label" for="login-email">Email address</label>
                <input id="login-email" name="email" type="email" autocomplete="username" required autofocus class="admin-input" :value="initialEmail">
                <label class="field-label" for="login-password">Password</label>
                <div class="password-control">
                    <input id="login-password" name="password" :type="showLoginPassword ? 'text' : 'password'" autocomplete="current-password" required class="admin-input">
                    <button type="button" class="password-toggle" :aria-label="showLoginPassword ? 'Hide password' : 'Show password'" :aria-pressed="showLoginPassword" @click="showLoginPassword = !showLoginPassword">{{ showLoginPassword ? 'Hide' : 'Show' }}</button>
                </div>
                <label class="remember-row">
                    <input type="checkbox" name="remember" value="1">
                    <span>Keep me signed in</span>
                </label>
                <button class="admin-button admin-button-primary login-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
                <button v-if="isDemoAvailable" type="button" class="demo-button" @click="fillDemo">Fill demo credentials</button>
                <p class="login-footnote">Authorized team members only. All administrative changes are recorded.</p>
            </form>
        </main>
        <footer class="login-footer"><span>© {{ currentYear }} Pikit Operations</span><span>Built for the work in motion.</span></footer>
    </div>

    <div v-else class="admin-shell">
        <aside v-if="sidebarOpen" class="mobile-scrim" @click="sidebarOpen = false"></aside>
        <aside class="admin-sidebar" :class="{ 'sidebar-mobile-open': sidebarOpen }">
            <div class="sidebar-brand">
                <img :src="projectIconUrl" class="brand-mark brand-icon-image" alt="">
                <span><strong>Pikit</strong><small>ADMIN</small></span>
                <button type="button" class="mobile-close" @click="sidebarOpen = false">×</button>
            </div>
            <div class="workspace-chip"><span class="workspace-pulse"></span><span>Admin workspace</span></div>
            <nav ref="sidebarNav" class="sidebar-nav admin-scrollbar">
                <section v-for="group in navigation" :key="group.group" class="nav-group">
                    <p class="nav-group-label">{{ group.group }}</p>
                    <button
                        v-for="item in group.items"
                        :key="item.id"
                        type="button"
                        class="admin-nav-link"
                        :aria-current="currentSection === item.id || (currentSection === 'rider-create' && item.id === 'riders') ? 'page' : undefined"
                        :class="{ 'admin-nav-link-active': currentSection === item.id || (currentSection === 'rider-create' && item.id === 'riders') }"
                        @click="navigate(item.id)"
                    >
                        <span class="nav-icon">{{ item.icon }}</span>
                        <span>{{ item.label }}</span>
                        <span v-if="item.id === 'assign-queue' && pageData?.metrics?.[3]?.value" class="nav-count">{{ pageData.metrics[3].value }}</span>
                    </button>
                </section>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-account-row">
                    <div class="sidebar-user">
                        <span class="user-avatar">{{ (user?.name || 'A').slice(0, 1).toUpperCase() }}</span>
                        <span class="user-label"><strong>{{ user?.name || 'Administrator' }}</strong><small>{{ user?.email }}</small></span>
                    </div>
                    <form method="post" action="/admin/logout" class="sidebar-logout-form">
                        <input type="hidden" name="_token" :value="csrfToken">
                        <button class="logout-button" type="submit">Sign out</button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="admin-main">
            <header class="topbar">
                <div class="topbar-start">
                    <button type="button" class="mobile-menu admin-button" aria-label="Open navigation" @click="sidebarOpen = true">☰</button>
                    <div class="breadcrumbs"><span>Operations</span><span class="crumb-divider">/</span><strong>{{ pageTitle }}</strong></div>
                </div>
                <div class="topbar-actions">
                    <div class="live-status"><span class="online-dot"></span><span>System operational</span></div>
                    <button
                        type="button"
                        class="icon-button notification-bell-button"
                        :aria-label="notificationBellLabel"
                        :title="notificationBellLabel"
                        @click="navigate('notifications')"
                    >
                        <svg class="notification-bell-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                            <path d="M10 21h4" />
                        </svg>
                        <span
                            v-if="adminNotificationUnreadCount > 0"
                            class="notification-count-badge"
                            aria-hidden="true"
                        >{{ adminNotificationUnreadCount > 99 ? '99+' : adminNotificationUnreadCount }}</span>
                        <span
                            v-else-if="adminNotificationError"
                            class="notification-count-badge notification-count-badge-error"
                            aria-hidden="true"
                        >!</span>
                    </button>
                    <button type="button" class="icon-button" :title="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'" @click="setTheme()">{{ theme === 'dark' ? '☼' : '◐' }}</button>
                    <div class="topbar-avatar">{{ (user?.name || 'A').slice(0, 1).toUpperCase() }}</div>
                </div>
            </header>

            <main class="page-content">
                <div v-if="successMessage" class="success-banner" role="status">
                    <span>{{ successMessage }}</span>
                    <button type="button" @click="successMessage = ''">Dismiss</button>
                </div>
                <div v-if="errorMessage" class="error-banner" role="alert">
                    <span>{{ errorMessage }}</span>
                    <button type="button" @click="errorMessage = ''">Dismiss</button>
                </div>
                <section v-if="depotEditor" class="page-stack depot-editor-page">
                    <form class="depot-editor-form" @submit.prevent="saveDepotEditor">
                        <div class="page-heading-row">
                            <div>
                                <p class="admin-kicker">Depot configuration</p>
                                <h1>{{ depotEditorIsNew ? 'Add depot' : `Edit ${depotEditorData.name || 'depot'}` }}</h1>
                                <p class="admin-muted">{{ depotEditorIsNew ? 'Add a pickup location and place its pin on the map.' : 'Update depot details and place its pickup pin on the map.' }}</p>
                            </div>
                            <div class="heading-buttons">
                                <button type="button" class="admin-button" :disabled="depotEditorSaving" @click="closeDepotEditor">← Back to depots</button>
                                <button type="submit" class="admin-button admin-button-primary" :disabled="depotEditorSaving">
                                    {{ depotEditorSaving ? (depotEditorIsNew ? 'Creating…' : 'Saving…') : (depotEditorIsNew ? 'Create depot' : 'Save depot') }}
                                </button>
                            </div>
                        </div>

                        <div class="depot-editor-layout">
                            <section class="admin-card depot-editor-details" aria-labelledby="depot-details-heading">
                                <div class="section-heading">
                                    <div>
                                        <h2 id="depot-details-heading">Depot details</h2>
                                        <p class="admin-muted">These details and the map pin are saved together.</p>
                                    </div>
                                </div>
                                <div class="depot-editor-field-grid">
                                    <label class="depot-editor-field">
                                        <span class="field-label">Depot name <i>*</i></span>
                                        <input v-model="depotEditorData.name" class="admin-input" type="text" maxlength="255" required>
                                    </label>
                                    <label v-if="depotEditorIsNew" class="depot-editor-field">
                                        <span class="field-label">State <i>*</i></span>
                                        <select v-model="depotEditorData.state" class="admin-input" required @change="depotEditorData.city = ''">
                                            <option value="" disabled>Select state</option>
                                            <option v-for="state in NIGERIAN_STATES" :key="state" :value="state">{{ state }}</option>
                                        </select>
                                    </label>
                                    <label v-else class="depot-editor-field">
                                        <span class="field-label">State <i>*</i></span>
                                        <input v-model="depotEditorData.state" class="admin-input" type="text" maxlength="255" required>
                                    </label>
                                    <label v-if="depotEditorIsNew" class="depot-editor-field">
                                        <span class="field-label">City <i>*</i></span>
                                        <select v-model="depotEditorData.city" class="admin-input" :disabled="!depotEditorData.state" required>
                                            <option value="" disabled>Select city</option>
                                            <option v-for="city in NIGERIAN_CITIES_BY_STATE[depotEditorData.state] || []" :key="city" :value="city">
                                                {{ city }}
                                            </option>
                                        </select>
                                    </label>
                                    <label v-else class="depot-editor-field">
                                        <span class="field-label">City <i>*</i></span>
                                        <input v-model="depotEditorData.city" class="admin-input" type="text" maxlength="255" required>
                                    </label>
                                    <label class="depot-editor-field depot-editor-field-full">
                                        <span class="field-label">Address <i>*</i></span>
                                        <textarea v-model="depotEditorData.address_text" class="admin-input textarea-input" maxlength="2000" rows="3" required></textarea>
                                    </label>
                                    <label class="depot-editor-field depot-editor-field-full">
                                        <span class="field-label">Landmark</span>
                                        <input v-model="depotEditorData.landmark" class="admin-input" type="text" maxlength="255">
                                    </label>
                                    <label class="depot-editor-field">
                                        <span class="field-label">Latitude</span>
                                        <input v-model="depotEditorData.lat" class="admin-input" type="number" step="0.0000001" min="-90" max="90">
                                    </label>
                                    <label class="depot-editor-field">
                                        <span class="field-label">Longitude</span>
                                        <input v-model="depotEditorData.lng" class="admin-input" type="number" step="0.0000001" min="-180" max="180">
                                    </label>
                                </div>
                                <label class="depot-editor-active">
                                    <input v-model="depotEditorData.is_active" class="admin-checkbox" type="checkbox">
                                    <span>Available to customers</span>
                                </label>
                                <p class="depot-editor-save-note">{{ depotEditorIsNew ? 'Creating saves the depot for customer pickup and the depot overview map.' : 'Saving updates the database, customer pickup location, and depot overview map.' }}</p>
                            </section>

                            <DeliveryPointsMap
                                class="depot-editor-map"
                                title="Pickup location pin"
                                description="Nearby depot pins are shown as location guides."
                                :editable="true"
                                :editable-point="depotEditorPoint"
                                :reference-points="depotEditorReferencePoints"
                                :map-center="depotEditorMapCenter"
                                :prefer-map-center="depotEditorPinNeedsRelocation"
                                @point-change="updateDepotEditorMapCoordinates"
                            >
                                <template #notice>
                                    <p v-if="depotEditorPinNeedsRelocation" class="depot-editor-map-warning" role="status">
                                        The saved pin is far from the other depots in this city. The map is centered near those depots; click the correct location to move this pin.
                                    </p>
                                </template>
                            </DeliveryPointsMap>
                        </div>
                    </form>
                </section>
                <section v-else-if="currentSection === 'rider-create'" class="page-stack rider-create-page">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Rider management</p>
                            <h1>Create rider account</h1>
                            <p class="admin-muted">Set up login details and rider profile information.</p>
                        </div>
                        <button type="button" class="admin-button" :disabled="riderFormSubmitting" @click="navigate('riders')">Back to riders</button>
                    </div>
                    <form class="admin-card rider-create-form" @submit.prevent="submitRiderPage">
                        <p class="rider-create-note">
                            We will email a verification link to the rider. The profile stays pending until approved; approve it and mark the rider available before assigning jobs.
                        </p>
                        <div class="rider-create-fields">
                            <label v-for="field in riderFormFields" :key="field.key" class="modal-field">
                                <span class="field-label">{{ field.label }}<i v-if="field.required"> *</i></span>
                                <select
                                    v-if="field.type === 'select'"
                                    v-model="riderFormData[field.key]"
                                    class="admin-input"
                                    :required="field.required"
                                    :disabled="riderFormSubmitting"
                                >
                                    <option value="" disabled>Select…</option>
                                    <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                                </select>
                                <div v-else-if="field.type === 'password'" class="password-control">
                                    <input
                                        v-model="riderFormData[field.key]"
                                        :type="showRiderPassword ? 'text' : 'password'"
                                        :required="field.required"
                                        class="admin-input"
                                        :disabled="riderFormSubmitting"
                                    >
                                    <button
                                        type="button"
                                        class="password-toggle"
                                        :aria-label="showRiderPassword ? 'Hide rider password' : 'Show rider password'"
                                        :aria-pressed="showRiderPassword"
                                        :disabled="riderFormSubmitting"
                                        @click="showRiderPassword = !showRiderPassword"
                                    >{{ showRiderPassword ? 'Hide' : 'Show' }}</button>
                                </div>
                                <input
                                    v-else
                                    v-model="riderFormData[field.key]"
                                    :type="field.type"
                                    :required="field.required"
                                    class="admin-input"
                                    :disabled="riderFormSubmitting"
                                >
                                <span v-if="field.hint" class="admin-muted modal-field-hint">{{ field.hint }}</span>
                            </label>
                        </div>
                        <div class="rider-create-actions">
                            <button type="button" class="admin-button" :disabled="riderFormSubmitting" @click="navigate('riders')">Cancel</button>
                            <button type="submit" class="admin-button admin-button-primary" :disabled="riderFormSubmitting">
                                {{ riderFormSubmitting ? 'Creating account…' : 'Create rider account' }}
                            </button>
                        </div>
                    </form>
                </section>
                <section v-else-if="kycReviewLoading || kycReview" class="page-stack kyc-review-page" aria-labelledby="kyc-review-title">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Google Authenticator-protected identity record</p>
                            <h1 id="kyc-review-title">{{ kycReview?.customer?.name || 'Loading identity review' }}</h1>
                            <p v-if="kycReview" class="admin-muted">{{ kycReview.customer.email }} · {{ kycReview.customer.phone || 'No phone' }}</p>
                        </div>
                        <button type="button" class="admin-button" @click="closeKycReview">← Back</button>
                    </div>
                    <div v-if="kycReviewLoading" class="admin-card kyc-review-loading" role="status" aria-label="Loading identity review" aria-busy="true">
                        <span class="admin-skeleton-bar skeleton-title"></span>
                        <span class="admin-skeleton-bar skeleton-description"></span>
                        <span class="admin-skeleton-bar" style="min-height: 24rem"></span>
                    </div>
                    <template v-else-if="kycReview">
                        <div class="admin-card kyc-review-summary">
                            <div class="kyc-review-summary-item">
                                <span>Review status</span>
                                <span class="admin-badge" :class="statusClass(kycReview.status)">{{ kycReview.status }}</span>
                            </div>
                            <div class="kyc-review-summary-item"><span>ID type</span><strong>{{ kycReview.id_type.toUpperCase() }}</strong></div>
                            <div class="kyc-review-summary-item"><span>Submitted ID</span><strong>{{ kycReview.id_number }}</strong></div>
                            <div class="kyc-review-summary-item"><span>Submitted</span><strong>{{ formatValue(kycReview.submitted_at, { key: 'submitted_at' }) }}</strong></div>
                        </div>
                        <div class="kyc-review-layout">
                            <section class="admin-card kyc-review-card kyc-review-document" aria-labelledby="kyc-document-heading">
                                <h2 id="kyc-document-heading">Submitted identity document</h2>
                                <div class="kyc-document-viewport">
                                    <img
                                        v-if="kycDocumentUrl && kycDocumentIsImage"
                                        :src="kycDocumentUrl"
                                        class="kyc-document-image"
                                        alt="Submitted identity document"
                                    >
                                    <iframe
                                        v-else-if="kycDocumentUrl"
                                        :src="kycDocumentPreviewUrl"
                                        class="kyc-document-preview"
                                        title="Customer identity document"
                                    ></iframe>
                                </div>
                                <p class="admin-muted">Document access is audited. Close the review when finished.</p>
                            </section>
                            <div class="kyc-review-side-column">
                                <section v-if="kycReview.status === 'pending'" class="admin-card kyc-review-card" aria-labelledby="kyc-checks-heading">
                                    <h2 id="kyc-checks-heading">Security checks</h2>
                                    <p class="admin-muted">Record each check independently. The customer sees only overall progress, not these check details.</p>
                                    <p v-if="kycReviewOnHold" class="admin-callout-warning" role="status">Review on hold. The customer has been notified; recording another check resumes the review.</p>
                                    <div class="kyc-security-checks">
                                        <article v-for="check in kycReviewChecks" :key="check.key" class="kyc-security-check">
                                            <div class="kyc-security-check-heading">
                                                <strong>{{ check.label }}</strong>
                                                <span class="admin-badge" :class="statusClass(check.result === 'passed' ? 'approved' : check.result === 'failed' ? 'failed' : 'pending')">
                                                    {{ check.result === 'passed' ? 'Passed' : check.result === 'failed' ? 'Issue found' : 'Not checked' }}
                                                </span>
                                            </div>
                                            <div class="kyc-security-check-actions">
                                                <button type="button" class="admin-button admin-button-primary" :disabled="kycReviewCheckSaving" @click="updateKycSecurityCheck(check.key, 'passed')">Mark passed</button>
                                                <button type="button" class="admin-button admin-button-danger" :disabled="kycReviewCheckSaving" @click="updateKycSecurityCheck(check.key, 'failed')">Flag issue</button>
                                            </div>
                                        </article>
                                    </div>
                                    <p v-if="!kycChecksRecorded" class="admin-muted">Record a result for every check before making a decision.</p>
                                    <label v-else class="modal-field">
                                        <span class="field-label">Review note (required)</span>
                                        <textarea v-model="kycReviewReason" class="admin-input textarea-input" rows="3" maxlength="1000" required></textarea>
                                    </label>
                                    <div class="modal-actions">
                                        <button v-if="kycHasFailedCheck && !kycReviewOnHold" class="admin-button admin-button-warning" :disabled="kycReviewHoldSaving || kycReviewCheckSaving" @click="holdKycReview">{{ kycReviewHoldSaving ? 'Placing on hold…' : 'Hold for follow-up' }}</button>
                                        <button v-if="kycChecksRecorded" class="admin-button admin-button-danger" :disabled="kycReviewSubmitting || !kycReviewReason.trim()" @click="submitKycReview('rejected')">Request changes</button>
                                        <button v-if="kycAllChecksPassed && !kycReviewOnHold" class="admin-button admin-button-primary" :disabled="kycReviewSubmitting || !kycReviewReason.trim()" @click="submitKycReview('approved')">{{ kycReviewSubmitting ? 'Saving…' : 'Approve identity' }}</button>
                                    </div>
                                </section>
                                <section v-else class="admin-card kyc-review-card">
                                    <h2>Review note</h2>
                                    <p class="admin-muted">{{ kycReview.review_note || 'No review note recorded.' }}</p>
                                </section>
                            </div>
                        </div>
                    </template>
                </section>
                <div v-else-if="loading" class="admin-skeleton-page" role="status" :aria-label="`Loading ${pageTitle}`">
                    <div class="admin-skeleton-heading">
                        <div class="admin-skeleton-heading-copy">
                            <span class="admin-skeleton-bar skeleton-kicker"></span>
                            <span class="admin-skeleton-bar skeleton-title"></span>
                            <span class="admin-skeleton-bar skeleton-description"></span>
                        </div>
                        <span class="admin-skeleton-bar skeleton-heading-action"></span>
                    </div>

                    <template v-if="currentSection === 'dashboard'">
                        <div class="admin-skeleton-metrics">
                            <article v-for="item in 8" :key="item" class="admin-card admin-skeleton-metric">
                                <span class="admin-skeleton-bar skeleton-metric-icon"></span>
                                <span class="admin-skeleton-bar skeleton-metric-value"></span>
                                <span class="admin-skeleton-bar skeleton-metric-label"></span>
                            </article>
                        </div>
                        <div class="admin-skeleton-dashboard">
                            <article v-for="panel in 2" :key="panel" class="admin-card admin-skeleton-panel">
                                <div class="admin-skeleton-panel-heading">
                                    <span class="admin-skeleton-bar skeleton-panel-title"></span>
                                    <span class="admin-skeleton-bar skeleton-panel-meta"></span>
                                </div>
                                <div v-if="panel === 1" class="admin-skeleton-status-grid">
                                    <div v-for="item in 12" :key="item" class="admin-skeleton-status-cell">
                                        <span class="admin-skeleton-bar skeleton-status-number"></span>
                                        <span class="admin-skeleton-bar skeleton-status-label"></span>
                                    </div>
                                </div>
                                <div v-else class="admin-skeleton-attention-list">
                                    <div v-for="item in 5" :key="item" class="admin-skeleton-attention-row">
                                        <span class="admin-skeleton-bar skeleton-attention-dot"></span>
                                        <span class="admin-skeleton-bar skeleton-attention-copy"></span>
                                        <span class="admin-skeleton-bar skeleton-attention-status"></span>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </template>

                    <template v-else-if="currentSection === 'branding'">
                        <div class="admin-branding-skeleton">
                            <article v-for="asset in 2" :key="asset" class="admin-card admin-branding-skeleton-card">
                                <span class="admin-skeleton-bar skeleton-branding-preview"></span>
                                <span class="admin-skeleton-bar skeleton-panel-title"></span>
                                <span class="admin-skeleton-bar skeleton-description"></span>
                                <span class="admin-skeleton-bar skeleton-heading-action"></span>
                            </article>
                        </div>
                    </template>

                    <template v-else-if="currentSection === 'pricing'">
                        <article v-for="group in 4" :key="group" class="admin-card admin-skeleton-pricing-card">
                            <div class="admin-skeleton-panel-heading">
                                <span class="admin-skeleton-bar skeleton-panel-title"></span>
                                <span class="admin-skeleton-bar skeleton-heading-action"></span>
                            </div>
                            <div v-for="row in 3" :key="row" class="admin-skeleton-table-row">
                                <span v-for="column in 4" :key="column" class="admin-skeleton-bar"></span>
                            </div>
                        </article>
                    </template>

                    <template v-else>
                        <div class="admin-skeleton-toolbar">
                            <span class="admin-skeleton-bar skeleton-search"></span>
                            <span v-for="filter in 3" :key="filter" class="admin-skeleton-bar skeleton-filter"></span>
                        </div>
                        <article class="admin-card admin-skeleton-table">
                            <div class="admin-skeleton-table-row skeleton-table-header">
                                <span v-for="column in 6" :key="column" class="admin-skeleton-bar"></span>
                            </div>
                            <div v-for="row in 6" :key="row" class="admin-skeleton-table-row">
                                <span v-for="column in 6" :key="column" class="admin-skeleton-bar"></span>
                            </div>
                        </article>
                        <article v-if="currentSection === 'assign-queue'" class="admin-card admin-skeleton-riders">
                            <span class="admin-skeleton-bar skeleton-panel-title"></span>
                            <div class="admin-skeleton-rider-chips">
                                <span v-for="rider in 4" :key="rider" class="admin-skeleton-bar"></span>
                            </div>
                        </article>
                    </template>
                </div>
                <section v-else-if="currentSection === 'dashboard' && pageData" class="page-stack">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">{{ currentDate }}</p>
                                    <h1>Good {{ greeting }}, {{ (user?.name || 'team').split(' ')[0] }}</h1>
                            <p class="admin-muted">Here’s your operations snapshot for today.</p>
                        </div>
                        <button class="admin-button" @click="loadSection"><span aria-hidden="true">↻</span> Refresh data</button>
                    </div>
                    <div class="metrics-grid">
                        <article v-for="(metric, index) in pageData.metrics" :key="metric.label" class="metric-card admin-card">
                            <div class="metric-top">
                                <span class="metric-icon" :class="`metric-icon-${index % 4}`">{{ ['↗', '◈', '♙', '⇄', '◷', '!', '!', '⚑', '▣', '♧'][index] }}</span>
                                <span v-if="metric.attention" class="metric-indicator" :class="{ 'metric-indicator-alert': Number(metric.value) > 0 }">{{ Number(metric.value) > 0 ? 'Needs attention' : 'All clear' }}</span>
                            </div>
                            <p class="metric-value">{{ metric.unit === 'kobo' ? formatMoney(metric.value) : Number(metric.value).toLocaleString() }}</p>
                            <p class="metric-label">{{ metric.label }}</p>
                            <p v-if="metric.hint" class="metric-hint">{{ metric.hint }}</p>
                        </article>
                    </div>
                    <div class="dashboard-grid">
                        <section class="admin-card status-panel">
                            <div class="section-heading"><div><h2>Jobs by status</h2><p class="admin-muted">Live workload across the delivery lifecycle.</p></div><button class="text-link" @click="navigate('jobs')">All jobs <span>→</span></button></div>
                            <div class="status-grid">
                                <div v-for="(count, status) in pageData.status_counts" :key="status" class="status-cell">
                                    <span class="status-count">{{ count }}</span>
                                    <span class="admin-muted">{{ pageData.status_labels[status] }}</span>
                                </div>
                            </div>
                        </section>
                        <section class="admin-card attention-panel">
                            <div class="section-heading"><div><h2>Needs attention</h2><p class="admin-muted">Jobs requiring an operational follow-up.</p></div><span class="admin-badge admin-badge-warning">{{ pageData.attention_jobs.length }} open</span></div>
                            <div v-if="pageData.attention_jobs.length" class="attention-list">
                                <button v-for="job in pageData.attention_jobs" :key="job.id" type="button" class="attention-item" @click="openJobDetail(job.id)">
                                    <span class="attention-mark" :class="statusClass(job.status)"></span>
                                    <span class="attention-info"><strong>{{ job.reference }}</strong><small>{{ job.customer || 'Customer' }} · {{ job.depot || 'No depot' }}</small></span>
                                    <span class="admin-badge" :class="statusClass(job.status)">{{ job.status.replaceAll('_', ' ') }}</span>
                                    <span class="attention-arrow">→</span>
                                </button>
                            </div>
                            <div v-else class="empty-state compact-empty"><span class="empty-icon">✓</span><strong>Nothing urgent</strong><p class="admin-muted">There are no jobs requiring attention.</p></div>
                        </section>
                    </div>
                    <section class="admin-card attention-panel">
                        <div class="section-heading">
                            <div><h2>Customer attention</h2><p class="admin-muted">Identity reviews, customer requests, and open disputes.</p></div>
                            <span class="admin-badge admin-badge-warning">{{ pageData.customer_attention.length }} open</span>
                        </div>
                        <div v-if="pageData.customer_attention.length" class="attention-list">
                            <button
                                v-for="item in pageData.customer_attention"
                                :key="`${item.type}-${item.id}`"
                                type="button"
                                class="attention-item"
                                @click="openCustomerAttention(item)"
                            >
                                <span class="attention-mark" :class="statusClass(item.status)"></span>
                                <span class="attention-info"><strong>{{ item.title }}</strong><small>{{ item.customer || 'Customer' }} · {{ item.detail }}</small></span>
                                <span class="admin-badge" :class="statusClass(item.status)">{{ item.status.replaceAll('_', ' ') }}</span>
                                <span class="attention-arrow">→</span>
                            </button>
                        </div>
                        <div v-else class="empty-state compact-empty"><span class="empty-icon">✓</span><strong>No customer items pending</strong><p class="admin-muted">There are no identity reviews, customer requests, or open disputes.</p></div>
                    </section>
                    <section class="admin-card dashboard-activity-card" aria-labelledby="dashboard-activity-title">
                        <div class="section-heading">
                            <div>
                                <h2 id="dashboard-activity-title">Activity history</h2>
                                <p class="admin-muted">Recent job updates and admin actions, with searchable history.</p>
                            </div>
                            <span class="admin-badge">{{ dashboardActivity.total.toLocaleString() }} events</span>
                        </div>
                        <div class="dashboard-activity-toolbar">
                            <form class="dashboard-activity-search" @submit.prevent="searchDashboardActivity">
                                <label class="sr-only" for="dashboard-activity-search">Search activity history</label>
                                <input
                                    id="dashboard-activity-search"
                                    v-model="dashboardActivitySearch"
                                    class="admin-input"
                                    type="search"
                                    maxlength="100"
                                    placeholder="Search by action, admin, or job"
                                >
                                <button class="admin-button admin-button-primary" type="submit" :disabled="dashboardActivityLoading">Search</button>
                                <button v-if="dashboardActivitySearch" class="admin-button" type="button" :disabled="dashboardActivityLoading" @click="clearDashboardActivitySearch">Clear</button>
                            </form>
                            <p class="admin-muted">Showing the latest 20 by default. Search and pages include all recorded history.</p>
                        </div>
                        <p v-if="dashboardActivityError" class="error-banner dashboard-activity-error" role="alert">
                            <span>{{ dashboardActivityError }}</span>
                            <button class="admin-button" type="button" @click="loadDashboardActivity(dashboardActivityPage)">Retry</button>
                        </p>
                        <p v-if="dashboardActivityLoading" class="admin-muted dashboard-activity-loading" role="status">Loading activity…</p>
                        <div v-if="dashboardActivity.data.length" class="dashboard-activity-list" aria-live="polite">
                            <article v-for="event in dashboardActivity.data" :key="event.id" class="dashboard-activity-item">
                                <span class="dashboard-activity-marker" :class="`dashboard-activity-marker-${event.type}`" aria-hidden="true"></span>
                                <div class="dashboard-activity-info">
                                    <div class="dashboard-activity-title">
                                        <strong>{{ event.title.replaceAll('.', ' ').replaceAll('_', ' ') }}</strong>
                                        <span class="admin-badge">{{ event.type === 'job_status' ? 'Job update' : 'Admin action' }}</span>
                                    </div>
                                    <p class="admin-muted">{{ event.description }}</p>
                                    <small class="admin-muted">By {{ event.actor }}</small>
                                </div>
                                <time class="dashboard-activity-time" :datetime="event.occurred_at">{{ new Date(event.occurred_at).toLocaleString() }}</time>
                            </article>
                        </div>
                        <div v-else-if="!dashboardActivityLoading && !dashboardActivityError" class="empty-state compact-empty">
                            <strong>{{ dashboardActivitySearch ? 'No matching activity' : 'No activity recorded yet' }}</strong>
                            <p class="admin-muted">{{ dashboardActivitySearch ? 'Try another search term.' : 'Job updates and admin actions will appear here.' }}</p>
                        </div>
                        <nav v-if="dashboardActivity.last_page > 1" class="dashboard-activity-pagination" aria-label="Activity history pages">
                            <span class="admin-muted">Page {{ dashboardActivity.current_page }} of {{ dashboardActivity.last_page }}</span>
                            <div>
                                <button class="admin-button" type="button" :disabled="dashboardActivityLoading || dashboardActivity.current_page <= 1" @click="loadDashboardActivity(dashboardActivity.current_page - 1)">Previous</button>
                                <button class="admin-button" type="button" :disabled="dashboardActivityLoading || dashboardActivity.current_page >= dashboardActivity.last_page" @click="loadDashboardActivity(dashboardActivity.current_page + 1)">Next</button>
                            </div>
                        </nav>
                    </section>
                    <ServiceAreaOverview
                        :overview="pageData.service_areas"
                        :map-center="pageData.service_areas?.map_center"
                        @manage="navigate('service-areas')"
                    />
                </section>

                <ApiIntegrations
                    v-else-if="currentSection === 'integrations' && pageData"
                    :data="pageData"
                    :testing="integrationTesting"
                    :results="integrationResults"
                    :credentials-saving="integrationCredentialsSaving"
                    :credentials-saved-at="integrationCredentialsSavedAt"
                    :saved-credentials="integrationCredentials"
                    @test="testIntegration"
                    @save-credentials="saveIntegrationCredentials"
                    @manage-email-api="navigate('email-api')"
                    @refresh="loadSection"
                />

                <EmailApiSettings
                    v-else-if="currentSection === 'email-api' && pageData"
                    :data="pageData"
                    :saved-credentials="integrationCredentials"
                    :saving="integrationCredentialsSaving['brevo-email']"
                    :saved-at="integrationCredentialsSavedAt['brevo-email']"
                    :testing="integrationTesting['brevo-email']"
                    :test-result="integrationResults['brevo-email']"
                    @save="saveIntegrationCredentials('brevo-email', $event)"
                    @test="testIntegration('brevo-email')"
                    @refresh="loadSection"
                />

                <AppContentEditor
                    v-else-if="currentSection === 'app-content' && pageData"
                    :data="pageData"
                    :csrf-token="csrfToken"
                    :verify-totp="requestTotpVerification"
                    @updated="loadSection"
                />

                <ServiceAreaEditor
                    v-else-if="currentSection === 'service-areas' && pageData"
                    :areas="pageData.areas"
                    :map-center="pageData.map_center"
                    :saving="serviceAreasSaving"
                    @save="saveServiceAreas"
                />

                <section v-else-if="currentSection === 'pricing' && pageData" class="page-stack">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Configuration</p>
                            <h1>Pricing & settings</h1>
                            <p class="admin-muted">Set clear delivery prices. All amounts are shown in Naira; the system stores money in kobo. Changes affect new quotes only.</p>
                        </div>
                    </div>
                    <section class="admin-card pricing-section">
                        <div class="pricing-section-heading">
                            <div>
                                <p class="admin-kicker">Delivery distance</p>
                                <h2>Distance charges</h2>
                                <p class="admin-muted">Each range shows how far a delivery travels and the fee for that range.</p>
                            </div>
                            <button class="admin-button admin-button-primary" @click="openPricingForm('distance')">Add distance range</button>
                        </div>
                        <div class="pricing-distance-grid">
                            <article v-for="(row, index) in pageData.distance_bands" :key="row.id" class="pricing-distance-card">
                                <div class="pricing-card-heading">
                                    <span class="pricing-card-index">Range {{ String(index + 1).padStart(2, '0') }}</span>
                                    <button class="table-action" @click="openPricingForm('distance', row)">Edit</button>
                                </div>
                                <p class="pricing-distance-label">Delivery distance</p>
                                <h3>{{ formatDistance(row.min_km) }}–{{ formatDistance(row.max_km) }} <span>km</span></h3>
                                <div class="pricing-card-price">
                                    <span>Fee for this range</span>
                                    <strong>{{ formatMoney(row.fee_kobo) }}</strong>
                                </div>
                            </article>
                            <p v-if="!pageData.distance_bands?.length" class="pricing-empty">No distance ranges configured yet.</p>
                        </div>
                    </section>

                    <section class="admin-card pricing-section">
                        <div class="pricing-section-heading">
                            <div>
                                <p class="admin-kicker">Package size</p>
                                <h2>Size prices</h2>
                                <p class="admin-muted">Compare each package size and its extra charge. Existing size categories are preserved.</p>
                            </div>
                            <button class="admin-button admin-button-primary" @click="openPricingForm('size')">Add size</button>
                        </div>
                        <div class="pricing-tier-grid">
                            <article v-for="row in pageData.size_tiers" :key="row.id" class="pricing-tier-card">
                                <div class="pricing-card-heading">
                                    <span class="admin-badge" :class="row.is_active ? 'admin-badge-success' : ''">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                                    <button class="table-action" @click="openPricingForm('size', row)">Edit</button>
                                </div>
                                <h3>{{ formatPricingName(row.name) }}</h3>
                                <p class="pricing-tier-description">{{ row.description || 'No package details added.' }}</p>
                                <div class="pricing-card-price">
                                    <span>Additional size fee</span>
                                    <strong>{{ formatMoney(row.fee_kobo) }}</strong>
                                </div>
                                <p class="pricing-tier-meta">{{ row.max_weight_kg == null ? 'Maximum weight not set' : `Up to ${formatDistance(row.max_weight_kg)} kg` }}</p>
                            </article>
                            <p v-if="!pageData.size_tiers?.length" class="pricing-empty">No package sizes configured yet.</p>
                        </div>
                    </section>

                    <section class="admin-card pricing-section">
                        <div class="pricing-section-heading">
                            <div>
                                <p class="admin-kicker">Delivery speed</p>
                                <h2>Speed prices</h2>
                                <p class="admin-muted">The fee and expected delivery time for each speed option.</p>
                            </div>
                            <button class="admin-button admin-button-primary" @click="openPricingForm('speed')">Add speed</button>
                        </div>
                        <div class="pricing-tier-grid">
                            <article v-for="row in pageData.speed_tiers" :key="row.id" class="pricing-tier-card">
                                <div class="pricing-card-heading">
                                    <span class="admin-badge" :class="row.is_active ? 'admin-badge-success' : ''">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                                    <button class="table-action" @click="openPricingForm('speed', row)">Edit</button>
                                </div>
                                <h3>{{ formatPricingName(row.name) }}</h3>
                                <p class="pricing-tier-description">Estimated delivery time: {{ row.sla_minutes }} minutes</p>
                                <div class="pricing-card-price">
                                    <span>Speed fee</span>
                                    <strong>{{ formatMoney(row.fee_kobo) }}</strong>
                                </div>
                            </article>
                            <p v-if="!pageData.speed_tiers?.length" class="pricing-empty">No delivery speeds configured yet.</p>
                        </div>
                    </section>

                    <section class="admin-card pricing-section">
                        <div class="pricing-section-heading">
                            <div>
                                <p class="admin-kicker">Other charges</p>
                                <h2>Pricing settings</h2>
                                <p class="admin-muted">Base, waiting, commission, and unpaid-request rules.</p>
                            </div>
                        </div>
                        <div class="pricing-settings-list">
                            <div v-for="row in pageData.settings" :key="row.id" class="pricing-setting-row">
                                <span>{{ formatPricingSetting(row.key) }}</span>
                                <strong>{{ formatPricingValue(row, 'value') }}</strong>
                                <button class="table-action" @click="openPricingForm('setting', row)">Edit</button>
                            </div>
                            <p v-if="!pageData.settings?.length" class="pricing-empty">No pricing settings configured yet.</p>
                        </div>
                    </section>
                </section>

                <section v-else-if="currentSection === 'branding' && pageData" class="page-stack">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Project identity</p>
                            <h1>Branding</h1>
                            <p class="admin-muted">These are temporary Pikit marks. Replace either image whenever the final design is ready.</p>
                        </div>
                        <button class="admin-button" @click="loadSection">↻ Refresh</button>
                    </div>
                    <div class="admin-branding-grid">
                        <article class="admin-card admin-branding-card">
                            <div class="admin-branding-preview">
                                <img :src="projectIconUrl" class="admin-branding-project-preview" alt="Current Pikit project icon">
                            </div>
                            <div>
                                <p class="admin-kicker">Dashboard identity</p>
                                <h2>Project icon</h2>
                                <p class="admin-muted">Shown beside the Pikit name on the login screen and dashboard.</p>
                            </div>
                            <label class="admin-button admin-button-primary branding-upload">
                                Choose PNG
                                <input type="file" accept="image/png,.png" @change="uploadBrandingAsset('project-icon', $event)">
                            </label>
                            <small class="admin-muted">Square PNG, 64–1024 px. Maximum 2 MB.</small>
                        </article>
                        <article class="admin-card admin-branding-card">
                            <div class="admin-branding-preview">
                                <img :src="faviconUrl" class="admin-branding-favicon-preview" alt="Current browser tab favicon">
                            </div>
                            <div>
                                <p class="admin-kicker">Browser tab</p>
                                <h2>Favicon</h2>
                                <p class="admin-muted">The small icon shown in browser tabs and bookmarks.</p>
                            </div>
                            <label class="admin-button admin-button-primary branding-upload">
                                Choose PNG
                                <input type="file" accept="image/png,.png" @change="uploadBrandingAsset('favicon', $event)">
                            </label>
                            <small class="admin-muted">Square PNG, 64–1024 px. Maximum 2 MB.</small>
                        </article>
                    </div>
                </section>

                <section v-else-if="currentSection === 'admin-security' && pageData" class="page-stack">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Account protection</p>
                            <h1>Admin security</h1>
                            <p class="admin-muted">Manage the extra verification required for sensitive operations.</p>
                        </div>
                        <button class="admin-button" @click="loadSection">↻ Refresh</button>
                    </div>
                    <div class="admin-security-layout">
                        <article class="admin-card admin-security-card">
                            <div class="admin-security-card-heading">
                                <div class="admin-security-title">
                                    <span class="admin-security-icon" aria-hidden="true">⌑</span>
                                    <div>
                                        <p class="admin-kicker">Authenticator app</p>
                                        <h2>Google Authenticator</h2>
                                    </div>
                                </div>
                                <span class="admin-badge" :class="totpEnabled ? 'admin-badge-success' : 'admin-badge-warning'">
                                    <span class="admin-security-status-dot" aria-hidden="true"></span>
                                    {{ totpEnabled ? 'Active' : 'Not set up' }}
                                </span>
                            </div>
                            <p class="admin-security-description">Use a rotating 6-digit code to confirm high-risk actions in the admin dashboard.</p>
                            <div v-if="user && user.email" class="admin-security-account">
                                <span>Authenticator account</span>
                                <strong>{{ user.email }}</strong>
                            </div>

                            <template v-if="totpEnabled && !totpResetMode && !totpDeleteMode">
                                <div class="admin-security-active-state">
                                    <span aria-hidden="true">✓</span>
                                    <p><strong>Protection is active.</strong> An authenticator is already linked to this account. No additional setup is needed.</p>
                                </div>
                                <div class="admin-security-actions">
                                    <button class="admin-button admin-button-primary" type="button" :disabled="totpLoading" @click="reverifyTotp">
                                        {{ totpLoading ? 'Verifying…' : 'Reverify code' }}
                                    </button>
                                    <button class="admin-button" type="button" @click="totpResetMode = true; showTotpPassword = false">Set another authenticator</button>
                                    <button class="admin-button admin-button-danger" type="button" @click="totpDeleteMode = true; showTotpPassword = false">Delete setup</button>
                                </div>
                            </template>
                            <template v-else-if="totpEnabled && totpDeleteMode">
                                <div class="admin-security-warning">
                                    <strong>Delete authenticator setup?</strong>
                                    <p>High-risk actions will be blocked until a new authenticator is set up.</p>
                                </div>
                                <div class="admin-security-form">
                                    <div class="modal-field">
                                        <label class="field-label" for="admin-totp-delete-password">Administrator password</label>
                                        <div class="password-control">
                                            <input id="admin-totp-delete-password" v-model="totpPassword" class="admin-input" :class="{ 'admin-input-invalid': totpFieldErrors.password }" :type="showTotpPassword ? 'text' : 'password'" autocomplete="current-password" :aria-invalid="Boolean(totpFieldErrors.password)" :aria-describedby="totpFieldErrors.password ? 'admin-totp-delete-password-error' : null" @input="totpFieldErrors.password = ''">
                                            <button type="button" class="password-toggle password-toggle-icon" :aria-label="showTotpPassword ? 'Hide administrator password' : 'Show administrator password'" :aria-pressed="showTotpPassword" @click="showTotpPassword = !showTotpPassword">
                                                <svg v-if="!showTotpPassword" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                                                <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3.2 4.2M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.4 0 2.7-.3 3.8-.8" /><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /></svg>
                                            </button>
                                        </div>
                                        <p v-if="totpFieldErrors.password" id="admin-totp-delete-password-error" class="admin-field-error" role="alert">{{ totpFieldErrors.password }}</p>
                                    </div>
                                    <div class="modal-field">
                                        <label class="field-label" for="admin-totp-delete-code">Current 6-digit code</label>
                                        <input id="admin-totp-delete-code" v-model="totpDeleteCode" class="admin-input" :class="{ 'admin-input-invalid': totpFieldErrors.deleteCode }" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" :aria-invalid="Boolean(totpFieldErrors.deleteCode)" :aria-describedby="totpFieldErrors.deleteCode ? 'admin-totp-delete-code-error' : null" @input="totpFieldErrors.deleteCode = ''">
                                        <p v-if="totpFieldErrors.deleteCode" id="admin-totp-delete-code-error" class="admin-field-error" role="alert">{{ totpFieldErrors.deleteCode }}</p>
                                    </div>
                                    <label class="admin-security-confirm"><input v-model="totpDeleteConfirmed" type="checkbox" @change="totpFieldErrors.deleteConfirmation = ''"> I confirm deleting this authenticator.</label>
                                    <p v-if="totpFieldErrors.deleteConfirmation" class="admin-field-error" role="alert">{{ totpFieldErrors.deleteConfirmation }}</p>
                                    <div class="admin-security-actions">
                                        <button class="admin-button admin-button-danger" type="button" :disabled="totpLoading" @click="deleteTotp">Delete authenticator</button>
                                        <button class="admin-button" type="button" @click="totpDeleteMode = false; totpDeleteCode = ''; totpDeleteConfirmed = false; showTotpPassword = false">Cancel</button>
                                    </div>
                                </div>
                            </template>
                            <template v-else>
                                <div class="admin-security-form">
                                    <div class="modal-field">
                                        <label class="field-label" for="admin-totp-password">Administrator password</label>
                                        <div class="password-control">
                                            <input id="admin-totp-password" v-model="totpPassword" class="admin-input" :class="{ 'admin-input-invalid': totpFieldErrors.password }" :type="showTotpPassword ? 'text' : 'password'" autocomplete="current-password" required :aria-invalid="Boolean(totpFieldErrors.password)" :aria-describedby="totpFieldErrors.password ? 'admin-totp-password-error' : null" @input="totpFieldErrors.password = ''">
                                            <button type="button" class="password-toggle password-toggle-icon" :aria-label="showTotpPassword ? 'Hide administrator password' : 'Show administrator password'" :aria-pressed="showTotpPassword" @click="showTotpPassword = !showTotpPassword">
                                                <svg v-if="!showTotpPassword" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                                                <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3.2 4.2M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.4 0 2.7-.3 3.8-.8" /><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /></svg>
                                            </button>
                                        </div>
                                        <p v-if="totpFieldErrors.password" id="admin-totp-password-error" class="admin-field-error" role="alert">{{ totpFieldErrors.password }}</p>
                                    </div>
                                    <template v-if="totpResetMode">
                                        <div class="admin-security-warning">
                                            <strong>Replace the current authenticator</strong>
                                            <p>Keep the old authenticator available until the new setup is confirmed.</p>
                                        </div>
                                        <div class="modal-field">
                                            <label class="field-label" for="admin-totp-reset-code">Current 6-digit code</label>
                                            <input id="admin-totp-reset-code" v-model="totpResetCode" class="admin-input" :class="{ 'admin-input-invalid': totpFieldErrors.resetCode }" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" :aria-invalid="Boolean(totpFieldErrors.resetCode)" :aria-describedby="totpFieldErrors.resetCode ? 'admin-totp-reset-code-error' : null" @input="totpFieldErrors.resetCode = ''">
                                            <p v-if="totpFieldErrors.resetCode" id="admin-totp-reset-code-error" class="admin-field-error" role="alert">{{ totpFieldErrors.resetCode }}</p>
                                        </div>
                                        <label class="admin-security-confirm"><input v-model="totpResetConfirmed" type="checkbox" :aria-describedby="totpFieldErrors.resetConfirmation ? 'admin-totp-reset-confirmation-error' : null" @change="totpFieldErrors.resetConfirmation = ''"> I want to replace the active authenticator.</label>
                                        <label class="admin-security-confirm"><input v-model="totpResetConfirmedAgain" type="checkbox" :aria-describedby="totpFieldErrors.resetConfirmation ? 'admin-totp-reset-confirmation-error' : null" @change="totpFieldErrors.resetConfirmation = ''"> I understand the old authenticator will stop working.</label>
                                        <p v-if="totpFieldErrors.resetConfirmation" id="admin-totp-reset-confirmation-error" class="admin-field-error" role="alert">{{ totpFieldErrors.resetConfirmation }}</p>
                                    </template>
                                    <div class="admin-security-actions">
                                        <button class="admin-button admin-button-primary" :disabled="totpLoading || !totpPassword" @click="startTotpSetup">
                                            {{ totpLoading ? 'Preparing…' : (totpResetMode ? 'Continue to replacement' : 'Set up authenticator') }}
                                        </button>
                                        <button v-if="totpResetMode" class="admin-button" type="button" @click="totpResetMode = false; totpResetCode = ''; totpResetConfirmed = false; totpResetConfirmedAgain = false; showTotpPassword = false">Cancel</button>
                                    </div>
                                </div>
                            </template>
                            <div v-if="totpQr" class="admin-totp-enrollment">
                                <div>
                                    <p class="admin-kicker">Final step</p>
                                    <h3>Scan and confirm</h3>
                                    <p class="admin-muted">Scan this QR code in Google Authenticator, then enter the code it generates.</p>
                                    <p v-if="user && user.email" class="admin-security-enrollment-account">This authenticator will be linked to <strong>{{ user.email }}</strong>.</p>
                                </div>
                                <img :src="totpQr" alt="Google Authenticator QR code">
                                <details>
                                    <summary>Can’t scan the QR code?</summary>
                                    <p class="admin-muted">Enter this setup key manually: <code>{{ totpSecret }}</code></p>
                                </details>
                                <div class="modal-field">
                                    <label class="field-label" for="admin-totp-code">6-digit verification code</label>
                                    <input id="admin-totp-code" v-model="totpCode" class="admin-input" :class="{ 'admin-input-invalid': totpFieldErrors.setupCode }" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" :aria-invalid="Boolean(totpFieldErrors.setupCode)" :aria-describedby="totpFieldErrors.setupCode ? 'admin-totp-code-error' : null" @input="totpFieldErrors.setupCode = ''">
                                    <p v-if="totpFieldErrors.setupCode" id="admin-totp-code-error" class="admin-field-error" role="alert">{{ totpFieldErrors.setupCode }}</p>
                                </div>
                                <button class="admin-button admin-button-primary" :disabled="totpLoading || totpCode.length !== 6" @click="enableTotp">Verify and activate</button>
                            </div>
                        </article>
                        <aside class="admin-card admin-security-info">
                            <p class="admin-kicker">Where it applies</p>
                            <h2>Extra checks for high-risk work</h2>
                            <p class="admin-muted">Your password and authenticator code work together when you access sensitive data or make critical changes.</p>
                            <ul class="admin-security-use-list">
                                <li><span aria-hidden="true">01</span><div><strong>Identity and bank data</strong><small>KYC documents and refund account details</small></div></li>
                                <li><span aria-hidden="true">02</span><div><strong>Financial actions</strong><small>Payouts and refunds</small></div></li>
                                <li><span aria-hidden="true">03</span><div><strong>Admin and integrations</strong><small>Access changes, credentials, and publishing</small></div></li>
                            </ul>
                            <div class="admin-security-tip">
                                <strong>Keep your account safe</strong>
                                <p>Never share verification codes. If you replace your authenticator, verify the new app before closing this page.</p>
                            </div>
                        </aside>
                    </div>
                </section>

                <section v-else-if="currentSection === 'kyc' && pageData" class="page-stack kyc-queue-page" aria-labelledby="kyc-queue-title">
                    <div class="page-heading-row">
                        <div>
                            <p class="admin-kicker">Identity checks</p>
                            <h1 id="kyc-queue-title">{{ pageTitle }}</h1>
                            <p class="admin-muted">Review customer submissions. Opening a record requires Google Authenticator.</p>
                        </div>
                        <button class="admin-button" type="button" @click="loadSection">↻ Refresh</button>
                    </div>
                    <section class="admin-card kyc-queue-tools" aria-label="Search and filter identity submissions">
                        <div class="kyc-queue-tools-heading">
                            <div>
                                <h2>Review queue</h2>
                                <p class="admin-muted">Find a submission by customer, email, ID type, or status.</p>
                            </div>
                            <span class="kyc-security-label"><span class="workspace-pulse"></span>Protected review</span>
                        </div>
                        <div class="kyc-queue-filters">
                            <label class="search-wrap">
                                <span aria-hidden="true">⌕</span>
                                <input v-model="query" type="search" class="admin-input" placeholder="Search identity submissions…" aria-label="Search identity submissions">
                            </label>
                            <div ref="kycStatusDropdown" class="kyc-status-dropdown">
                                <button
                                    ref="kycStatusTrigger"
                                    class="admin-input kyc-status-trigger"
                                    type="button"
                                    aria-label="Filter by review status"
                                    aria-haspopup="listbox"
                                    aria-controls="kyc-status-listbox"
                                    :aria-expanded="kycStatusDropdownOpen"
                                    @click="toggleKycStatusDropdown"
                                    @keydown="openKycStatusDropdownWithKeyboard"
                                >
                                    <span>{{ selectedKycStatusLabel }}</span>
                                    <span class="kyc-status-chevron" :class="{ 'kyc-status-chevron-open': kycStatusDropdownOpen }" aria-hidden="true">⌄</span>
                                </button>
                                <div
                                    v-if="kycStatusDropdownOpen"
                                    class="kyc-status-menu"
                                >
                                    <div class="kyc-status-menu-heading">
                                        <strong>Review status</strong>
                                        <span>Counts in current list</span>
                                    </div>
                                    <div
                                        id="kyc-status-listbox"
                                        class="kyc-status-options"
                                        role="listbox"
                                        aria-label="Review status options"
                                        @keydown="handleKycStatusMenuKeydown"
                                    >
                                        <button
                                            v-for="option in kycStatusOptions"
                                            :key="option.value || 'all'"
                                            class="kyc-status-option"
                                            :class="{ 'kyc-status-option-selected': selectedStatus === option.value }"
                                            type="button"
                                            role="option"
                                            :aria-selected="selectedStatus === option.value"
                                            tabindex="-1"
                                            @click="selectKycStatus(option.value)"
                                        >
                                            <span class="kyc-status-option-label">{{ option.label }}</span>
                                            <span class="kyc-status-option-count">{{ option.count }}</span>
                                            <span class="kyc-status-option-check" aria-hidden="true">{{ selectedStatus === option.value ? '✓' : '' }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <span class="result-count">{{ filteredRows.length }} matching</span>
                        </div>
                    </section>
                    <div v-if="filteredRows.length" class="kyc-review-list">
                        <article v-for="row in filteredRows" :key="row.id" class="admin-card kyc-submission-card">
                            <div class="kyc-submission-heading">
                                <div class="kyc-customer">
                                    <span class="kyc-customer-avatar" aria-hidden="true">{{ (row.customer || 'C').trim().slice(0, 1).toUpperCase() }}</span>
                                    <div class="kyc-customer-copy">
                                        <h2>{{ row.customer || 'Customer' }}</h2>
                                        <p>{{ row.email || 'No email listed' }}</p>
                                    </div>
                                </div>
                                <span class="admin-badge" :class="statusClass(row.status)">{{ formatValue(row.status, { key: 'status' }) }}</span>
                            </div>
                            <dl class="kyc-submission-details">
                                <div>
                                    <dt>Document type</dt>
                                    <dd>{{ row.id_type.toUpperCase() }}</dd>
                                </div>
                                <div>
                                    <dt>ID number</dt>
                                    <dd>Ending {{ row.id_last_four }}</dd>
                                </div>
                                <div>
                                    <dt>Submitted</dt>
                                    <dd>{{ formatValue(row.submitted_at, { key: 'submitted_at' }) }}</dd>
                                </div>
                            </dl>
                            <div class="kyc-submission-footer">
                                <span class="admin-muted">{{ row.document_available ? 'Full details are protected and audited.' : 'The stored document is unavailable.' }}</span>
                                <div class="kyc-submission-actions">
                                    <button
                                        v-if="row.document_available"
                                        class="admin-button"
                                        :class="{ 'admin-button-primary': row.status === 'pending' }"
                                        type="button"
                                        :aria-label="`${row.status === 'pending' ? 'Review' : 'View'} identity record for ${row.customer || 'customer'}`"
                                        @click="openKycReview(row)"
                                    >{{ row.status === 'pending' ? 'Review identity' : 'View review' }} <span aria-hidden="true">→</span></button>
                                    <button
                                        v-else-if="row.status === 'pending'"
                                        class="admin-button admin-button-danger"
                                        type="button"
                                        :aria-label="`Request replacement identity document for ${row.customer || 'customer'}`"
                                        @click="openAction('kyc.request-document', row)"
                                    >Request replacement <span aria-hidden="true">→</span></button>
                                </div>
                            </div>
                        </article>
                    </div>
                    <section v-else class="admin-card kyc-queue-empty empty-state">
                        <span class="empty-icon">⌕</span>
                        <strong>{{ query || selectedStatus ? 'No matching submissions' : 'No identity submissions yet' }}</strong>
                        <p class="admin-muted">{{ query || selectedStatus ? 'Try another search or clear the status filter.' : 'Customer identity submissions will appear here when received.' }}</p>
                        <button v-if="query || selectedStatus" class="admin-button" type="button" @click="query = ''; selectedStatus = ''">Clear filters</button>
                    </section>
                </section>

                <section v-else-if="currentSection === 'riders' && pageData" class="page-stack riders-page">
                    <div class="page-heading-row riders-page-heading">
                        <div>
                            <p class="admin-kicker">Rider operations</p>
                            <h1>Riders</h1>
                            <p class="admin-muted">Review rider readiness, availability, and delivery performance.</p>
                        </div>
                        <div class="heading-buttons">
                            <button class="admin-button admin-button-primary" type="button" @click="openRiderPage">＋ Create rider</button>
                            <button class="admin-button" type="button" @click="loadSection">↻ Refresh</button>
                        </div>
                    </div>

                    <div class="rider-overview-grid">
                        <article v-for="card in riderSummaryCards" :key="card.label" class="admin-card rider-overview-card">
                            <span>{{ card.label }}</span>
                            <strong>{{ card.value }}</strong>
                            <small>{{ card.note }}</small>
                        </article>
                    </div>
                    <p class="rider-overview-note">Counts reflect loaded profiles; this page fetches up to the latest 100.</p>

                    <div class="admin-card riders-toolbar">
                        <label class="search-wrap">
                            <span aria-hidden="true">⌕</span>
                            <input v-model="query" type="search" class="admin-input" placeholder="Search rider profiles">
                        </label>
                        <select v-if="riderStatusOptions.length" v-model="selectedStatus" class="admin-input filter-select" aria-label="Filter riders by approval status">
                            <option value="">All statuses</option>
                            <option v-for="status in riderStatusOptions" :key="status" :value="status">{{ status.replaceAll('_', ' ') }}</option>
                        </select>
                        <span class="result-count">{{ filteredRows.length }} of {{ riderRows.length }} shown</span>
                        <button v-if="query || selectedStatus" class="admin-button" type="button" @click="query = ''; selectedStatus = ''">Clear filters</button>
                    </div>

                    <div v-if="filteredRows.length" class="rider-management-list">
                        <article v-for="row in filteredRows" :key="row.id" class="admin-card rider-management-card">
                            <header class="rider-card-heading">
                                <span class="rider-avatar" aria-hidden="true">{{ String(row.name || '?').slice(0, 1).toUpperCase() }}</span>
                                <div class="rider-card-identity">
                                    <h2>{{ row.name || 'Unnamed rider' }}</h2>
                                    <p>
                                        <span>{{ row.email || 'No email address' }}</span>
                                        <span>{{ row.phone || 'No phone number' }}</span>
                                    </p>
                                    <span class="admin-badge" :class="row.email_verified ? 'admin-badge-success' : 'admin-badge-warning'">
                                        {{ row.email_verified ? 'Email verified' : 'Email not verified' }}
                                    </span>
                                </div>
                                <div class="rider-card-state">
                                    <span class="admin-badge" :class="statusClass(row.status)">{{ row.status }}</span>
                                    <span v-if="row.status === 'approved'" class="admin-badge" :class="row.available ? 'admin-badge-success' : 'admin-badge-warning'">
                                        {{ row.available ? 'Available' : 'Unavailable' }}
                                    </span>
                                </div>
                            </header>

                            <div class="rider-operational-summary">
                                <div>
                                    <span>Vehicle</span>
                                    <strong>{{ String(row.vehicle || '—').replaceAll('_', ' ') }}</strong>
                                </div>
                                <div>
                                    <span>Completed jobs</span>
                                    <strong>{{ row.completed_jobs }}</strong>
                                </div>
                                <div>
                                    <span>Failure rate</span>
                                    <strong>{{ row.failure_rate === null ? '—' : `${row.failure_rate}%` }}</strong>
                                </div>
                                <div>
                                    <span>Owed payout</span>
                                    <strong>{{ formatMoney(row.earnings_owed_kobo) }}</strong>
                                </div>
                            </div>

                            <details class="rider-profile-details">
                                <summary>Identity document and guarantor details</summary>
                                <div class="rider-profile-grid">
                                    <div>
                                        <span>ID document</span>
                                        <a v-if="row.id_document_url" class="table-action" :href="row.id_document_url" target="_blank" rel="noreferrer">View document</a>
                                        <strong v-else>Not uploaded</strong>
                                    </div>
                                    <div><span>Guarantor</span><strong>{{ row.guarantor_name || 'Not provided' }}</strong></div>
                                    <div><span>Guarantor phone</span><strong>{{ row.guarantor_phone || 'Not provided' }}</strong></div>
                                </div>
                            </details>

                            <footer class="rider-management-actions">
                                <button v-for="action in rowActions(row)" :key="action.label" type="button" class="row-action" :class="{ 'row-action-primary': action.primary, 'row-action-danger': action.danger }" :disabled="action.disabled" @click="action.run">{{ action.label }}</button>
                                <span v-if="!rowActions(row).length" class="admin-muted">No actions available</span>
                            </footer>
                        </article>
                    </div>
                    <section v-else class="admin-card riders-empty-state empty-state">
                        <span class="empty-icon">♙</span>
                        <strong>{{ query || selectedStatus ? 'No riders match these filters' : 'No riders yet' }}</strong>
                        <p class="admin-muted">{{ query || selectedStatus ? 'Try another search or clear the selected status.' : 'Create a rider account to begin managing your delivery team.' }}</p>
                        <button v-if="query || selectedStatus" class="admin-button" type="button" @click="query = ''; selectedStatus = ''">Clear filters</button>
                    </section>
                </section>

                <section v-else-if="pageData" class="page-stack">
                    <div class="page-heading-row">
                        <div><p class="admin-kicker">{{ currentSection === 'audit-logs' ? 'Accountability' : 'Operations workspace' }}</p><h1>{{ pageTitle }}</h1><p class="admin-muted">{{ sectionDescription }}</p></div>
                        <div class="heading-buttons">
                            <button v-if="currentSection === 'depots'" class="admin-button admin-button-primary" @click="openDepotForm()">＋ Add depot</button>
                            <button v-if="currentSection === 'admins'" class="admin-button admin-button-primary" @click="openAdminForm()">＋ Add admin</button>
                            <button v-if="currentSection === 'riders'" class="admin-button admin-button-primary" @click="openRiderPage">＋ Create rider</button>
                            <button v-if="currentSection === 'payouts'" class="admin-button admin-button-primary" @click="exportPayouts">↓ Export CSV</button>
                            <button class="admin-button" @click="loadSection">↻ Refresh</button>
                        </div>
                    </div>
                    <div class="table-toolbar">
                        <label class="search-wrap"><span aria-hidden="true">⌕</span><input v-model="query" type="search" class="admin-input" :placeholder="`Search ${pageTitle.toLowerCase()}…`"></label>
                        <select v-if="pageData.filters?.statuses" v-model="selectedStatus" class="admin-input filter-select" @change="loadSection">
                            <option value="">All statuses</option>
                            <option v-for="status in pageData.filters.statuses" :key="status.value" :value="status.value">{{ status.label }}</option>
                        </select>
                        <select v-if="pageData.filters?.depots" v-model="selectedDepot" class="admin-input filter-select" @change="loadSection">
                            <option value="">All depots</option>
                            <option v-for="depot in pageData.filters.depots" :key="depot.id" :value="String(depot.id)">{{ depot.name }}</option>
                        </select>
                        <select v-if="pageData.filters?.riders" v-model="selectedRider" class="admin-input filter-select" @change="loadSection">
                            <option value="">All riders</option>
                            <option v-for="rider in pageData.filters.riders" :key="rider.id" :value="String(rider.user_id)">{{ rider.name }}</option>
                        </select>
                        <select v-if="pageData.filters?.customers" v-model="selectedCustomer" class="admin-input filter-select" @change="loadSection">
                            <option value="">All customers</option>
                            <option v-for="customer in pageData.filters.customers" :key="customer.id" :value="String(customer.id)">{{ customer.name }}</option>
                        </select>
                        <input v-if="currentSection === 'jobs'" v-model="startDate" type="date" class="admin-input filter-select" aria-label="Jobs from date" @change="loadSection">
                        <input v-if="currentSection === 'jobs'" v-model="endDate" type="date" class="admin-input filter-select" aria-label="Jobs to date" @change="loadSection">
                        <span class="result-count">{{ filteredRows.length }} results</span>
                    </div>
                    <DeliveryPointsMap
                        v-if="currentSection === 'depots'"
                        title="Registered pickup points"
                        description="Select a depot to focus its pin. Saved coordinates are used for customer pickup locations and new distance quotes."
                        :points="depotMapPoints"
                        :draggable-points="depotMapEditing"
                        :draggable-point-id="depotMapSelectedId"
                        empty-message="No depot coordinates are saved yet."
                        @point-change="stageDepotMapCoordinate"
                    >
                        <template #actions>
                            <div class="delivery-points-map-actions">
                                <button
                                    v-if="!depotMapEditing"
                                    type="button"
                                    class="admin-button"
                                    @click="startDepotMapEditing"
                                >Edit pin locations</button>
                                <template v-else>
                                    <select
                                        v-model="depotMapSelectedId"
                                        class="admin-input filter-select depot-map-select"
                                        aria-label="Select depot pin to edit"
                                        :disabled="depotMapSaving || !depotMapEditablePoints.length"
                                    >
                                        <option value="">Select a depot to edit</option>
                                        <option v-for="depot in depotMapEditablePoints" :key="depot.id" :value="String(depot.id)">{{ depot.name }}</option>
                                    </select>
                                    <span v-if="depotMapChangedCount" class="admin-muted">{{ depotMapChangedCount }} unsaved</span>
                                    <button
                                        type="button"
                                        class="admin-button"
                                        :disabled="depotMapSaving"
                                        @click="cancelDepotMapEditing"
                                    >Cancel</button>
                                    <button
                                        type="button"
                                        class="admin-button admin-button-primary"
                                        :disabled="depotMapSaving || !depotMapChangedCount"
                                        @click="saveDepotMapLocations"
                                    >{{ depotMapSaving ? 'Saving…' : 'Save locations' }}</button>
                                </template>
                            </div>
                        </template>
                        <template #notice>
                            <div v-if="depotMapDraftRows.length" class="depot-map-coordinate-list" aria-live="polite">
                                <p class="depot-map-coordinate-heading">Coordinates that will be saved</p>
                                <div v-for="depot in depotMapDraftRows" :key="depot.id" class="depot-map-coordinate-row">
                                    <strong>{{ depot.name }}</strong>
                                    <span>Lat {{ depot.lat.toFixed(7) }}</span>
                                    <span>Lng {{ depot.lng.toFixed(7) }}</span>
                                </div>
                            </div>
                        </template>
                    </DeliveryPointsMap>
                    <section class="admin-card table-card">
                        <div v-if="filteredRows.length" class="admin-table-wrap">
                            <table class="admin-table">
                                <thead><tr><th v-for="column in pageData.columns" :key="column.key">{{ column.label }}</th><th class="actions-heading">Actions</th></tr></thead>
                                <tbody>
                                    <tr v-for="row in filteredRows" :key="row.id" @dblclick="currentSection === 'jobs' ? openJobDetail(row.id) : null">
                                        <td v-for="column in pageData.columns" :key="column.key">
                                            <a v-if="column.key === 'id_document_url' && row[column.key]" class="table-action" :href="row[column.key]" target="_blank" rel="noreferrer">View document</a>
                                            <span v-else-if="column.key === 'id_document_url'" class="admin-muted">Not uploaded</span>
                                            <span v-else-if="column.key === 'status' || column.key === 'payout_status' || column.key === 'state'" class="admin-badge" :class="statusClass(row[column.key])">{{ formatValue(row[column.key], column) }}</span>
                                            <span v-else-if="column.key === 'needs_action'" class="admin-badge" :class="row[column.key] ? 'admin-badge-danger' : 'admin-badge-success'">{{ row[column.key] ? 'Action needed' : 'Clear' }}</span>
                                            <span v-else-if="column.format === 'money'" class="money-cell">{{ formatValue(row[column.key], column) }}</span>
                                            <span v-else-if="column.key === 'failure_rate'">{{ row[column.key] === null ? '—' : `${row[column.key]}%` }}</span>
                                            <span v-else-if="column.key.endsWith('_at')">{{ formatValue(row[column.key], column) }}</span>
                                            <span v-else-if="typeof row[column.key] === 'boolean'" :class="{ 'boolean-yes': row[column.key] }">{{ formatValue(row[column.key], column) }}</span>
                                            <button v-else-if="column.key === 'reference' && currentSection === 'jobs'" class="table-link" @click="openJobDetail(row.id)">{{ row[column.key] }}</button>
                                            <span v-else>{{ formatValue(row[column.key], column) }}</span>
                                        </td>
                                        <td class="actions-cell">
                                            <button v-for="action in rowActions(row)" :key="action.label" type="button" class="row-action" :class="{ 'row-action-primary': action.primary, 'row-action-danger': action.danger }" :disabled="action.disabled" @click="action.run">{{ action.label }}</button>
                                            <span v-if="!rowActions(row).length" class="admin-muted">—</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="empty-state"><span class="empty-icon">⌕</span><strong>{{ query ? 'No matching records' : currentSection === 'notifications' ? 'No delivery updates yet' : 'No records yet' }}</strong><p class="admin-muted">{{ query ? 'Try another search term or clear your filters.' : currentSection === 'notifications' ? 'New delivery requests, assignments, and status changes will appear here.' : 'Records will appear here as operations begin.' }}</p></div>
                    </section>
                    <div v-if="currentSection === 'assign-queue' && pageData.riders" class="admin-card available-riders">
                        <div class="section-heading"><div><h2>Available riders</h2><p class="admin-muted">Approved riders, ordered by active workload to help balance assignments.</p></div><span class="admin-badge admin-badge-success">{{ pageData.riders.length }} available</span></div>
                        <div v-if="pageData.riders.length" class="rider-chip-list">
                            <span v-for="rider in pageData.riders" :key="rider.id" class="rider-chip"><strong>{{ rider.name }}</strong><small>{{ rider.vehicle }} · {{ rider.active_jobs_count }} active</small></span>
                        </div>
                        <p v-else class="admin-muted">No approved riders are available right now.</p>
                    </div>
                </section>
                <div v-else-if="!loading" class="empty-state"><strong>Page unavailable</strong><p class="admin-muted">We couldn’t find the requested operations page.</p></div>
            </main>
        </div>

        <div
            v-if="totpVerification"
            class="admin-modal-backdrop admin-totp-prompt-backdrop"
            @click.self="closeTotpVerification(false)"
        >
            <section
                class="admin-modal admin-panel admin-totp-prompt"
                role="dialog"
                aria-modal="true"
                aria-labelledby="admin-totp-prompt-title"
                aria-describedby="admin-totp-prompt-description"
                @keydown.esc.stop.prevent="closeTotpVerification(false)"
            >
                <form @submit.prevent="submitTotpVerification">
                    <div class="admin-totp-prompt-heading">
                        <span class="admin-security-icon" aria-hidden="true">⌑</span>
                    </div>
                    <p class="admin-kicker">Additional security check</p>
                    <h2 id="admin-totp-prompt-title">Verify it’s you</h2>
                    <p id="admin-totp-prompt-description" class="admin-muted">{{ totpVerification.description }}</p>
                    <div class="modal-field">
                        <span id="admin-totp-prompt-code-label" class="field-label">6-digit authenticator code</span>
                        <div
                            class="admin-totp-digit-row"
                            role="group"
                            aria-labelledby="admin-totp-prompt-code-label"
                            :data-state="totpVerification.status"
                        >
                            <input
                                v-for="(_, index) in totpVerification.digits"
                                :key="index"
                                :ref="element => setTotpInputRef(element, index)"
                                :value="totpVerification.digits[index]"
                                class="admin-totp-digit"
                                type="text"
                                inputmode="numeric"
                                :autocomplete="index === 0 ? 'one-time-code' : 'off'"
                                pattern="[0-9]*"
                                maxlength="6"
                                :aria-label="`Digit ${index + 1} of 6`"
                                :aria-invalid="totpVerification.status === 'invalid'"
                                :disabled="totpVerification.loading"
                                @focus="$event.target.select()"
                                @input="handleTotpDigitInput(index, $event)"
                                @keydown="handleTotpDigitKeydown(index, $event)"
                            >
                        </div>
                    </div>
                    <p v-if="totpVerification.error" class="admin-totp-prompt-error" role="alert">{{ totpVerification.error }}</p>
                    <p class="admin-totp-prompt-help">Open Google Authenticator and enter the current code for your Pikit admin account.</p>
                    <div class="admin-totp-prompt-actions">
                        <button class="admin-button" type="button" :disabled="totpVerification.loading" @click="closeTotpVerification(false)">Cancel</button>
                    </div>
                </form>
            </section>
        </div>

        <div v-if="modal" class="admin-modal-backdrop" @click.self="modal = null">
            <section class="admin-modal admin-panel" role="dialog" aria-modal="true" :aria-label="modal.title">
                <div class="modal-heading"><div><p class="admin-kicker">Confirm operational change</p><h2>{{ modal.title }}</h2></div><button type="button" class="icon-button" @click="modal = null">×</button></div>
                <form @submit.prevent="submitModal">
                    <p v-if="modal.description" class="admin-muted">{{ modal.description }}</p>
                    <div v-for="field in actionFields" :key="field.key" class="modal-field">
                        <label class="field-label" :for="`admin-modal-${field.key}`">{{ field.label }}<i v-if="field.required"> *</i></label>
                        <select v-if="field.type === 'select'" :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" class="admin-input" :required="field.required">
                            <option value="" disabled>Select…</option>
                            <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <textarea v-else-if="field.type === 'textarea'" :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" class="admin-input textarea-input" :required="field.required" rows="3"></textarea>
                        <input v-else-if="field.type === 'checkbox'" :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" type="checkbox" class="admin-checkbox">
                        <div v-else-if="field.type === 'password'" class="password-control">
                            <input :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" :type="showModalPassword ? 'text' : 'password'" :required="field.required" class="admin-input">
                            <button type="button" class="password-toggle" :aria-label="showModalPassword ? 'Hide temporary password' : 'Show temporary password'" :aria-pressed="showModalPassword" @click="showModalPassword = !showModalPassword">{{ showModalPassword ? 'Hide' : 'Show' }}</button>
                        </div>
                        <div v-else-if="field.type === 'money-naira'" class="admin-money-input">
                            <span aria-hidden="true">₦</span>
                            <input :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" type="text" inputmode="decimal" autocomplete="off" placeholder="1,250.50" :required="field.required" class="admin-input">
                        </div>
                        <input v-else :id="`admin-modal-${field.key}`" v-model="modalData[field.key]" :type="field.type || 'text'" :required="field.required" :min="field.min" :step="field.step" class="admin-input">
                        <p v-if="field.hint" class="admin-muted modal-field-hint">{{ field.hint }}</p>
                    </div>
                    <DeliveryPointsMap
                        v-if="modal.action === 'depot.create' || modal.action === 'depot.update'"
                        title="Pickup location pin"
                        description="Set the exact depot location on the map."
                        :editable="true"
                        :editable-point="depotFormPoint"
                        :map-center="depotMapCenter"
                        :compact="true"
                        @point-change="updateDepotMapCoordinates"
                    />
                    <p v-if="modal.danger" class="modal-warning">This change will be recorded in the audit log. Verify the reason before continuing.</p>
                    <div class="modal-actions"><button type="button" class="admin-button" @click="modal = null">Cancel</button><button type="submit" class="admin-button" :class="modal.danger ? 'admin-button-danger' : 'admin-button-primary'">{{ modal.submit }}</button></div>
                </form>
            </section>
        </div>

        <div v-if="detailLoading || detail" class="admin-modal-backdrop" @click.self="detail = null">
            <section class="detail-drawer admin-panel" role="dialog" aria-modal="true" aria-label="Job detail">
        <div v-if="detailLoading" class="admin-drawer-skeleton" role="status" aria-label="Loading job details">
            <span class="admin-skeleton-bar skeleton-title"></span>
            <span class="admin-skeleton-bar skeleton-description"></span>
            <div class="admin-skeleton-drawer-grid"><span v-for="item in 4" :key="item" class="admin-skeleton-bar"></span></div>
            <div v-for="section in 4" :key="section" class="admin-skeleton-drawer-section">
                <span class="admin-skeleton-bar skeleton-panel-title"></span>
                <span v-for="row in 2" :key="row" class="admin-skeleton-bar"></span>
            </div>
        </div>
                <template v-else-if="detail">
                    <div class="modal-heading"><div><p class="admin-kicker">Job record</p><h2>{{ detail.job.reference }}</h2></div><button type="button" class="icon-button" @click="detail = null">×</button></div>
                    <div class="detail-summary">
                        <span class="admin-badge" :class="statusClass(detail.job.status)">{{ detail.job.status.replaceAll('_', ' ') }}</span>
                        <span class="money-cell">{{ formatMoney(detail.job.total_kobo) }}</span>
                    </div>
                    <div class="detail-grid">
                        <div><small>Customer</small><strong>{{ detail.job.customer || '—' }}</strong></div>
                        <div><small>Rider</small><strong>{{ detail.job.rider || 'Unassigned' }}</strong></div>
                        <div><small>Depot</small><strong>{{ detail.job.depot || '—' }}</strong></div>
                        <div><small>PIN attempts</small><strong>{{ detail.pin_attempts }}</strong></div>
                    </div>
                    <DeliveryPointsMap
                        title="Drop-off location"
                        description="Named from the delivery address and landmark."
                        :points="detail.job.dropoff_location ? [detail.job.dropoff_location] : []"
                        empty-message="No saved drop-off coordinates are available for this job."
                        compact
                    />
                    <section class="detail-section"><h3>Itemized price</h3><div v-for="line in detail.price_lines" :key="line.label" class="detail-line"><span>{{ line.label }}</span><strong>{{ formatMoney(line.amount_kobo) }}</strong></div></section>
                    <section class="detail-section"><h3>Status timeline</h3><div v-for="entry in detail.timeline" :key="`${entry.status}-${entry.at}`" class="timeline-entry"><span class="timeline-dot"></span><div><strong>{{ entry.status.replaceAll('_', ' ') }}</strong><p>{{ entry.note || entry.actor }} · {{ entry.at ? new Date(entry.at).toLocaleString() : '' }}</p></div></div><p v-if="!detail.timeline.length" class="admin-muted">No status changes recorded.</p></section>
                    <section class="detail-section"><h3>Payment attempts</h3><div v-for="payment in detail.payments" :key="payment.reference" class="detail-line"><span>{{ payment.reference }} · {{ payment.status }}</span><strong>{{ formatMoney(payment.amount_kobo) }}</strong></div><p v-if="!detail.payments.length" class="admin-muted">No payment attempts.</p></section>
                    <section class="detail-section"><h3>Photos & evidence</h3><div class="evidence-list"><a v-for="photo in detail.photos" :key="photo.url" :href="photo.url" target="_blank" rel="noreferrer" class="admin-button">{{ photo.type.replaceAll('_', ' ') }} ↗</a></div><p v-if="!detail.photos.length" class="admin-muted">No photos attached.</p></section>
                    <section class="detail-section"><h3>Internal notes</h3><article v-for="note in detail.notes" :key="note.created_at" class="note-card"><p>{{ note.body }}</p><small>{{ note.author }} · {{ new Date(note.created_at).toLocaleString() }}</small></article><p v-if="!detail.notes.length" class="admin-muted">No internal notes.</p><button class="admin-button" @click="openAction('job.add-note', detail.job)">＋ Add note</button></section>
                </template>
            </section>
        </div>

        <div v-if="customerDetailLoading || customerDetail" class="admin-modal-backdrop" @click.self="customerDetail = null">
            <section class="detail-drawer admin-panel" role="dialog" aria-modal="true" aria-label="Customer account">
                <div v-if="customerDetailLoading" class="admin-drawer-skeleton" role="status" aria-label="Loading customer audit details">
                    <span class="admin-skeleton-bar skeleton-title"></span>
                    <span class="admin-skeleton-bar skeleton-description"></span>
                    <div class="admin-skeleton-table">
                        <div v-for="row in 6" :key="row" class="admin-skeleton-table-row">
                            <span v-for="column in 5" :key="column" class="admin-skeleton-bar"></span>
                        </div>
                    </div>
                </div>
                <template v-else-if="customerDetail">
                    <div class="modal-heading">
                        <div class="customer-identity">
                            <div class="customer-avatar" role="img" :aria-label="`${customerDetail.customer.name} profile photo`">
                                <span aria-hidden="true">{{ (customerDetail.customer.name || 'C').slice(0, 1).toUpperCase() }}</span>
                                <img v-if="customerDetail.customer.avatar_url" :src="customerDetail.customer.avatar_url" alt="" referrerpolicy="no-referrer" @error="$event.target.style.display = 'none'">
                            </div>
                            <div><p class="admin-kicker">Customer account</p><h2>{{ customerDetail.customer.name }}</h2><p class="admin-muted">{{ customerDetail.customer.email }} · {{ customerDetail.customer.phone || 'No phone' }}</p></div>
                        </div>
                        <button type="button" class="icon-button" @click="customerDetail = null">×</button>
                    </div>
                    <div class="detail-summary">
                        <span class="admin-badge" :class="statusClass(customerDetail.customer.status)">{{ customerDetail.customer.status }}</span>
                        <span>{{ customerDetail.jobs.length }} of {{ customerDetail.jobs_pagination.total }} jobs</span>
                        <span>Joined {{ formatValue(customerDetail.customer.created_at, { key: 'created_at' }) }}</span>
                        <span>Email {{ customerDetail.customer.email_verified ? 'verified' : 'not verified' }}</span>
                        <span>Phone {{ customerDetail.customer.phone_verified ? 'verified' : 'not verified' }}</span>
                        <span>Identity {{ customerDetail.customer.kyc_status || 'not started' }}</span>
                        <span v-if="customerDetail.customer.open_refund_details_requests">Refund details requested: {{ customerDetail.customer.open_refund_details_requests }}</span>
                        <span class="admin-badge" :class="customerDetail.customer.needs_action ? 'admin-badge-danger' : 'admin-badge-success'">{{ customerDetail.customer.needs_action ? 'Action needed' : 'Account clear' }}</span>
                    </div>
                    <section class="detail-section">
                        <h3>Account & notification settings</h3>
                        <div class="detail-grid">
                            <div><small>Profile completed</small><strong>{{ formatValue(customerDetail.customer.profile_completed_at, { key: 'profile_completed_at' }) }}</strong></div>
                            <div><small>Email verified</small><strong>{{ formatValue(customerDetail.customer.email_verified_at, { key: 'email_verified_at' }) }}</strong></div>
                            <div><small>Phone verified</small><strong>{{ formatValue(customerDetail.customer.phone_verified_at, { key: 'phone_verified_at' }) }}</strong></div>
                            <div><small>Delivery updates</small><strong>{{ customerDetail.customer.notification_preferences.delivery_updates ? 'Enabled' : 'Disabled' }}</strong></div>
                        </div>
                    </section>

                    <section class="detail-section">
                        <div class="section-heading"><div><h3>Identity verification history</h3><p class="admin-muted">Identifiers are masked here. Document access requires Google Authenticator.</p></div></div>
                        <div v-if="customerDetail.kyc_submissions.length" class="audit-record-list">
                            <article v-for="submission in customerDetail.kyc_submissions" :key="submission.id" class="note-card">
                                <div class="detail-summary">
                                    <span class="admin-badge" :class="statusClass(submission.status)">{{ submission.status }}</span>
                                    <span>{{ submission.id_type.toUpperCase() }} ending {{ submission.id_last_four }}</span>
                                </div>
                                <p class="admin-muted">Submitted {{ formatValue(submission.submitted_at, { key: 'submitted_at' }) }} · Consent {{ formatValue(submission.consented_at, { key: 'consented_at' }) }} · {{ submission.consent_version || 'legacy consent' }}</p>
                                <p v-if="submission.reviewed_at" class="admin-muted">Reviewed {{ formatValue(submission.reviewed_at, { key: 'reviewed_at' }) }} by {{ submission.reviewer || 'Admin' }}</p>
                                <p v-if="submission.review_note"><strong>Review note:</strong> {{ submission.review_note }}</p>
                                <button type="button" class="admin-button" @click="reviewCustomerIdentity(submission)">Open protected identity record</button>
                            </article>
                        </div>
                        <p v-else class="admin-muted">No identity submission has been made.</p>
                    </section>

                    <section class="detail-section">
                        <h3>Saved places</h3>
                        <div v-if="customerDetail.saved_places.length" class="audit-record-list">
                            <article v-for="place in customerDetail.saved_places" :key="place.id" class="note-card">
                                <strong>{{ place.label }} <span v-if="place.is_default" class="admin-badge admin-badge-success">Default</span></strong>
                                <p>{{ place.address }}</p>
                                <p v-if="place.landmark" class="admin-muted">Landmark: {{ place.landmark }}</p>
                                <small class="admin-muted">Coordinates {{ place.latitude }}, {{ place.longitude }} · Added {{ formatValue(place.created_at, { key: 'created_at' }) }}</small>
                            </article>
                        </div>
                        <p v-else class="admin-muted">No saved places.</p>
                    </section>

                    <section class="detail-section">
                        <h3>Sign-in and push devices</h3>
                        <div class="detail-grid">
                            <div><small>Sign-in sessions</small><strong>{{ customerDetail.device_sessions.length }}</strong></div>
                            <div><small>Push-enabled devices</small><strong>{{ customerDetail.push_devices.length }}</strong></div>
                        </div>
                        <div v-for="device in customerDetail.device_sessions" :key="`session-${device.name}-${device.created_at}`" class="note-card">
                            <strong>{{ device.name || 'Session' }}</strong>
                            <p class="admin-muted">Created {{ formatValue(device.created_at, { key: 'created_at' }) }} · Last used {{ formatValue(device.last_used_at, { key: 'last_used_at' }) }}</p>
                        </div>
                        <div v-for="device in customerDetail.push_devices" :key="`push-${device.id}`" class="note-card">
                            <strong>{{ device.platform }} push device</strong>
                            <p class="admin-muted">Last registered {{ formatValue(device.last_used_at, { key: 'last_used_at' }) }}</p>
                        </div>
                        <p v-if="!customerDetail.device_sessions.length && !customerDetail.push_devices.length" class="admin-muted">No active sign-in or push devices.</p>
                    </section>

                    <section class="detail-section">
                        <h3>Refund detail requests</h3>
                        <div v-if="customerDetail.refund_details_requests.length" class="audit-record-list">
                            <article v-for="request in customerDetail.refund_details_requests" :key="request.id" class="note-card">
                                <div class="detail-summary">
                                    <span class="admin-badge" :class="statusClass(request.status)">{{ request.status }}</span>
                                    <span>{{ request.job_reference || `Refund ${request.refund_id}` }}</span>
                                </div>
                                <p>{{ request.request_note }}</p>
                                <p class="admin-muted">Requested {{ formatValue(request.requested_at, { key: 'requested_at' }) }} · Submitted {{ formatValue(request.submitted_at, { key: 'submitted_at' }) }}</p>
                                <button v-if="request.status === 'submitted'" type="button" class="admin-button" @click="openCustomerRefundDetails(request)">View bank details (Authenticator required)</button>
                            </article>
                        </div>
                        <p v-else class="admin-muted">No refund detail requests.</p>
                    </section>

                    <section class="detail-section">
                        <h3>Customer notifications</h3>
                        <div v-if="customerDetail.notifications.length" class="audit-record-list">
                            <article v-for="notification in customerDetail.notifications" :key="notification.id" class="note-card">
                                <div class="detail-summary"><strong>{{ notification.title }}</strong><span>{{ notification.read_at ? 'Read' : 'Unread' }}</span></div>
                                <p>{{ notification.body }}</p>
                                <small class="admin-muted">{{ formatValue(notification.created_at, { key: 'created_at' }) }}</small>
                            </article>
                        </div>
                        <p v-else class="admin-muted">No in-app notifications.</p>
                        <button
                            v-if="customerDetail.notifications_pagination.current_page < customerDetail.notifications_pagination.last_page"
                            type="button"
                            class="admin-button"
                            :disabled="customerAuditLoading !== ''"
                            @click="loadMoreCustomerAudit('notifications')"
                        >{{ customerAuditLoading === 'notifications' ? 'Loading…' : 'Load more notifications' }}</button>
                    </section>

                    <section class="detail-section">
                        <h3>Administrative audit history ({{ customerDetail.audit_logs_pagination.total }})</h3>
                        <div v-if="customerDetail.audit_logs.length" class="audit-record-list">
                            <details v-for="(entry, index) in customerDetail.audit_logs" :key="`${entry.action}-${entry.created_at}-${index}`" class="note-card">
                                <summary><strong>{{ entry.action.replaceAll('.', ' ') }}</strong> · {{ entry.actor }} · {{ formatValue(entry.created_at, { key: 'created_at' }) }}</summary>
                                <pre v-if="entry.before" class="audit-json">{{ formatAuditValues(entry.before) }}</pre>
                                <pre v-if="entry.after" class="audit-json">{{ formatAuditValues(entry.after) }}</pre>
                            </details>
                        </div>
                        <p v-else class="admin-muted">No administrative audit events for this customer yet.</p>
                        <button
                            v-if="customerDetail.audit_logs_pagination.current_page < customerDetail.audit_logs_pagination.last_page"
                            type="button"
                            class="admin-button"
                            :disabled="customerAuditLoading !== ''"
                            @click="loadMoreCustomerAudit('audit_logs')"
                        >{{ customerAuditLoading === 'audit_logs' ? 'Loading…' : 'Load more audit events' }}</button>
                    </section>

                    <section class="detail-section">
                        <div class="section-heading"><div><h3>Delivery, payment & dispute history</h3><p class="admin-muted">Showing {{ customerDetail.jobs.length }} of {{ customerDetail.jobs_pagination.total }} deliveries, with status, payment, refund, and dispute details.</p></div></div>
                        <div v-if="customerDetail.jobs.length" class="audit-record-list">
                            <details v-for="job in customerDetail.jobs" :key="job.id" class="note-card customer-job-audit">
                                <summary>
                                    <strong>{{ job.reference }}</strong>
                                    <span class="admin-badge" :class="statusClass(job.status)">{{ job.status.replaceAll('_', ' ') }}</span>
                                    <span>{{ formatMoney(job.total_kobo) }}</span>
                                </summary>
                                <div class="detail-grid">
                                    <div><small>Pickup depot</small><strong>{{ job.depot || '—' }}</strong></div>
                                    <div><small>Rider</small><strong>{{ job.rider || 'Unassigned' }}</strong></div>
                                    <div><small>Waybill</small><strong>{{ job.waybill_number || '—' }}</strong></div>
                                    <div><small>Goods</small><strong>{{ job.goods_description || '—' }}</strong></div>
                                    <div><small>Collector</small><strong>{{ job.collector_name || '—' }} · {{ job.collector_phone || '—' }}</strong></div>
                                    <div><small>Receiver</small><strong>{{ job.receiver_name || '—' }} · {{ job.receiver_phone || '—' }}</strong></div>
                                    <div><small>Drop-off</small><strong>{{ job.dropoff_address || '—' }} · {{ job.dropoff_landmark || '—' }}</strong></div>
                                </div>
                                <button type="button" class="admin-button" @click="openCustomerJob(job.id)">Open full delivery record</button>
                                <div v-if="job.payments.length" class="audit-subsection">
                                    <h4>Payments & refunds</h4>
                                    <article v-for="payment in job.payments" :key="payment.reference" class="audit-line">
                                        <strong>{{ payment.status }} · {{ formatMoney(payment.amount_kobo) }}</strong>
                                        <span>{{ payment.provider }} {{ payment.channel ? `· ${payment.channel}` : '' }} · {{ payment.reference }}</span>
                                        <span v-for="refund in payment.refunds" :key="`${refund.created_at}-${refund.amount_kobo}`">
                                            Refund {{ refund.status }} · {{ formatMoney(refund.amount_kobo) }} · {{ refund.reason }}
                                        </span>
                                    </article>
                                </div>
                                <div v-if="job.status_history.length" class="audit-subsection">
                                    <h4>Status history</h4>
                                    <p v-for="(history, index) in job.status_history" :key="`${history.status}-${history.created_at}-${index}`" class="audit-line">
                                        <strong>{{ history.status.replaceAll('_', ' ') }}</strong> · {{ history.actor }} · {{ formatValue(history.created_at, { key: 'created_at' }) }}
                                        <span v-if="history.note">{{ history.note }}</span>
                                    </p>
                                </div>
                                <div v-if="job.disputes.length" class="audit-subsection">
                                    <h4>Disputes</h4>
                                    <article v-for="(dispute, index) in job.disputes" :key="`${dispute.status}-${index}`" class="audit-line">
                                        <strong>{{ dispute.status }} · {{ dispute.opened_by || 'Customer' }}</strong>
                                        <span>{{ dispute.reason }}</span>
                                        <span v-if="dispute.resolution_note">Resolution: {{ dispute.resolution_note }}</span>
                                        <span v-if="dispute.resolved_by">Resolved by {{ dispute.resolved_by }} · {{ formatValue(dispute.resolved_at, { key: 'resolved_at' }) }}</span>
                                    </article>
                                </div>
                                <div v-if="job.notes.length" class="audit-subsection">
                                    <h4>Internal notes</h4>
                                    <p v-for="(note, index) in job.notes" :key="`${note.created_at}-${index}`" class="audit-line">{{ note.body }} · {{ note.author }} · {{ formatValue(note.created_at, { key: 'created_at' }) }}</p>
                                </div>
                            </details>
                        </div>
                        <div v-else class="empty-state"><strong>No jobs yet</strong><p class="admin-muted">This customer has not created a job.</p></div>
                        <button
                            v-if="customerDetail.jobs_pagination.current_page < customerDetail.jobs_pagination.last_page"
                            type="button"
                            class="admin-button"
                            :disabled="customerAuditLoading !== ''"
                            @click="loadMoreCustomerAudit('jobs')"
                        >{{ customerAuditLoading === 'jobs' ? 'Loading…' : 'Load more delivery records' }}</button>
                    </section>
                </template>
            </section>
        </div>

        <div v-if="riderActivityLoading || riderActivity" class="admin-modal-backdrop" @click.self="riderActivity = null">
            <section class="detail-drawer admin-panel" role="dialog" aria-modal="true" aria-label="Rider activity report">
                <div v-if="riderActivityLoading && !riderActivity" class="admin-drawer-skeleton" role="status" aria-label="Loading rider activity">
                    <span class="admin-skeleton-bar skeleton-title"></span>
                    <span class="admin-skeleton-bar skeleton-description"></span>
                    <div v-for="row in 6" :key="row" class="admin-skeleton-table-row">
                        <span class="admin-skeleton-bar"></span>
                        <span class="admin-skeleton-bar"></span>
                    </div>
                </div>
                <template v-else-if="riderActivity">
                    <div class="modal-heading">
                        <div>
                            <p class="admin-kicker">Rider operations</p>
                            <h2>{{ riderActivity.rider.name }} · Activity report</h2>
                            <p class="admin-muted">{{ riderActivity.rider.email }} · {{ riderActivity.total }} recorded events</p>
                        </div>
                        <button type="button" class="icon-button" aria-label="Close rider activity report" @click="riderActivity = null">×</button>
                    </div>
                    <p class="admin-muted">This report reflects activity retained by Pikit: profile submission, account administration, job assignments and status changes, rider-uploaded evidence, and payouts. Past rider availability toggles, app screen use, and continuous location are not tracked.</p>
                    <section class="detail-section">
                        <div v-if="riderActivity.data.length" class="audit-record-list">
                            <article v-for="event in riderActivity.data" :key="event.id" class="note-card">
                                <div class="detail-summary">
                                    <strong>{{ event.title }}</strong>
                                    <span v-if="event.reference" class="admin-badge">{{ event.reference }}</span>
                                </div>
                                <p v-if="event.description" class="admin-muted">{{ event.description }}</p>
                                <small class="admin-muted">{{ event.actor }} · {{ formatValue(event.occurred_at, { key: 'created_at' }) }}</small>
                            </article>
                        </div>
                        <div v-else class="empty-state"><strong>No recorded activity</strong><p class="admin-muted">There are no stored activity events for this rider yet.</p></div>
                        <button
                            v-if="riderActivity.current_page < riderActivity.last_page"
                            type="button"
                            class="admin-button"
                            :disabled="riderActivityLoading"
                            @click="loadMoreRiderActivity"
                        >{{ riderActivityLoading ? 'Loading…' : 'Load more activity' }}</button>
                    </section>
                </template>
            </section>
        </div>

        <div v-if="sensitiveRefund" class="admin-modal-backdrop" @click.self="closeSensitiveRefund">
            <section class="admin-modal admin-panel" role="dialog" aria-modal="true" aria-label="Refund bank details">
                <div class="modal-heading">
                    <div><p class="admin-kicker">Google Authenticator-protected financial data</p><h2>Refund bank details</h2></div>
                    <button type="button" class="icon-button" aria-label="Close bank details" @click="closeSensitiveRefund">×</button>
                </div>
                <div class="detail-grid">
                    <div><small>Bank</small><strong>{{ sensitiveRefund.bank_name }}</strong></div>
                    <div><small>Account name</small><strong>{{ sensitiveRefund.account_name }}</strong></div>
                    <div><small>Account number</small><strong>{{ sensitiveRefund.account_number }}</strong></div>
                    <div><small>Submitted</small><strong>{{ formatValue(sensitiveRefund.submitted_at, { key: 'submitted_at' }) }}</strong></div>
                </div>
                <p class="admin-muted">Access to these details is audited. Handle them only through approved refund procedures.</p>
            </section>
        </div>
    </div>
</template>

<style>
.admin-login-page { position: relative; display: flex; min-height: 100vh; flex-direction: column; overflow: hidden; background: var(--admin-bg); color: var(--admin-text); }
.login-glow { position: absolute; width: 42rem; height: 42rem; border-radius: 999px; filter: blur(110px); opacity: .14; pointer-events: none; }
.login-glow-one { top: -25rem; left: -10rem; background: #15c980; }
.login-glow-two { right: -25rem; bottom: -30rem; background: #197959; }
.login-header, .login-footer { position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; padding: 1.5rem clamp(1.25rem, 5vw, 5rem); }
.brand-lockup, .sidebar-brand { display: flex; align-items: center; gap: .75rem; color: var(--admin-text); text-decoration: none; }
.brand-lockup strong, .sidebar-brand strong { display: block; font-size: 1rem; letter-spacing: -.03em; }
.brand-lockup small, .sidebar-brand small { display: block; margin-top: .12rem; color: var(--admin-muted); font-size: .58rem; font-weight: 800; letter-spacing: .16em; }
.brand-mark { display: grid; width: 2.45rem; height: 2.45rem; place-items: center; border-radius: .8rem; background: var(--admin-primary); color: #08251a; font-size: 1.2rem; font-weight: 900; box-shadow: 0 5px 24px color-mix(in srgb, var(--admin-primary) 30%, transparent); }
:root[data-theme='light'] .brand-mark { color: white; }
.theme-toggle { background: var(--admin-surface); }
.login-content { position: relative; z-index: 1; display: grid; width: min(1120px, calc(100% - 2.5rem)); flex: 1; grid-template-columns: 1.05fr .8fr; align-items: center; gap: clamp(2.5rem, 8vw, 8rem); margin: 0 auto; padding: 2rem 0 5rem; }
.login-copy h1 { margin: 1rem 0; font-size: clamp(3rem, 5.2vw, 5rem); font-weight: 750; letter-spacing: -.075em; line-height: .98; }
.login-copy h1 span { color: var(--admin-primary); }
.login-description { max-width: 32rem; color: var(--admin-muted); font-size: 1.08rem; line-height: 1.75; }
.login-proof { display: flex; align-items: center; gap: .65rem; margin-top: 2rem; color: var(--admin-muted); font-size: .85rem; }
.proof-dot, .online-dot, .workspace-pulse { display: inline-block; width: .52rem; height: .52rem; border-radius: 50%; background: var(--admin-primary); box-shadow: 0 0 0 .25rem color-mix(in srgb, var(--admin-primary) 13%, transparent); }
.login-form { display: flex; flex-direction: column; gap: .9rem; padding: clamp(1.5rem, 3vw, 2.25rem); }
.login-form h2 { margin: .45rem 0 .3rem; font-size: 1.7rem; letter-spacing: -.045em; }
.login-form > div:first-child > p:last-child { margin: 0; font-size: .86rem; }
.field-label { display: block; margin: .3rem 0 -.48rem; color: var(--admin-muted); font-size: .78rem; font-weight: 650; }
.password-control { position: relative; width: 100%; }
.password-control .admin-input { padding-right: 4.25rem; }
.password-toggle { position: absolute; top: 50%; right: .5rem; transform: translateY(-50%); border: 0; border-radius: .35rem; background: transparent; color: var(--admin-primary); padding: .35rem; font: inherit; font-size: .75rem; font-weight: 700; cursor: pointer; }
.password-toggle-icon { display: grid; width: 2rem; height: 2rem; place-items: center; padding: .35rem; }
.password-toggle-icon svg { width: 1.15rem; height: 1.15rem; fill: none; stroke: currentColor; stroke-linecap: round; stroke-linejoin: round; stroke-width: 1.7; }
.password-toggle:focus-visible { outline: 2px solid var(--admin-primary); outline-offset: 2px; }
.remember-row { display: flex; align-items: center; gap: .55rem; margin: .15rem 0; color: var(--admin-muted); font-size: .82rem; }
.remember-row input, .admin-checkbox { accent-color: var(--admin-primary); }
.login-submit { width: 100%; min-height: 3rem; margin-top: .2rem; }
.demo-button { width: 100%; border: 0; background: transparent; color: var(--admin-muted); font-size: .8rem; text-decoration: underline; text-underline-offset: 3px; }
.login-footnote { margin: .4rem 0 0; color: var(--admin-muted); font-size: .72rem; line-height: 1.5; text-align: center; }
.login-error, .error-banner { display: flex; align-items: center; gap: .7rem; border: 1px solid color-mix(in srgb, var(--admin-danger) 35%, transparent); border-radius: .7rem; background: color-mix(in srgb, var(--admin-danger) 10%, transparent); color: var(--admin-danger); padding: .8rem; font-size: .83rem; }
.login-footer { color: var(--admin-muted); font-size: .72rem; }
.admin-layout { min-height: 100vh; }
.admin-sidebar { position: fixed; z-index: 30; inset: 0 auto 0 0; display: flex; width: 16.25rem; flex-direction: column; border-right: 1px solid var(--admin-border); padding: 1.15rem .85rem .9rem; }
.sidebar-brand { min-height: 3.2rem; padding: .25rem .4rem .8rem; }
.mobile-close, .mobile-menu { display: none; }
.workspace-chip { display: flex; align-items: center; gap: .6rem; margin: .25rem 0 1rem; border: 1px solid var(--admin-border); border-radius: .65rem; background: var(--admin-surface-raised); padding: .58rem .7rem; color: var(--admin-muted); font-size: .72rem; font-weight: 600; }
.workspace-pulse { width: .42rem; height: .42rem; box-shadow: none; }
.sidebar-nav { flex: 1; overflow-y: auto; padding-bottom: 1rem; }
.nav-group { margin: 0 0 .65rem; }
.nav-group-label { margin: .9rem 0 .4rem .7rem; color: var(--admin-primary-strong); font-size: .66rem; font-weight: 750; letter-spacing: .08em; text-transform: uppercase; }
.admin-nav-link { position: relative; min-height: 2.45rem; margin: .1rem 0; font-size: .82rem; font-weight: 580; }
.nav-icon { display: grid; width: 1.65rem; height: 1.65rem; flex: 0 0 auto; place-items: center; border: 1px solid var(--admin-border); border-radius: .48rem; background: var(--admin-surface-raised); color: var(--admin-muted); font-size: .9rem; }
.admin-nav-link-active .nav-icon { border-color: color-mix(in srgb, var(--admin-primary) 30%, var(--admin-border)); background: color-mix(in srgb, var(--admin-primary) 13%, var(--admin-surface)); color: var(--admin-primary); }
.nav-count { margin-left: auto; border-radius: 99px; background: color-mix(in srgb, var(--admin-warning) 16%, transparent); color: var(--admin-warning); padding: .1rem .42rem; font-size: .68rem; font-weight: 800; line-height: 1.25; }
.sidebar-bottom { padding-top: .65rem; }
.sidebar-account-row { display: flex; min-width: 0; align-items: center; gap: .45rem; border-top: 1px solid var(--admin-border); padding: .8rem .1rem .15rem; }
.sidebar-user { display: flex; min-width: 0; flex: 1; align-items: center; gap: .5rem; }
.user-avatar, .topbar-avatar { display: grid; width: 2.1rem; height: 2.1rem; flex: 0 0 auto; place-items: center; border: 1px solid var(--admin-border); border-radius: 50%; background: var(--admin-surface-raised); color: var(--admin-primary); font-size: .8rem; font-weight: 800; }
.user-label { min-width: 0; flex: 1; }
.user-label strong, .user-label small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.user-label strong { font-size: .74rem; }
.user-label small { margin-top: .2rem; color: var(--admin-muted); font-size: .65rem; }
.sidebar-logout-form { flex: 0 0 auto; margin: 0; }
.logout-button { min-height: 2.2rem; border: 1px solid var(--admin-border); border-radius: .6rem; background: var(--admin-surface-raised); color: var(--admin-muted); padding: .4rem .55rem; font-size: .7rem; white-space: nowrap; }
.logout-button:hover { border-color: color-mix(in srgb, var(--admin-danger) 35%, var(--admin-border)); color: var(--admin-danger); }
.admin-main { min-height: 100vh; margin-left: 16.25rem; }
.topbar { position: sticky; z-index: 20; top: 0; display: flex; min-height: 4.35rem; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--admin-border); background: color-mix(in srgb, var(--admin-bg) 88%, transparent); padding: .7rem clamp(1rem, 3vw, 2.7rem); backdrop-filter: blur(18px); }
.topbar-start, .topbar-actions, .breadcrumbs { display: flex; align-items: center; gap: .85rem; }
.breadcrumbs { color: var(--admin-muted); font-size: .8rem; }
.breadcrumbs strong { color: var(--admin-text); font-weight: 650; }
.crumb-divider { color: var(--admin-border); }
.topbar-actions { gap: 1rem; }
.live-status { display: flex; align-items: center; gap: .55rem; color: var(--admin-muted); font-size: .72rem; }
.online-dot { width: .45rem; height: .45rem; box-shadow: none; }
.icon-button { display: grid; width: 2.35rem; height: 2.35rem; place-items: center; border: 1px solid var(--admin-border); border-radius: .68rem; background: var(--admin-surface); color: var(--admin-muted); font-size: 1.05rem; }
.notification-bell-button { position: relative; }
.notification-bell-icon { width: 1.15rem; height: 1.15rem; }
.notification-count-badge { position: absolute; top: -.35rem; right: -.35rem; display: grid; min-width: 1.1rem; height: 1.1rem; place-items: center; border: 2px solid var(--admin-bg); border-radius: 999px; background: var(--admin-warning); color: var(--admin-bg); padding: 0 .22rem; font-size: .62rem; font-weight: 800; line-height: 1; }
.notification-count-badge-error { background: var(--admin-danger); color: #fff; }
.topbar-avatar { width: 1.95rem; height: 1.95rem; }
.page-content { max-width: 1500px; margin: 0 auto; padding: clamp(1.25rem, 3vw, 2.6rem); }
.page-stack { display: flex; flex-direction: column; gap: 1.2rem; }
.depot-editor-form { display: flex; flex-direction: column; gap: 1.2rem; }
.depot-editor-form > .page-heading-row { margin-bottom: 0; }
.depot-editor-layout { display: grid; grid-template-columns: minmax(0, .92fr) minmax(0, 1.08fr); align-items: start; gap: 1.2rem; }
.depot-editor-details { padding: 1.2rem; }
.depot-editor-field-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem .85rem; }
.depot-editor-field { display: flex; min-width: 0; flex-direction: column; gap: .45rem; }
.depot-editor-field-full { grid-column: 1 / -1; }
.depot-editor-field .field-label { margin: 0; }
.depot-editor-field .field-label i { color: var(--admin-danger); font-style: normal; }
.depot-editor-active { display: flex; align-items: center; gap: .6rem; margin-top: 1rem; color: var(--admin-muted); font-size: .8rem; }
.depot-editor-save-note { margin: 1rem 0 0; border-top: 1px solid var(--admin-border); padding-top: .8rem; color: var(--admin-muted); font-size: .74rem; line-height: 1.5; }
.depot-editor-map-warning { margin: .75rem 0 0; border-left: 2px solid var(--admin-warning); padding: .55rem .7rem; color: var(--admin-muted); font-size: .74rem; line-height: 1.5; }
.depot-map-coordinate-list { display: grid; gap: .45rem; margin-top: .8rem; }
.depot-map-coordinate-heading { margin: 0; color: var(--admin-muted); font-size: .73rem; font-weight: 700; }
.depot-map-coordinate-row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: .65rem; border: 1px solid var(--admin-border); border-radius: .6rem; background: var(--admin-surface-raised); padding: .65rem .75rem; }
.depot-map-coordinate-row strong { overflow: hidden; font-size: .74rem; text-overflow: ellipsis; white-space: nowrap; }
.depot-map-coordinate-row span { color: var(--admin-muted); font-size: .68rem; font-variant-numeric: tabular-nums; white-space: nowrap; }
.depot-editor-map .delivery-points-map { height: min(36rem, 72vh); min-height: 28rem; }
.page-heading-row { display: flex; align-items: center; justify-content: space-between; gap: 1.2rem; margin-bottom: .35rem; }
.page-heading-row h1 { margin: .35rem 0 .3rem; font-size: clamp(1.75rem, 3vw, 2.35rem); font-weight: 730; letter-spacing: -.06em; }
.page-heading-row p { margin: 0; }
.heading-buttons { display: flex; flex-wrap: wrap; gap: .55rem; }
.metrics-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .85rem; }
.metric-card { min-height: 9.5rem; padding: 1rem 1.1rem; }
.metric-top { display: flex; align-items: center; justify-content: space-between; }
.metric-icon { display: grid; width: 2.15rem; height: 2.15rem; place-items: center; border: 1px solid var(--admin-border); border-radius: .7rem; background: var(--admin-surface-raised); color: var(--admin-primary); font-size: .95rem; }
.metric-icon-1 { color: #64a7f5; }.metric-icon-2 { color: #c38df1; }.metric-icon-3 { color: var(--admin-warning); }
.metric-indicator { color: var(--admin-muted); font-size: .63rem; }
.metric-indicator-alert { color: var(--admin-warning); }
.metric-value { margin: .95rem 0 .2rem; font-size: 1.42rem; font-weight: 730; letter-spacing: -.04em; }
.metric-label { margin: 0; color: var(--admin-muted); font-size: .75rem; }
.metric-hint { margin: .3rem 0 0; color: var(--admin-muted); font-size: .65rem; }
.dashboard-grid { display: grid; grid-template-columns: 1.12fr .88fr; gap: .9rem; }
.status-panel, .attention-panel, .available-riders { padding: 1.2rem; }
.dashboard-activity-card { padding: 1.2rem; }
.dashboard-activity-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .85rem; }
.dashboard-activity-toolbar > p { margin: 0; font-size: .7rem; }
.dashboard-activity-search { display: flex; min-width: 0; flex: 1; gap: .45rem; }
.dashboard-activity-search .admin-input { min-width: 0; flex: 1; min-height: 2.4rem; }
.dashboard-activity-search .admin-button { min-height: 2.4rem; padding: .4rem .7rem; }
.dashboard-activity-error { justify-content: space-between; }
.dashboard-activity-loading { margin: .6rem 0; font-size: .78rem; }
.dashboard-activity-list { display: flex; flex-direction: column; }
.dashboard-activity-item { display: grid; grid-template-columns: .55rem minmax(0, 1fr) auto; align-items: start; gap: .75rem; border-top: 1px solid var(--admin-border); padding: .85rem 0; }
.dashboard-activity-marker { width: .5rem; height: .5rem; margin-top: .35rem; border-radius: 50%; background: var(--admin-primary); }
.dashboard-activity-marker-job_status { background: #64a7f5; }
.dashboard-activity-info { min-width: 0; }
.dashboard-activity-title { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
.dashboard-activity-title strong { font-size: .78rem; text-transform: capitalize; }
.dashboard-activity-info > p { margin: .3rem 0 .18rem; font-size: .74rem; }
.dashboard-activity-info > small { font-size: .67rem; }
.dashboard-activity-time { color: var(--admin-muted); font-size: .68rem; white-space: nowrap; }
.dashboard-activity-pagination { display: flex; align-items: center; justify-content: space-between; gap: .75rem; border-top: 1px solid var(--admin-border); padding-top: .8rem; }
.dashboard-activity-pagination > div { display: flex; gap: .45rem; }
.dashboard-activity-pagination .admin-button { min-height: 2.1rem; padding: .35rem .65rem; font-size: .72rem; }
.section-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
.section-heading h2 { margin: 0; font-size: 1rem; font-weight: 700; letter-spacing: -.02em; }
.section-heading p { margin: .3rem 0 0; font-size: .73rem; }
.text-link, .table-link { border: 0; background: transparent; color: var(--admin-primary); font-size: .75rem; font-weight: 700; }
.status-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .5rem; }
.status-cell { display: flex; min-height: 4.45rem; flex-direction: column; justify-content: center; border: 1px solid var(--admin-border); border-radius: .7rem; padding: .65rem; }
.status-count { font-size: 1.18rem; font-weight: 730; }
.status-cell .admin-muted { margin-top: .16rem; font-size: .66rem; text-transform: capitalize; }
.attention-list { display: flex; flex-direction: column; }
.attention-item { display: flex; min-width: 0; align-items: center; gap: .7rem; border: 0; border-top: 1px solid var(--admin-border); background: transparent; padding: .73rem 0; color: var(--admin-text); text-align: left; }
.attention-item:hover .attention-arrow { color: var(--admin-primary); transform: translateX(3px); }
.attention-mark { width: .48rem; height: .48rem; flex: 0 0 auto; border-radius: 50%; background: var(--admin-warning); }
.attention-mark.admin-badge-danger { background: var(--admin-danger); }
.attention-info { min-width: 0; flex: 1; }
.attention-info strong, .attention-info small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.attention-info strong { font-size: .78rem; }
.attention-info small { margin-top: .18rem; color: var(--admin-muted); font-size: .65rem; }
.attention-arrow { color: var(--admin-muted); transition: transform 140ms ease; }
.admin-badge { text-transform: capitalize; }
.empty-state { display: flex; min-height: 16rem; flex-direction: column; align-items: center; justify-content: center; padding: 2rem; text-align: center; }
.empty-state strong { margin-top: .6rem; }
.empty-state p { max-width: 25rem; margin: .35rem 0 0; font-size: .8rem; }
.compact-empty { min-height: 12rem; }
.empty-icon { display: grid; width: 2.4rem; height: 2.4rem; place-items: center; border: 1px solid var(--admin-border); border-radius: 50%; color: var(--admin-primary); font-size: 1.1rem; }
.table-toolbar { display: flex; align-items: center; gap: .6rem; }
.search-wrap { position: relative; display: flex; flex: 1; align-items: center; }
.search-wrap > span { position: absolute; left: .8rem; color: var(--admin-muted); font-size: 1.2rem; }
.search-wrap .admin-input { padding-left: 2.2rem; }
.filter-select { width: auto; min-width: 9rem; }
.result-count { margin-left: auto; color: var(--admin-muted); font-size: .74rem; white-space: nowrap; }
.table-card { overflow: hidden; }
.table-heading { margin: 0; padding: 1.15rem 1.2rem .8rem; }
.admin-table { font-size: .78rem; }
.admin-table td { color: var(--admin-text); }
.money-cell { font-weight: 650; white-space: nowrap; }
.actions-heading { min-width: 8rem; }
.actions-cell { display: flex; min-width: 8rem; flex-wrap: wrap; gap: .25rem; }
.row-action, .table-action { border: 1px solid var(--admin-border); border-radius: .5rem; background: var(--admin-surface-raised); color: var(--admin-muted); padding: .34rem .5rem; font-size: .68rem; white-space: nowrap; }
.row-action:hover, .table-action:hover { border-color: var(--admin-primary); color: var(--admin-primary); }
.row-action:disabled { cursor: not-allowed; opacity: .65; }
.row-action-primary { border-color: color-mix(in srgb, var(--admin-primary) 30%, transparent); color: var(--admin-primary); }
.row-action-danger { color: var(--admin-danger); }
.empty-cell { height: 9rem; color: var(--admin-muted) !important; text-align: center; }
.error-banner { justify-content: space-between; margin-bottom: 1rem; }
.error-banner button { border: 0; background: transparent; color: inherit; font-size: .75rem; font-weight: 700; }
.available-riders { margin-top: .2rem; }
.rider-chip-list { display: flex; flex-wrap: wrap; gap: .55rem; }
.rider-chip { display: flex; align-items: center; gap: .65rem; border: 1px solid var(--admin-border); border-radius: .65rem; padding: .55rem .7rem; }
.rider-chip strong { font-size: .78rem; }
.rider-chip small { color: var(--admin-muted); font-size: .67rem; text-transform: capitalize; }
.rider-overview-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
.rider-overview-card { display: grid; gap: .3rem; padding: .9rem 1rem; }
.rider-overview-card > span,
.rider-overview-card > small { color: var(--admin-muted); font-size: .68rem; }
.rider-overview-card > strong { font-size: 1.35rem; font-variant-numeric: tabular-nums; }
.rider-overview-note { margin: -.35rem 0 0; color: var(--admin-muted); font-size: .66rem; }
.riders-toolbar { display: flex; align-items: center; gap: .65rem; padding: .8rem; }
.riders-toolbar .search-wrap { min-width: 12rem; }
.rider-management-list { display: grid; gap: .75rem; }
.rider-management-card { min-width: 0; padding: 1rem 1.1rem; }
.rider-card-heading { display: flex; min-width: 0; align-items: center; gap: .8rem; }
.rider-avatar { display: grid; width: 2.8rem; height: 2.8rem; flex: 0 0 auto; place-items: center; border: 1px solid color-mix(in srgb, var(--admin-primary) 26%, var(--admin-border)); border-radius: .8rem; background: color-mix(in srgb, var(--admin-primary) 9%, var(--admin-surface-raised)); color: var(--admin-primary); font-size: .95rem; font-weight: 750; }
.rider-card-identity { min-width: 0; flex: 1; }
.rider-card-identity h2 { overflow: hidden; margin: 0; font-size: .9rem; text-overflow: ellipsis; white-space: nowrap; }
.rider-card-identity p { display: flex; flex-wrap: wrap; gap: .2rem .85rem; margin: .22rem 0 .45rem; color: var(--admin-muted); font-size: .7rem; }
.rider-card-identity p span { overflow-wrap: anywhere; }
.rider-card-identity .admin-badge { font-size: .62rem; }
.rider-card-state { display: flex; flex: 0 0 auto; flex-wrap: wrap; justify-content: flex-end; gap: .4rem; }
.rider-operational-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .65rem; margin: .9rem 0; border-top: 1px solid var(--admin-border); border-bottom: 1px solid var(--admin-border); padding: .75rem 0; }
.rider-operational-summary > div,
.rider-profile-grid > div { display: grid; min-width: 0; gap: .24rem; }
.rider-operational-summary span,
.rider-profile-grid span { color: var(--admin-muted); font-size: .64rem; }
.rider-operational-summary strong,
.rider-profile-grid strong { overflow-wrap: anywhere; font-size: .75rem; font-weight: 650; }
.rider-profile-details { border-bottom: 1px solid var(--admin-border); padding: 0 0 .75rem; }
.rider-profile-details summary { width: fit-content; cursor: pointer; color: var(--admin-primary); font-size: .7rem; font-weight: 650; }
.rider-profile-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .7rem; margin-top: .75rem; }
.rider-profile-grid .table-action { width: fit-content; }
.rider-management-actions { display: flex; flex-wrap: wrap; gap: .4rem; padding-top: .75rem; }
.riders-empty-state { padding: 1.5rem; }
.admin-modal-backdrop { position: fixed; z-index: 60; inset: 0; display: flex; align-items: center; justify-content: center; padding: 1rem; }
.admin-modal { width: min(34rem, 100%); max-height: min(90vh, 55rem); overflow-y: auto; padding: 1.25rem; }
.admin-totp-prompt-backdrop { z-index: 90; background: rgb(2 8 5 / 76%); backdrop-filter: blur(5px); }
.admin-totp-prompt { width: min(27rem, 100%); padding: clamp(1.25rem, 4vw, 1.8rem); }
.admin-totp-prompt form { display: grid; }
.admin-totp-prompt-heading { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 1rem; }
.admin-totp-prompt > form > .admin-kicker { margin: 0; }
.admin-totp-prompt h2 { margin: .35rem 0 .45rem; font-size: 1.45rem; letter-spacing: -.04em; }
.admin-totp-prompt > form > .admin-muted { margin: 0; font-size: .82rem; line-height: 1.55; }
.admin-totp-prompt .modal-field { margin: 1.15rem 0 .45rem; }
.admin-totp-digit-row { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .55rem; margin-top: .5rem; }
.admin-totp-digit { width: 100%; min-width: 0; max-height: 3.5rem; aspect-ratio: 1; border: 1px solid var(--admin-border); border-radius: .75rem; background: var(--admin-surface-raised); color: var(--admin-text); text-align: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.35rem; font-weight: 750; transition: border-color .16s ease, background .16s ease, color .16s ease, box-shadow .16s ease; }
.admin-totp-digit:focus-visible { border-color: var(--admin-primary); outline: 2px solid color-mix(in srgb, var(--admin-primary) 38%, transparent); outline-offset: 2px; }
.admin-totp-digit-row[data-state="verified"] .admin-totp-digit { border-color: var(--admin-primary); background: color-mix(in srgb, var(--admin-primary) 15%, var(--admin-surface-raised)); color: var(--admin-primary); }
.admin-totp-digit-row[data-state="invalid"] .admin-totp-digit { border-color: var(--admin-danger); background: color-mix(in srgb, var(--admin-danger) 10%, var(--admin-surface-raised)); color: var(--admin-danger); }
.admin-totp-digit:disabled { opacity: .9; }
.admin-totp-prompt-error { margin: .4rem 0; border: 1px solid color-mix(in srgb, var(--admin-danger) 38%, var(--admin-border)); border-radius: .65rem; background: color-mix(in srgb, var(--admin-danger) 8%, var(--admin-surface)); color: var(--admin-danger); padding: .65rem .75rem; font-size: .76rem; line-height: 1.45; }
.admin-totp-prompt-help { margin: .6rem 0 0; color: var(--admin-muted); font-size: .72rem; line-height: 1.5; }
.admin-totp-prompt-actions { display: flex; justify-content: flex-end; gap: .6rem; margin-top: 1.3rem; }
.modal-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.15rem; }
.modal-heading h2 { margin: .3rem 0 0; font-size: 1.3rem; letter-spacing: -.04em; }
.customer-identity { display: flex; min-width: 0; align-items: center; gap: .85rem; }
.customer-avatar { position: relative; display: grid; width: 3.25rem; height: 3.25rem; flex: 0 0 auto; place-items: center; overflow: hidden; border: 1px solid var(--admin-border); border-radius: 50%; background: var(--admin-surface); color: var(--admin-primary); font-size: 1.1rem; font-weight: 750; }
.customer-avatar img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.modal-field { display: flex; flex-direction: column; gap: .45rem; margin: .9rem 0; }
.modal-field .field-label { margin: 0; }
.modal-field .field-label i { color: var(--admin-danger); font-style: normal; }
.admin-checkbox { width: 1.1rem; height: 1.1rem; }
.textarea-input { min-height: 5.5rem; resize: vertical; }
.modal-warning { border-left: 2px solid var(--admin-warning); color: var(--admin-muted); padding: .5rem .7rem; font-size: .75rem; }
.modal-actions { display: flex; justify-content: flex-end; gap: .55rem; margin-top: 1.2rem; }
.detail-drawer { position: absolute; inset: 0 0 0 auto; width: min(38rem, 100%); height: 100%; overflow-y: auto; border-radius: 1rem 0 0 1rem; padding: 1.3rem; }
.detail-summary { display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--admin-border); padding: .25rem 0 1rem; }
.detail-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: .8rem; padding: 1rem 0; }
.detail-grid > div { display: flex; flex-direction: column; gap: .25rem; }
.detail-grid small, .note-card small { color: var(--admin-muted); font-size: .69rem; }
.detail-grid strong { font-size: .82rem; }
.detail-section { border-top: 1px solid var(--admin-border); padding: 1rem 0; }
.detail-section h3 { margin: 0 0 .65rem; font-size: .85rem; }
.detail-line { display: flex; justify-content: space-between; gap: 1rem; padding: .45rem 0; font-size: .76rem; }
.timeline-entry { display: flex; gap: .7rem; padding: .45rem 0; }
.timeline-dot { width: .5rem; height: .5rem; flex: 0 0 auto; margin-top: .25rem; border-radius: 50%; background: var(--admin-primary); }
.timeline-entry strong { font-size: .76rem; text-transform: capitalize; }
.timeline-entry p { margin: .16rem 0; color: var(--admin-muted); font-size: .68rem; }
.evidence-list { display: flex; flex-wrap: wrap; gap: .5rem; }
.note-card { margin: .45rem 0; border: 1px solid var(--admin-border); border-radius: .65rem; padding: .7rem; }
.note-card p { margin: 0 0 .4rem; font-size: .78rem; white-space: pre-wrap; }
.audit-record-list { display: grid; gap: .5rem; }
.audit-record-list > .note-card { margin: 0; }
.audit-record-list details > summary { cursor: pointer; font-size: .78rem; }
.customer-job-audit > summary { display: flex; flex-wrap: wrap; align-items: center; gap: .55rem; }
.audit-subsection { margin-top: .8rem; border-top: 1px solid var(--admin-border); padding-top: .7rem; }
.audit-subsection h4 { margin: 0 0 .4rem; font-size: .75rem; }
.audit-line { display: flex; flex-direction: column; gap: .2rem; margin: .35rem 0; color: var(--admin-muted); font-size: .72rem; white-space: pre-wrap; }
.audit-line strong { color: var(--admin-text); }
.audit-json { max-height: 15rem; overflow: auto; margin: .55rem 0; border-radius: .5rem; background: var(--admin-surface-raised); padding: .6rem; font-size: .68rem; white-space: pre-wrap; overflow-wrap: anywhere; }
.admin-security-layout { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(17rem, .8fr); align-items: start; gap: 1rem; }
.admin-security-card,
.admin-security-info { min-width: 0; padding: clamp(1rem, 2vw, 1.5rem); }
.admin-security-card-heading { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 1rem; border-bottom: 1px solid var(--admin-border); }
.admin-security-title { display: flex; align-items: center; gap: .85rem; }
.admin-security-title h2,
.admin-security-info h2 { margin: .2rem 0 0; font-size: 1.08rem; font-weight: 720; letter-spacing: -.025em; }
.admin-security-title .admin-kicker,
.admin-security-info .admin-kicker { margin: 0; }
.admin-security-icon { display: grid; width: 2.8rem; height: 2.8rem; flex: 0 0 auto; place-items: center; border: 1px solid color-mix(in srgb, var(--admin-primary) 32%, var(--admin-border)); border-radius: .85rem; background: color-mix(in srgb, var(--admin-primary) 11%, var(--admin-surface)); color: var(--admin-primary); font-size: 1.35rem; }
.admin-security-card-heading .admin-badge { display: inline-flex; align-items: center; gap: .4rem; }
.admin-security-status-dot { width: .42rem; height: .42rem; border-radius: 50%; background: currentColor; }
.admin-security-description { max-width: 42rem; margin: 1rem 0; color: var(--admin-muted); font-size: .86rem; line-height: 1.6; }
.admin-security-account { display: flex; flex-wrap: wrap; align-items: baseline; gap: .35rem .55rem; margin: -.25rem 0 1rem; color: var(--admin-muted); font-size: .78rem; }
.admin-security-account strong { color: var(--admin-text); overflow-wrap: anywhere; }
.admin-security-active-state { display: flex; align-items: flex-start; gap: .7rem; margin: 1rem 0; border: 1px solid color-mix(in srgb, var(--admin-primary) 27%, var(--admin-border)); border-radius: .8rem; background: color-mix(in srgb, var(--admin-primary) 7%, var(--admin-surface)); padding: .85rem .95rem; }
.admin-security-active-state > span { display: grid; width: 1.4rem; height: 1.4rem; flex: 0 0 auto; place-items: center; border-radius: 50%; background: var(--admin-primary); color: var(--admin-bg); font-size: .8rem; font-weight: 800; }
.admin-security-active-state p { margin: 0; color: var(--admin-muted); font-size: .8rem; line-height: 1.55; }
.admin-security-active-state strong { color: var(--admin-text); }
.admin-security-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-top: 1rem; }
.admin-security-form { display: grid; gap: .85rem; margin-top: 1rem; }
.admin-security-form .modal-field { margin: 0; }
.admin-field-error { margin: .4rem 0 0; color: var(--admin-danger); font-size: .75rem; line-height: 1.45; }
.admin-input-invalid { border-color: var(--admin-danger) !important; }
.admin-security-confirm { display: flex; align-items: flex-start; gap: .55rem; color: var(--admin-muted); font-size: .78rem; line-height: 1.5; }
.admin-security-confirm input { margin-top: .18rem; accent-color: var(--admin-primary); }
.admin-security-warning { border: 1px solid color-mix(in srgb, var(--admin-warning) 32%, var(--admin-border)); border-radius: .75rem; background: color-mix(in srgb, var(--admin-warning) 7%, var(--admin-surface)); padding: .8rem .9rem; }
.admin-security-warning strong { font-size: .82rem; }
.admin-security-warning p { margin: .3rem 0 0; color: var(--admin-muted); font-size: .76rem; line-height: 1.5; }
.admin-security-info > p:not(.admin-kicker) { margin: .65rem 0 0; font-size: .8rem; line-height: 1.6; }
.admin-security-use-list { display: grid; gap: .9rem; margin: 1.2rem 0; padding: 0; list-style: none; }
.admin-security-use-list li { display: flex; align-items: flex-start; gap: .7rem; }
.admin-security-use-list li > span { display: grid; width: 1.75rem; height: 1.75rem; flex: 0 0 auto; place-items: center; border-radius: .55rem; background: var(--admin-surface-raised); color: var(--admin-primary); font-size: .65rem; font-weight: 750; }
.admin-security-use-list li div { display: grid; gap: .2rem; }
.admin-security-use-list strong { font-size: .76rem; }
.admin-security-use-list small { color: var(--admin-muted); font-size: .7rem; line-height: 1.45; }
.admin-security-tip { border-top: 1px solid var(--admin-border); padding-top: .9rem; }
.admin-security-tip strong { font-size: .75rem; }
.admin-security-tip p { margin: .35rem 0 0; color: var(--admin-muted); font-size: .72rem; line-height: 1.55; }
.admin-totp-enrollment { display: grid; justify-items: start; gap: .85rem; margin-top: 1.25rem; border-top: 1px solid var(--admin-border); padding-top: 1.2rem; }
.admin-totp-enrollment h3 { margin: .25rem 0; font-size: 1rem; }
.admin-security-enrollment-account { margin: .45rem 0 0; color: var(--admin-muted); font-size: .76rem; line-height: 1.5; }
.admin-security-enrollment-account strong { color: var(--admin-text); overflow-wrap: anywhere; }
.admin-totp-enrollment > div:first-child > p:last-child { margin: .35rem 0; font-size: .78rem; line-height: 1.55; }
.admin-totp-enrollment img { width: min(100%, 12rem); aspect-ratio: 1; border: 1px solid var(--admin-border); border-radius: .8rem; background: white; padding: .45rem; }
.admin-totp-enrollment details { width: 100%; color: var(--admin-muted); font-size: .76rem; }
.admin-totp-enrollment summary { width: fit-content; cursor: pointer; color: var(--admin-primary); }
.admin-totp-enrollment details p { overflow-wrap: anywhere; }
.admin-totp-enrollment code { border-radius: .3rem; background: var(--admin-surface-raised); padding: .15rem .3rem; }
.admin-security-note { margin: .8rem 0 0; font-size: .75rem; }
.kyc-queue-tools { padding: 1rem 1.1rem; }
.kyc-queue-tools-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; }
.kyc-queue-tools-heading h2 { margin: 0; font-size: .95rem; }
.kyc-queue-tools-heading p { margin: .25rem 0 0; font-size: .74rem; }
.kyc-security-label { display: inline-flex; flex: 0 0 auto; align-items: center; gap: .5rem; border: 1px solid color-mix(in srgb, var(--admin-primary) 24%, var(--admin-border)); border-radius: 999px; background: color-mix(in srgb, var(--admin-primary) 8%, var(--admin-surface)); padding: .38rem .62rem; color: var(--admin-primary-strong); font-size: .68rem; font-weight: 700; }
.kyc-queue-filters { display: grid; grid-template-columns: minmax(0, 1fr) minmax(10rem, 12rem) auto; align-items: center; gap: .7rem; margin-top: .9rem; }
.kyc-queue-filters .result-count { margin-left: 0; }
.kyc-status-dropdown { position: relative; min-width: 0; }
.kyc-status-trigger { display: flex; width: 100%; min-height: 2.8rem; align-items: center; justify-content: space-between; gap: .7rem; padding: .65rem .8rem; text-align: left; }
.kyc-status-trigger:hover { border-color: color-mix(in srgb, var(--admin-primary) 55%, var(--admin-border)); }
.kyc-status-trigger:focus-visible { outline: 2px solid var(--admin-primary); outline-offset: 2px; }
.kyc-status-chevron { color: var(--admin-muted); font-size: 1.15rem; line-height: 1; transition: transform 140ms ease; }
.kyc-status-chevron-open { transform: rotate(180deg); }
.kyc-status-menu { position: absolute; z-index: 50; top: calc(100% + .45rem); right: 0; width: min(19rem, calc(100vw - 2rem)); max-height: min(24rem, 65vh); overflow-y: auto; border: 1px solid var(--admin-border); border-radius: .85rem; background: var(--admin-surface); padding: .45rem; box-shadow: var(--admin-shadow); }
.kyc-status-menu-heading { display: flex; align-items: center; justify-content: space-between; gap: .75rem; border-bottom: 1px solid var(--admin-border); padding: .55rem .65rem .7rem; }
.kyc-status-menu-heading strong { font-size: .73rem; }
.kyc-status-menu-heading span { color: var(--admin-muted); font-size: .62rem; }
.kyc-status-options { display: grid; gap: .25rem; padding-top: .35rem; }
.kyc-status-option { display: grid; width: 100%; grid-template-columns: minmax(0, 1fr) auto 1rem; align-items: center; gap: .55rem; border: 1px solid transparent; border-radius: .6rem; background: transparent; padding: .62rem .65rem; color: var(--admin-text); text-align: left; text-transform: capitalize; }
.kyc-status-option:hover, .kyc-status-option:focus-visible { border-color: var(--admin-border); background: var(--admin-surface-raised); outline: none; }
.kyc-status-option-selected { border-color: color-mix(in srgb, var(--admin-primary) 28%, var(--admin-border)); background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface-raised)); color: var(--admin-primary-strong); }
.kyc-status-option-count { border-radius: 999px; background: var(--admin-surface-raised); padding: .15rem .45rem; color: var(--admin-muted); font-size: .67rem; font-variant-numeric: tabular-nums; }
.kyc-status-option-check { color: var(--admin-primary); font-size: .85rem; font-weight: 800; text-align: center; }
.kyc-review-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .9rem; }
.kyc-submission-card { min-width: 0; padding: 1rem 1.1rem; }
.kyc-submission-heading { display: flex; min-width: 0; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.kyc-customer { display: flex; min-width: 0; align-items: center; gap: .7rem; }
.kyc-customer-avatar { display: grid; width: 2.5rem; height: 2.5rem; flex: 0 0 auto; place-items: center; border: 1px solid color-mix(in srgb, var(--admin-primary) 26%, var(--admin-border)); border-radius: .75rem; background: color-mix(in srgb, var(--admin-primary) 9%, var(--admin-surface-raised)); color: var(--admin-primary-strong); font-size: .9rem; font-weight: 750; }
.kyc-customer-copy { min-width: 0; }
.kyc-customer-copy h2 { overflow: hidden; margin: 0; font-size: .9rem; text-overflow: ellipsis; white-space: nowrap; }
.kyc-customer-copy p { overflow: hidden; margin: .2rem 0 0; color: var(--admin-muted); font-size: .71rem; text-overflow: ellipsis; white-space: nowrap; }
.kyc-submission-details { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .65rem; margin: 1rem 0; border-top: 1px solid var(--admin-border); border-bottom: 1px solid var(--admin-border); padding: .8rem 0; }
.kyc-submission-details div { min-width: 0; }
.kyc-submission-details dt { color: var(--admin-muted); font-size: .64rem; }
.kyc-submission-details dd { overflow-wrap: anywhere; margin: .25rem 0 0; font-size: .74rem; font-weight: 650; }
.kyc-submission-footer { display: flex; align-items: center; justify-content: space-between; gap: .65rem; }
.kyc-submission-footer > span { font-size: .68rem; }
.kyc-submission-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; }
.kyc-submission-actions .admin-button { flex: 0 0 auto; }
.kyc-queue-empty { padding: 1.5rem; }
.kyc-review-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .85rem; padding: 1rem; }
.kyc-review-summary-item { display: flex; min-width: 0; flex-direction: column; align-items: flex-start; gap: .35rem; padding: .2rem .35rem; }
.kyc-review-summary-item > span:first-child { color: var(--admin-muted); font-size: .68rem; }
.kyc-review-summary-item strong { overflow-wrap: anywhere; font-size: .82rem; }
.kyc-review-layout { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(20rem, .85fr); align-items: start; gap: 1rem; }
.kyc-review-card { min-width: 0; padding: 1.1rem; }
.kyc-review-card h2 { margin: 0 0 .75rem; font-size: 1rem; }
.kyc-review-side-column { display: grid; min-width: 0; gap: 1rem; }
.kyc-review-loading { display: grid; min-height: 28rem; align-content: start; gap: .8rem; padding: 1.2rem; }
.kyc-document-viewport { display: grid; width: 100%; height: max(14rem, min(70dvh, calc(100dvh - 18rem))); place-items: center; overflow: hidden; border: 1px solid var(--admin-border); border-radius: .8rem; background: var(--admin-surface-raised); }
.kyc-document-image { display: block; width: 100%; height: 100%; object-fit: contain; object-position: center; }
.kyc-document-preview { display: block; width: 100%; height: 100%; border: 0; background: var(--admin-surface-raised); }
.mobile-scrim { display: none; }

@media (max-width: 1100px) {
    .metrics-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dashboard-grid { grid-template-columns: 1fr; }
    .rider-overview-grid,
    .rider-operational-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kyc-review-list { grid-template-columns: 1fr; }
    .depot-editor-layout { grid-template-columns: 1fr; }
    .kyc-review-layout { grid-template-columns: 1fr; }
    .admin-security-layout { grid-template-columns: 1fr; }
}
@media (max-width: 767px) {
    .admin-sidebar { display: none; }
    .admin-sidebar.sidebar-mobile-open { z-index: 40; display: flex; }
    .mobile-scrim { position: fixed; z-index: 35; inset: 0; display: block; background: rgb(0 0 0 / 55%); }
    .mobile-close { display: block; margin-left: auto; border: 0; background: transparent; color: var(--admin-muted); font-size: 1.4rem; }
    .admin-main { margin-left: 0; }
    .mobile-menu { display: inline-flex; min-height: 2.2rem; padding: .35rem .55rem; }
    .topbar { min-height: 3.8rem; padding: .6rem .8rem; }
    .topbar-actions { gap: .5rem; }
    .live-status { display: none; }
    .page-content { padding: 1.1rem .8rem 2rem; }
    .page-heading-row { align-items: flex-start; flex-direction: column; }
    .heading-buttons { width: 100%; }
    .riders-toolbar { flex-wrap: wrap; }
    .riders-toolbar .search-wrap { flex: 1 1 100%; }
    .riders-toolbar .filter-select { flex: 1; min-width: 0; }
    .riders-toolbar .result-count { margin-left: 0; }
    .rider-card-heading { align-items: flex-start; flex-wrap: wrap; }
    .rider-card-identity { flex-basis: calc(100% - 3.6rem); }
    .rider-card-state { width: 100%; justify-content: flex-start; margin-left: 3.6rem; }
    .rider-profile-grid { grid-template-columns: 1fr; }
    .rider-management-actions .row-action { flex: 1 1 auto; }
    .admin-security-card,
    .admin-security-info { padding: 1rem; }
    .admin-security-card-heading { align-items: flex-start; }
    .admin-security-actions { align-items: stretch; }
    .admin-security-actions .admin-button { flex: 1 1 100%; }
    .depot-editor-field-grid { grid-template-columns: 1fr; }
    .depot-editor-field-full { grid-column: auto; }
    .depot-editor-form .heading-buttons .admin-button { flex: 1; }
    .depot-editor-map .delivery-points-map { height: 24rem; min-height: 24rem; }
    .depot-map-coordinate-row { grid-template-columns: 1fr 1fr; gap: .35rem .55rem; }
    .depot-map-coordinate-row strong { grid-column: 1 / -1; }
    .metrics-grid { gap: .55rem; }
    .metric-card { min-height: 8.3rem; padding: .75rem; }
    .metric-value { font-size: 1.15rem; }
    .metric-label { font-size: .69rem; }
    .dashboard-activity-toolbar { align-items: stretch; flex-direction: column; }
    .dashboard-activity-search { flex-wrap: wrap; }
    .dashboard-activity-search .admin-input { flex-basis: 100%; }
    .dashboard-activity-item { grid-template-columns: .55rem minmax(0, 1fr); }
    .dashboard-activity-time { grid-column: 2; white-space: normal; }
    .kyc-queue-tools-heading { flex-direction: column; }
    .kyc-queue-filters { grid-template-columns: 1fr; }
    .kyc-queue-filters .result-count { justify-self: start; }
    .kyc-submission-details { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kyc-submission-footer { align-items: stretch; flex-direction: column; }
    .kyc-submission-actions { flex-direction: column; }
    .kyc-submission-actions .admin-button { width: 100%; }
    .status-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kyc-review-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .kyc-document-viewport { height: max(14rem, min(65dvh, calc(100dvh - 15rem))); }
    .table-toolbar { align-items: stretch; flex-wrap: wrap; }
    .search-wrap { flex: 1 1 100%; }
    .filter-select { flex: 1; min-width: 0; }
    .result-count { align-self: center; }
    .admin-table { min-width: 42rem; }
    .login-content { width: min(35rem, calc(100% - 2rem)); grid-template-columns: 1fr; gap: 1.8rem; padding: 1.2rem 0 2.5rem; }
    .login-copy h1 { font-size: 3rem; }
    .login-description { font-size: .92rem; }
    .login-header, .login-footer { padding: 1rem; }
    .login-footer span:last-child { display: none; }
    .detail-drawer { border-radius: 0; }
}
</style>
