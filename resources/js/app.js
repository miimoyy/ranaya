import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import {
    createIcons,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    ArrowUpRight,
    BadgeCheck,
    Bell,
    Banknote,
    BarChart3,
    Box,
    Boxes,
    Cake,
    Calendar,
    ChartLine,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    CircleAlert,
    ClipboardList,
    Clock,
    CreditCard,
    Download,
    Eye,
    Filter,
    Flag,
    Flower2,
    Gift,
    HandCoins,
    Heart,
    History,
    Home,
    Image,
    Info,
    LayoutDashboard,
    Leaf,
    Lock,
    LogOut,
    Mail,
    MapPin,
    Menu,
    MessageSquare,
    Minus,
    Package,
    PackageCheck,
    Paperclip,
    Pencil,
    Percent,
    Phone,
    Plus,
    Receipt,
    RefreshCw,
    RotateCcw,
    Scissors,
    Search,
    Settings,
    ShieldAlert,
    ShieldCheck,
    ShoppingBag,
    SlidersHorizontal,
    Sparkles,
    Star,
    Store,
    Tag,
    Timer,
    Trash2,
    TrendingDown,
    TrendingUp,
    Truck,
    Upload,
    User,
    UserCheck,
    UserX,
    Users,
    Utensils,
    Wallet,
    X,
    XCircle,
} from 'lucide';

const icons = {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    ArrowUpRight,
    BadgeCheck,
    Bell,
    Banknote,
    BarChart3,
    Box,
    Boxes,
    Cake,
    Calendar,
    ChartLine,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    CircleAlert,
    ClipboardList,
    Clock,
    CreditCard,
    Download,
    Eye,
    Filter,
    Flag,
    Flower2,
    Gift,
    HandCoins,
    Heart,
    History,
    Home,
    Image,
    Info,
    LayoutDashboard,
    Leaf,
    Lock,
    LogOut,
    Mail,
    MapPin,
    Menu,
    MessageSquare,
    Minus,
    Package,
    PackageCheck,
    Paperclip,
    Pencil,
    Percent,
    Phone,
    Plus,
    Receipt,
    RefreshCw,
    RotateCcw,
    Scissors,
    Search,
    Settings,
    ShieldAlert,
    ShieldCheck,
    ShoppingBag,
    SlidersHorizontal,
    Sparkles,
    Star,
    Store,
    Tag,
    Timer,
    Trash2,
    TrendingDown,
    TrendingUp,
    Truck,
    Upload,
    User,
    UserCheck,
    UserX,
    Users,
    Utensils,
    Wallet,
    X,
    XCircle,
};

function renderIcons() {
    createIcons({ icons });
}

function renderCharts() {
    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        if (canvas.dataset.rendered === 'true') {
            return;
        }

        try {
            const config = JSON.parse(canvas.dataset.chart);
            config.options = config.options ?? {};
            config.options.responsive = true;
            config.options.maintainAspectRatio = false;
            new Chart(canvas, config);
            canvas.dataset.rendered = 'true';
        } catch (error) {
            console.error('Gagal merender grafik', error);
        }
    });
}

const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function initScrollReveal() {
    const elements = document.querySelectorAll('.reveal');

    if (elements.length === 0) {
        return;
    }

    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
        elements.forEach((element) => element.classList.add('is-visible'));

        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }

            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
        });
    }, {
        threshold: 0.12,
        rootMargin: '0px 0px -36px 0px',
    });

    elements.forEach((element) => observer.observe(element));
}

function initCountUps() {
    const elements = document.querySelectorAll('[data-count-up]');

    if (elements.length === 0) {
        return;
    }

    const animate = (element) => {
        const target = Number(element.dataset.countUp ?? 0);

        if (!Number.isFinite(target) || target <= 0 || prefersReducedMotion) {
            return;
        }

        const duration = 900;
        const start = performance.now();

        const tick = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            element.textContent = Math.round(target * eased).toLocaleString('id-ID');

            if (progress < 1) {
                requestAnimationFrame(tick);
            }
        };

        requestAnimationFrame(tick);
    };

    if (!('IntersectionObserver' in window)) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }

            animate(entry.target);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.4 });

    elements.forEach((element) => observer.observe(element));
}

function initProgressBars() {
    document.querySelectorAll('[data-progress]').forEach((bar) => {
        const progress = Math.min(Math.max(Number(bar.dataset.progress ?? 0), 0), 1);
        bar.style.setProperty('--progress', String(progress));

        if (prefersReducedMotion) {
            bar.classList.add('is-filled');

            return;
        }

        requestAnimationFrame(() => bar.classList.add('is-filled'));
    });
}

function hasSelectedFile(root = document) {
    return Array.from(root.querySelectorAll('input[type="file"]'))
        .some((input) => input.files && input.files.length > 0);
}

