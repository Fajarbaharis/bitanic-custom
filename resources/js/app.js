import './bootstrap';
import * as Turbo from '@hotwired/turbo';
import Alpine from 'alpinejs';
import ApexCharts from 'apexcharts';
import { createIcons, icons } from 'lucide';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';
import QRCode from 'qrcode';
import jsQR from 'jsqr';

window.Turbo = Turbo;
window.Alpine = Alpine;
window.ApexCharts = ApexCharts;
window.createIcons = createIcons;
window.lucideIcons = icons;
window.L = L;
window.flatpickr = flatpickr;
window.flatpickrIdLocale = Indonesian;
window.QRCode = QRCode;
window.jsQR = jsQR;

// Render Lucide icons helper
function refreshIcons() {
    createIcons({ icons });
}

// In-place table pagination navigation helper (Turbo Frame + Turbo Drive + fallback)
const PAGINATION_SCROLL_STORAGE_KEY = 'bitanic_pagination_scroll_target';
let pendingPaginationFrameId = null;

function getPaginationScrollOffset() {
    return window.innerWidth < 1024 ? 72 : 16;
}

function findPaginationContainer(element) {
    if (!element) return null;
    return element.closest('turbo-frame')
        || element.closest('[data-pagination-target], .bg-white.rounded-xl, .bg-white.rounded-2xl, table');
}

function scrollToTableTop(target, { instant = false, force = false } = {}) {
    if (!target) return;
    const offset = getPaginationScrollOffset();
    const rect = target.getBoundingClientRect();

    // Smart scroll: jika bagian atas tabel masih terlihat di layar, diam di tempat
    if (!force && rect.top >= offset) {
        return;
    }

    const top = Math.max(0, window.scrollY + rect.top - offset);
    window.scrollTo({ top, behavior: instant ? 'instant' : 'smooth' });
}

function markPaginationScrollTarget(element) {
    if (!element) return;
    const frame = element.closest('turbo-frame');
    pendingPaginationFrameId = frame && frame.id ? frame.id : null;

    const container = findPaginationContainer(element);
    const offset = getPaginationScrollOffset();
    const wasTopAboveViewport = container ? container.getBoundingClientRect().top < offset : false;

    const nav = element.closest('nav[aria-label="Navigasi Halaman"]');
    const allNavs = Array.from(document.querySelectorAll('nav[aria-label="Navigasi Halaman"]'));
    const navIndex = nav ? allNavs.indexOf(nav) : -1;

    try {
        sessionStorage.setItem(PAGINATION_SCROLL_STORAGE_KEY, JSON.stringify({
            frameId: pendingPaginationFrameId,
            navIndex,
            path: window.location.pathname,
            prevScrollY: window.scrollY,
            wasTopAboveViewport,
        }));
    } catch {
        // Ignore storage errors (e.g. private browsing restrictions)
    }
}

function consumePendingPaginationScroll() {
    let raw = null;
    try {
        raw = sessionStorage.getItem(PAGINATION_SCROLL_STORAGE_KEY);
        if (raw) sessionStorage.removeItem(PAGINATION_SCROLL_STORAGE_KEY);
    } catch {
        return;
    }
    if (!raw) return;

    try {
        const data = JSON.parse(raw);
        if (!data || data.path !== window.location.pathname) return;

        // Jika atas tabel sebelumnya masih terlihat, pertahankan posisi scroll tanpa lompat ke atas halaman
        if (!data.wasTopAboveViewport && typeof data.prevScrollY === 'number') {
            window.scrollTo({ top: data.prevScrollY, behavior: 'instant' });
            return;
        }

        let target = data.frameId ? document.getElementById(data.frameId) : null;
        if (!target && typeof data.navIndex === 'number' && data.navIndex >= 0) {
            const navs = document.querySelectorAll('nav[aria-label="Navigasi Halaman"]');
            target = findPaginationContainer(navs[data.navIndex]);
        }

        if (target) {
            scrollToTableTop(target, { instant: true, force: true });
        }
    } catch {
        // Ignore malformed storage payload
    }
}

document.addEventListener('click', (event) => {
    const link = event.target?.closest?.('nav[aria-label="Navigasi Halaman"] a');
    if (link) {
        markPaginationScrollTarget(link);
    }
});

document.addEventListener('turbo:frame-load', (event) => {
    const frameId = event.target?.id;
    if (pendingPaginationFrameId && frameId === pendingPaginationFrameId) {
        pendingPaginationFrameId = null;
        try {
            sessionStorage.removeItem(PAGINATION_SCROLL_STORAGE_KEY);
        } catch {
            // Ignore storage errors
        }
        requestAnimationFrame(() => scrollToTableTop(event.target));
    }
});

document.addEventListener('turbo:load', consumePendingPaginationScroll);
document.addEventListener('DOMContentLoaded', consumePendingPaginationScroll);

