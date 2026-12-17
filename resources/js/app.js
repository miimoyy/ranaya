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

function initCountdowns() {
    const counters = document.querySelectorAll('[data-countdown]');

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

            if (element.dataset.expired !== '1') {
                element.dataset.expired = '1';
                window.setTimeout(() => window.location.reload(), 1200);
            }

            return;
        }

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
        update(element);
        window.setInterval(() => update(element), 1000);
    });
}

function initPaymentPolling() {
    const container = document.querySelector('[data-payment-status-url]');

    if (!container || container.dataset.pollActive !== '1') {
        return;
    }

    const snapshot = () => JSON.stringify({
        status: container.dataset.currentStatus,
        paymentStatus: container.dataset.currentPaymentStatus,
        canCancel: container.dataset.currentCanCancel,
        canDownloadReceipt: container.dataset.currentCanDownloadReceipt,
    });

    const initial = snapshot();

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
                window.location.reload();
            }
        } catch (error) {
            console.error('Gagal memeriksa status pembayaran', error);
        }
    }, 10000);
}

window.Chart = Chart;
window.Alpine = Alpine;
window.renderIcons = renderIcons;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    renderCharts();
    initScrollReveal();
    initCountUps();
    initProgressBars();
    initCountdowns();
    initPaymentPolling();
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