function initCountdowns() {
    const counters = document.querySelectorAll('[data-countdown]:not([data-countdown-init="1"])');

    if (counters.length === 0) {
        return;
    }

    const pad = (value) => String(value).padStart(2, '0');

    const update = (element) => {
        const deadline = new Date(element.dataset.countdown);

        if (Number.isNaN(deadline.getTime())) {
            return;
        }

        const remaining = deadline.getTime() - Date.now();

        if (remaining <= 0) {
            element.textContent = 'Waktu habis';

            // Hanya muat ulang sekali jika countdown baru saja habis saat halaman sedang dibuka.
            // FR-38 0a: jangan muat ulang saat pembeli sudah memilih file bukti —
            // reload akan menghapus pilihan file; server menolak unggahan lewat batas waktu.
            if (element.dataset.wasActive === '1' && element.dataset.expired !== '1' && !hasSelectedFile()) {
                element.dataset.expired = '1';
                window.setTimeout(() => window.location.reload(), 1200);
            }

            return;
        }

        element.dataset.wasActive = '1';
        const totalSeconds = Math.floor(remaining / 1000);
        const days = Math.floor(totalSeconds / 86400);
        const hours = Math.floor((totalSeconds % 86400) / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;

        element.textContent = days > 0
            ? `${days} hari ${pad(hours)}:${pad(minutes)}:${pad(seconds)}`
            : `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
    };

    counters.forEach((element) => {
        // FR-38 0a: hitung mundur hanya memperbarui teks span-nya sendiri dan
        // interval tidak boleh menumpuk setiap kali panel realtime di-swap.
        element.dataset.countdownInit = '1';
        update(element);
        window.setInterval(() => update(element), 1000);
    });
}

function initPaymentPolling() {
    const container = document.querySelector('[data-payment-status-url]');

    if (!container || container.dataset.pollActive !== '1') {
        return;
    }

    // FR-38 0a: Blade menulis flag boolean sebagai '1'/'0', sedangkan JSON
    // status-pembayaran mengembalikan true/false yang di bawah dinormalisasi
    // menjadi 'true'/'false'. Tanpa normalisasi ini snapshot awal tidak pernah
    // sama dengan hasil polling pertama, sehingga halaman reload tiap 5 detik
    // dan pilihan file bukti transfer pembeli selalu terhapus.
    const normalizeFlag = (value) => (value === '1' || value === 'true' ? 'true' : 'false');
    container.dataset.currentCanCancel = normalizeFlag(container.dataset.currentCanCancel);
    container.dataset.currentCanDownloadReceipt = normalizeFlag(container.dataset.currentCanDownloadReceipt);

    const snapshot = () => JSON.stringify({
        status: container.dataset.currentStatus,
        paymentStatus: container.dataset.currentPaymentStatus,
        canCancel: container.dataset.currentCanCancel,
        canDownloadReceipt: container.dataset.currentCanDownloadReceipt,
    });

    const initial = snapshot();
    let lastTrackingSignature = container.dataset.trackingSignature || '';

    window.setInterval(async () => {
        if (document.hidden) {
            return;
        }

        try {
            const response = await fetch(container.dataset.paymentStatusUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();

            container.dataset.currentStatus = data.status;
            container.dataset.currentPaymentStatus = data.payment_status;
            container.dataset.currentCanCancel = String(Boolean(data.can_cancel));
            container.dataset.currentCanDownloadReceipt = String(Boolean(data.can_download_receipt));

            if (snapshot() !== initial) {
                // FR-38 0a: jangan reload selama pembeli sedang mengisi form —
                // file bukti yang sudah dipilih (atau panel komplain/ulasan yang
                // terbuka) akan hilang. Polling berikutnya akan reload setelah
                // form dikirim atau file dibatalkan.
                if (document.querySelector('[data-keep-open-on-poll="1"]') || hasSelectedFile()) {
                    return;
                }
                window.location.reload();
                return;
            }

            const nextSignature = data.tracking_signature || '';
            if (nextSignature && nextSignature !== lastTrackingSignature) {
                lastTrackingSignature = nextSignature;
                container.dataset.trackingSignature = nextSignature;
                await applyRealtimeSwap(window.location.href, '#live-tracking-panel');
            }
        } catch (error) {
            console.error('Gagal memeriksa status pesanan', error);
        }
    }, 5000);
}

let realtimeAbortController = null;
const realtimeTimers = new WeakMap();

async function applyRealtimeSwap(url, targetSelector, focusId = null) {
    const selectors = String(targetSelector || '')
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);

    if (selectors.length === 0) {
        window.location.assign(url);
        return;
    }

    if (realtimeAbortController) {
        realtimeAbortController.abort();
    }
    realtimeAbortController = new AbortController();

    const targets = selectors.map((sel) => document.querySelector(sel)).filter(Boolean);
    targets.forEach((el) => el.setAttribute('data-realtime-loading', 'true'));

    try {
        const response = await fetch(url, {
            signal: realtimeAbortController.signal,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html',
            },
        });

        if (!response.ok) {
            window.location.assign(url);
            return;
        }

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');

        selectors.forEach((sel) => {
            const current = document.querySelector(sel);
            const incoming = doc.querySelector(sel);
            if (!current || !incoming) {
                return;
            }
            if (focusId && current.querySelector(`#${CSS.escape(focusId)}`)) {
                return;
            }
            // FR-38 0a: mengganti innerHTML region yang memuat input file akan
            // menghapus file yang sudah dipilih pengguna — lewati swap itu.
            if (hasSelectedFile(current)) {
                return;
            }
            current.innerHTML = incoming.innerHTML;
            Array.from(incoming.attributes).forEach((attr) => {
                if (attr.name !== 'id') {
                    current.setAttribute(attr.name, attr.value);
                }
            });
        });

        window.history.replaceState({}, '', url);
        renderIcons();
        initScrollReveal();
        initCountdowns();
        window.dispatchEvent(new CustomEvent('ranaya:realtime-updated', { detail: { url } }));
    } catch (error) {
        if (error?.name !== 'AbortError') {
            console.error('Gagal memperbarui filter realtime', error);
        }
    } finally {
        document.querySelectorAll('[data-realtime-loading="true"]').forEach((el) => {
            el.removeAttribute('data-realtime-loading');
        });
    }
}