window.navigateTablePagination = function (element, url) {
    const targetUrl = url || (element ? element.value : null);
    if (!targetUrl) return;

    markPaginationScrollTarget(element);

    const frame = element ? element.closest('turbo-frame') : null;
    if (frame && frame.id) {
        frame.src = targetUrl;
        if (window.history && window.history.pushState) {
            window.history.pushState({}, '', targetUrl);
        }
        return;
    }

    if (window.Turbo) {
        window.Turbo.visit(targetUrl, { action: 'replace' });
    } else {
        window.location.href = targetUrl;
    }
};


function normalizePath(path) {
    if (!path) return '/';
    let normalized = path.split('#')[0].split('?')[0];
    if (normalized.length > 1 && normalized.endsWith('/')) {
        normalized = normalized.slice(0, -1);
    }
    return normalized || '/';
}

function isSidebarLinkActive(linkPath, currentPath) {
    if (!linkPath) return false;

    // Exact match for dashboard/root
    if (linkPath === '/') {
        return currentPath === '/';
    }

    // Special case: raw logs sidebar link points to /raw-logs but both /raw-logs* and /rawlogs* are valid active routes
    if (linkPath === '/raw-logs') {
        return currentPath === '/raw-logs'
            || currentPath.startsWith('/raw-logs/')
            || currentPath === '/rawlogs'
            || currentPath.startsWith('/rawlogs/');
    }

    // Sekolah Mitra sidebar link also covers the Peta & Sebaran sub-tab at /master/regions
    if (linkPath === '/master/schools') {
        return currentPath === '/master/schools'
            || currentPath.startsWith('/master/schools/')
            || currentPath === '/master/regions'
            || currentPath.startsWith('/master/regions/');
    }

    // Data Guru & Siswa sidebar link covers both /master-data/guru* and /master-data/siswa*
    if (linkPath === '/master-data/guru') {
        return currentPath === '/master-data/guru'
            || currentPath.startsWith('/master-data/guru/')
            || currentPath === '/master-data/siswa'
            || currentPath.startsWith('/master-data/siswa/');
    }

    return currentPath === linkPath || currentPath.startsWith(linkPath + '/');
}

function syncSidebarActiveState() {
    const sidebar = document.getElementById('app-sidebar');
    if (!sidebar) return;

    const currentPath = normalizePath(window.location.pathname);
    const navLinks = sidebar.querySelectorAll('nav a[href]');

    const activeLinkClasses = ['bg-[#0c3c26]', 'text-white', 'font-semibold', 'shadow-xs', 'shadow-[#0c3c26]/20'];
    const inactiveLinkClasses = ['text-slate-600', 'font-medium', 'hover:bg-slate-100', 'hover:text-slate-900'];
    const activeIconClasses = ['text-white'];
    const inactiveIconClasses = ['text-slate-400', 'group-hover:text-slate-700'];

    navLinks.forEach((link) => {
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;

        let linkPath;
        try {
            linkPath = normalizePath(new URL(href, window.location.origin).pathname);
        } catch (e) {
            return;
        }

        const isActive = isSidebarLinkActive(linkPath, currentPath);

        link.classList.remove(...(isActive ? inactiveLinkClasses : activeLinkClasses));
        link.classList.add(...(isActive ? activeLinkClasses : inactiveLinkClasses));
        link.setAttribute('aria-current', isActive ? 'page' : 'false');

        // Update the leading icon color classes to match active/inactive state
        const icon = link.querySelector(':scope > [data-lucide], :scope > svg.lucide, :scope > svg');
        if (icon) {
            icon.classList.remove(...(isActive ? inactiveIconClasses : activeIconClasses));
            icon.classList.add(...(isActive ? activeIconClasses : inactiveIconClasses));
        }
    });

    // Keep Master Data dropdown open if on master-data, classes, or trainer-kits routes
    const isMasterRoute = currentPath.startsWith('/master-data') || currentPath.startsWith('/classes') || currentPath.startsWith('/trainer-kits');
    if (isMasterRoute) {
        try {
            sessionStorage.setItem('bitanic_master_data_open', 'true');
        } catch (e) {
            // Storage access restricted
        }
        const container = document.getElementById('master-data-dropdown-container');
        if (container && window.Alpine) {
            try {
                const data = window.Alpine.$data(container);
                if (data && !data.open) {
                    data.open = true;
                }
            } catch (e) {
                // Ignore if Alpine component not yet initialized
            }
        }
    }
}

const SIDEBAR_SCROLL_KEY = 'bitanic_sidebar_scroll_top';

function getSidebarNav() {
    return document.getElementById('app-sidebar-nav');
}

function saveSidebarScroll() {
    const nav = getSidebarNav();
    if (nav) {
        sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(nav.scrollTop));
    }
}

function restoreSidebarScroll() {
    const nav = getSidebarNav();
    if (!nav) return;

    const savedScroll = sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
    if (savedScroll !== null && savedScroll !== '') {
        const target = parseInt(savedScroll, 10);
        if (!isNaN(target)) {
            nav.scrollTop = target;
            return;
        }
    }

    const activeLink = nav.querySelector('a[aria-current="page"]');
    if (activeLink) {
        activeLink.scrollIntoView({ block: 'nearest', behavior: 'auto' });
    }
}

