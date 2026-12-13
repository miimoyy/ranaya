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

window.Chart = Chart;
window.Alpine = Alpine;
window.renderIcons = renderIcons;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    renderCharts();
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