function buildFormUrl(form) {
    const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
    const params = new URLSearchParams();
    const formData = new FormData(form);

    for (const [key, value] of formData.entries()) {
        const trimmed = typeof value === 'string' ? value.trim() : '';
        if (trimmed !== '') {
            params.append(key, trimmed);
        }
    }

    url.search = params.toString();
    return url.toString();
}

function syncFormFromUrl(urlString) {
    const parsed = new URL(urlString, window.location.origin);
    document.querySelectorAll('form[data-realtime-filter]').forEach((form) => {
        if (form.dataset.realtimeSync !== 'true') {
            return;
        }
        form.querySelectorAll('[name]').forEach((field) => {
            const name = field.getAttribute('name');
            if (!name) return;
            const val = parsed.searchParams.get(name);
            if (field.type === 'checkbox') {
                field.checked = val !== null && val !== '' && val !== '0';
            } else if (field.type === 'radio') {
                field.checked = (val ?? '') === field.value;
            } else {
                field.value = val ?? '';
            }
        });
    });
}

function initRealtimeFilters() {
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-realtime-filter]');
        if (!form) return;
        event.preventDefault();
        applyRealtimeSwap(buildFormUrl(form), form.dataset.realtimeTarget);
    });

    document.addEventListener('change', (event) => {
        const input = event.target;
        const form = input?.closest?.('form[data-realtime-filter]');
        if (!form) return;
        if (input.matches('select, input[type="checkbox"], input[type="radio"], input[type="date"]')) {
            applyRealtimeSwap(buildFormUrl(form), form.dataset.realtimeTarget);
        }
    });

    document.addEventListener('input', (event) => {
        const input = event.target;
        const form = input?.closest?.('form[data-realtime-filter]');
        if (!form) return;
        if (!input.matches('input[type="search"], input[type="text"], input[type="number"]')) {
            return;
        }
        const prev = realtimeTimers.get(form);
        if (prev) clearTimeout(prev);
        realtimeTimers.set(
            form,
            setTimeout(() => {
                applyRealtimeSwap(buildFormUrl(form), form.dataset.realtimeTarget, input.id || null);
            }, 300),
        );
    });

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-realtime-link]');
        if (!link) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const url = link.href;
        syncFormFromUrl(url);
        applyRealtimeSwap(url, link.dataset.realtimeLink);
    });
}

window.Chart = Chart;
window.Alpine = Alpine;
window.renderIcons = renderIcons;
window.applyRealtimeSwap = applyRealtimeSwap;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    renderCharts();
    initScrollReveal();
    initCountUps();
    initProgressBars();
    initCountdowns();
    initPaymentPolling();
    initRealtimeFilters();
});

document.addEventListener('alpine:initialized', () => {
    renderIcons();
});

window.addEventListener('load', renderCharts);

let deferredInstallPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
});

window.installRanaya = async () => {
    if (deferredInstallPrompt) {
        deferredInstallPrompt.prompt();

        try {
            await deferredInstallPrompt.userChoice;
        } catch (error) {
            console.error('Gagal membuka dialog pemasangan', error);
        }

        deferredInstallPrompt = null;

        return;
    }

    const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

    window.alert(
        isIos
            ? 'Di iPhone: ketuk tombol Bagikan, lalu pilih "Tambah ke Layar Utama".'
            : 'Di Chrome: buka menu titik tiga, lalu pilih "Tambahkan ke layar utama" atau "Instal aplikasi".',
    );
};

if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) {
    document.documentElement.classList.add('pwa-standalone');
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((error) => {
            console.error('Service worker gagal didaftarkan', error);
        });
    });
}