// Bind scroll saving & restoration events
document.addEventListener('turbo:before-visit', saveSidebarScroll);
window.addEventListener('beforeunload', saveSidebarScroll);

document.addEventListener('click', (e) => {
    const link = e.target.closest('#app-sidebar-nav a[href]');
    if (link) {
        saveSidebarScroll();
    }
});

// Inisialisasi ikon dan state navigasi saat halaman dimuat
document.addEventListener('DOMContentLoaded', () => {
    refreshIcons();
    syncSidebarActiveState();
    restoreSidebarScroll();
});
document.addEventListener('turbo:load', () => {
    refreshIcons();
    syncSidebarActiveState();
    restoreSidebarScroll();
});
document.addEventListener('turbo:render', () => {
    refreshIcons();
    syncSidebarActiveState();
    restoreSidebarScroll();
});
document.addEventListener('turbo:frame-load', refreshIcons);
document.addEventListener('alpine:initialized', () => {
    refreshIcons();
    restoreSidebarScroll();
});

// Global background scroll-lock whenever any modal overlay (fixed inset-0) is visible
let modalScrollRaf = null;
function syncModalScrollLock() {
    if (modalScrollRaf) cancelAnimationFrame(modalScrollRaf);
    modalScrollRaf = requestAnimationFrame(() => {
        const overlays = document.querySelectorAll('.fixed.inset-0, [role="dialog"]');
        let hasVisibleModal = false;
        for (const el of overlays) {
            const style = window.getComputedStyle(el);
            if (style.position !== 'fixed' || style.display === 'none' || style.visibility === 'hidden') continue;
            const z = parseInt(style.zIndex, 10);
            if (!isNaN(z) && z >= 40) {
                hasVisibleModal = true;
                break;
            }
        }
        document.documentElement.classList.toggle('overflow-hidden', hasVisibleModal);
        document.body.classList.toggle('overflow-hidden', hasVisibleModal);
    });
}

function initModalScrollObserver() {
    if (!document.body || document.body.dataset.modalScrollObserved) return;
    document.body.dataset.modalScrollObserved = '1';
    const observer = new MutationObserver(syncModalScrollLock);
    observer.observe(document.body, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['style', 'class', 'hidden'],
    });
    syncModalScrollLock();
}

document.addEventListener('DOMContentLoaded', initModalScrollObserver);
document.addEventListener('turbo:load', () => {
    initModalScrollObserver();
    syncModalScrollLock();
});
document.addEventListener('turbo:before-visit', () => {
    document.documentElement.classList.remove('overflow-hidden');
    document.body.classList.remove('overflow-hidden');
});

function initBitanicDateTimePickers(root = document) {
    if (!window.flatpickr || !root || !root.querySelectorAll) return;
    const locale = window.flatpickrIdLocale || 'default';

    const bindPicker = (el, buildConfig) => {
        if (el._flatpickr) return;
        const instance = window.flatpickr(el, buildConfig(el));
        if (instance && instance.altInput) {
            instance.altInput.className = el.className;
            if (el.disabled) {
                instance.altInput.disabled = true;
            }
        }
    };

    root.querySelectorAll('input[data-datepicker]').forEach((el) => {
        bindPicker(el, (target) => ({
            locale,
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true,
            disableMobile: true,
            maxDate: target.dataset.maxDate || target.getAttribute('max') || undefined,
            minDate: target.dataset.minDate || target.getAttribute('min') || undefined,
            onChange: () => {
                target.dispatchEvent(new Event('input', { bubbles: true }));
            },
        }));
    });

    root.querySelectorAll('input[data-timepicker]').forEach((el) => {
        bindPicker(el, (target) => ({
            locale,
            enableTime: true,
            noCalendar: true,
            time_24hr: true,
            dateFormat: 'H:i',
            altInput: true,
            altFormat: 'H:i',
            allowInput: true,
            disableMobile: true,
            onChange: () => {
                target.dispatchEvent(new Event('input', { bubbles: true }));
            },
        }));
    });

    root.querySelectorAll('input[data-datetimepicker]').forEach((el) => {
        bindPicker(el, (target) => ({
            locale,
            enableTime: true,
            time_24hr: true,
            dateFormat: 'Y-m-d\\TH:i',
            altInput: true,
            altFormat: 'd/m/Y H:i',
            allowInput: true,
            disableMobile: true,
            onChange: () => {
                target.dispatchEvent(new Event('input', { bubbles: true }));
            },
        }));
    });
}

window.initBitanicDateTimePickers = initBitanicDateTimePickers;
window.formatBitanicDate = function (isoDate) {
    if (!isoDate || typeof isoDate !== 'string') return isoDate || '—';
    const match = isoDate.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : isoDate;
};

document.addEventListener('DOMContentLoaded', () => initBitanicDateTimePickers());
document.addEventListener('turbo:load', () => initBitanicDateTimePickers());
document.addEventListener('turbo:render', () => initBitanicDateTimePickers());
document.addEventListener('turbo:frame-load', (e) => initBitanicDateTimePickers(e.target));
document.addEventListener('alpine:initialized', () => initBitanicDateTimePickers());

Alpine.start();


