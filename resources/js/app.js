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
