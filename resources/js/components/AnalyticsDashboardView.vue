<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import apiClient from '../lib/apiClient';
import { formatIdr } from '../lib/money';
import { safeMediaUrl } from '../lib/urlSafety';

const props = defineProps({
    endpointUrl: {
        type: String,
        required: true,
    },
    title: {
        type: String,
        default: 'Dashboard',
    },
    subtitle: {
        type: String,
        default: 'Ringkasan aktivitas penjualan dan operasional real-time.',
    },
    ordersUrl: {
        type: String,
        default: '',
    },
    productsUrl: {
        type: String,
        default: '',
    },
    bannerCtaLabel: {
        type: String,
        default: 'Kelola Pesanan',
    },
    searchQuery: {
        type: String,
        default: '',
    },
    showStoreColumn: {
        type: Boolean,
        default: false,
    },
    canViewPayments: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['navigate-orders', 'navigate-products', 'alerts-loaded']);

const selectedDays = ref(30);
const granularity = ref('daily');
const isLoading = ref(true);
const loadError = ref('');
const data = ref(null);
const hoveredPointIndex = ref(null);

const dayOptions = [
    { value: 7, label: '7 Hari Terakhir' },
    { value: 30, label: '30 Hari Terakhir' },
    { value: 90, label: '90 Hari Terakhir' },
    { value: 0, label: 'Semua Waktu' },
];

async function fetchDashboard() {
    isLoading.value = true;
    loadError.value = '';
    hoveredPointIndex.value = null;

    try {
        const res = await apiClient.get(props.endpointUrl, {
            params: {
                days: selectedDays.value,
                granularity: granularity.value,
            },
        });
        data.value = res.data?.data ?? null;
        if (data.value?.alerts) {
            emit('alerts-loaded', data.value.alerts);
        }
    } catch (err) {
        loadError.value = err?.message || 'Gagal memuat analitik dashboard.';
    } finally {
        isLoading.value = false;
    }
}

watch([selectedDays, granularity], () => {
    fetchDashboard();
});

onMounted(() => {
    fetchDashboard();
});

function formatCompactIdr(amount) {
    const val = Number(amount || 0);
    if (val >= 1_000_000_000) {
        return `Rp ${(val / 1_000_000_000).toFixed(1).replace('.0', '')}M`;
    }
    if (val >= 1_000_000) {
        return `Rp ${(val / 1_000_000).toFixed(1).replace('.0', '')}jt`;
    }
    if (val >= 1_000) {
        return `Rp ${Math.round(val / 1_000)}rb`;
    }
    return `Rp ${val}`;
}

function buildSparklinePoints(values, width = 92, height = 32) {
    const list = Array.isArray(values) && values.length > 0 ? values.map((v) => Number(v || 0)) : [0, 0];
    const pts = list.length === 1 ? [list[0], list[0]] : list;
    const min = Math.min(...pts);
    const max = Math.max(...pts);
    const span = max - min;

    return pts
        .map((v, idx) => {
            const x = pts.length > 1 ? (idx / (pts.length - 1)) * (width - 6) + 3 : width / 2;
            const y = span > 0 ? height - 4 - ((v - min) / span) * (height - 8) : height - 6;
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ');
}

function formatDeltaLabel(delta) {
    if (delta === null || delta === undefined) {
        return 'Keseluruhan';
    }
    const num = Number(delta);
    const sign = num > 0 ? '+' : '';
    return `${sign}${num}%`;
}

function deltaClass(delta) {
    if (delta === null || delta === undefined) {
        return 'text-secondary';
    }
    if (Number(delta) > 0) {
        return 'text-success';
    }
    if (Number(delta) < 0) {
        return 'text-danger';
    }
    return 'text-secondary';
}

// Main SVG Area Chart Geometry
const chartConfig = {
    width: 680,
    height: 224,
    padLeft: 62,
    padRight: 18,
    padTop: 18,
    padBottom: 30,
};

const chartGeometry = computed(() => {
    const series = data.value?.revenue_series ?? [];
    const innerW = chartConfig.width - chartConfig.padLeft - chartConfig.padRight;
    const innerH = chartConfig.height - chartConfig.padTop - chartConfig.padBottom;
    const baselineY = chartConfig.padTop + innerH;

    if (series.length === 0) {
        return {
            points: [],
            linePath: '',
            areaPath: '',
            yTicks: [],
            xLabels: [],
            baselineY,
        };
    }

    const maxRev = Math.max(...series.map((s) => Number(s.revenue || 0)), 10000);
    const yTicks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
        const value = Math.round(maxRev * ratio);
        const y = chartConfig.padTop + innerH * (1 - ratio);
        return {
            y,
            label: formatCompactIdr(value),
        };
    });

    const points = series.map((item, idx) => {
        const x =
            series.length > 1
                ? chartConfig.padLeft + (idx / (series.length - 1)) * innerW
                : chartConfig.padLeft + innerW / 2;
        const y = chartConfig.padTop + innerH * (1 - Number(item.revenue || 0) / maxRev);
        return {
            x,
            y,
            label: item.label,
            date: item.date,
            revenue: Number(item.revenue || 0),
            orders: Number(item.orders || 0),
        };
    });

    let linePath = '';
    if (points.length === 1) {
        linePath = `M ${points[0].x} ${points[0].y}`;
    } else {
        linePath = points
            .map((pt, idx) => {
                if (idx === 0) {
                    return `M ${pt.x.toFixed(1)} ${pt.y.toFixed(1)}`;
                }
                const prev = points[idx - 1];
                const midX = ((prev.x + pt.x) / 2).toFixed(1);
                return `C ${midX} ${prev.y.toFixed(1)}, ${midX} ${pt.y.toFixed(1)}, ${pt.x.toFixed(1)} ${pt.y.toFixed(1)}`;
            })
            .join(' ');
    }

    const first = points[0];
    const last = points[points.length - 1];
    const areaPath =
        points.length > 0
            ? `${linePath} L ${last.x.toFixed(1)} ${baselineY.toFixed(1)} L ${first.x.toFixed(1)} ${baselineY.toFixed(1)} Z`
            : '';

    const labelStep = Math.max(1, Math.ceil(points.length / 6));
    const xLabels = points.filter((_, idx) => idx % labelStep === 0 || idx === points.length - 1);

    return {
        points,
        linePath,
        areaPath,
        yTicks,
        xLabels,
        baselineY,
    };
});

const activeTooltipPoint = computed(() => {
    const pts = chartGeometry.value.points;
    if (pts.length === 0) {
        return null;
    }
    if (hoveredPointIndex.value !== null && pts[hoveredPointIndex.value]) {
        return pts[hoveredPointIndex.value];
    }

    let peakIdx = 0;
    for (let i = 1; i < pts.length; i += 1) {
        if (pts[i].revenue >= pts[peakIdx].revenue) {
            peakIdx = i;
        }
    }
    return pts[peakIdx];
});

// Donut Chart Segments
const donutRadius = 52;
const donutCircumference = 2 * Math.PI * donutRadius;

const donutSegments = computed(() => {
    const breakdown = data.value?.orders_overview?.breakdown ?? [];
    const total = Number(data.value?.orders_overview?.total ?? 0);
    if (total <= 0) {
        return [];
    }

    let accumulatedOffset = 0;
    return breakdown
        .filter((item) => Number(item.count || 0) > 0)
        .map((item) => {
            const fraction = Number(item.count) / total;
            const length = fraction * donutCircumference;
            const segment = {
                ...item,
                dasharray: `${length.toFixed(2)} ${donutCircumference.toFixed(2)}`,
                dashoffset: (-accumulatedOffset).toFixed(2),
            };
            accumulatedOffset += length;
            return segment;
        });
});

const filteredRecentOrders = computed(() => {
    const rows = data.value?.recent_orders ?? [];
    const needle = props.searchQuery.trim().toLowerCase();
    if (!needle) {
        return rows;
    }

    return rows.filter(
        (ord) =>
            String(ord.code || '').toLowerCase().includes(needle) ||
            String(ord.customer_name || '').toLowerCase().includes(needle) ||
            String(ord.store_name || '').toLowerCase().includes(needle) ||
            String(ord.status_label || '').toLowerCase().includes(needle),
    );
});

const filteredTopProducts = computed(() => {
    const rows = data.value?.top_products ?? [];
    const needle = props.searchQuery.trim().toLowerCase();
    if (!needle) {
        return rows;
    }

    return rows.filter(
        (prod) =>
            String(prod.name || '').toLowerCase().includes(needle) ||
            String(prod.sku || '').toLowerCase().includes(needle),
    );
});

function customerInitials(name) {
    const parts = String(name || 'PB')
        .trim()
        .split(/\s+/)
        .slice(0, 2);
    return parts.map((p) => p.charAt(0).toUpperCase()).join('') || 'PB';
}

function formatRelativeTime(iso) {
    if (!iso) {
        return '-';
    }

    const diffMs = Date.now() - new Date(iso).getTime();
    const diffMin = Math.max(0, Math.floor(diffMs / 60000));
    if (diffMin < 1) {
        return 'Baru saja';
    }
    if (diffMin < 60) {
        return `${diffMin} mnt lalu`;
    }
    const diffHours = Math.floor(diffMin / 60);
    if (diffHours < 24) {
        return `${diffHours} jam lalu`;
    }
    const diffDays = Math.floor(diffHours / 24);
    if (diffDays <= 7) {
        return `${diffDays} hari lalu`;
    }

    try {
        return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(iso));
    } catch {
        return iso;
    }
}

function statusPillClass(status) {
    if (status === 'completed' || status === 'paid') {
        return 'bg-success-subtle text-success';
    }
    if (status === 'packed' || status === 'shipped') {
        return 'bg-primary-subtle text-primary';
    }
    if (status === 'awaiting_verification' || status === 'pending') {
        return 'bg-warning-subtle text-dark';
    }
    return 'bg-danger-subtle text-danger';
}

function handleOrdersNavigation() {
    if (props.ordersUrl) {
        window.location.href = props.ordersUrl;
    } else {
        emit('navigate-orders');
    }
}

function handleProductsNavigation() {
    if (props.productsUrl) {
        window.location.href = props.productsUrl;
    } else {
        emit('navigate-products');
    }
}
</script>

<template>
    <div class="d-flex flex-column gap-3">
        <!-- Title & Date Window Filter -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h1 class="h4 fw-bold text-dark mb-0">{{ title }}</h1>
                <p class="small text-secondary mb-0">{{ subtitle }}</p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <label for="dashPeriodSelect" class="visually-hidden">Rentang waktu</label>
                <div class="input-group input-group-sm" style="width: auto;">
                    <span class="input-group-text bg-white border-end-0 text-primary">
                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                    </span>
                    <select id="dashPeriodSelect" v-model.number="selectedDays" class="form-select form-select-sm border-start-0 fw-semibold">
                        <option v-for="opt in dayOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <button type="button" class="btn btn-sm btn-outline-primary rounded-3" :disabled="isLoading" @click="fetchDashboard" aria-label="Segarkan data">
                    <i class="fa-solid fa-rotate" :class="{ 'fa-spin': isLoading }" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div v-if="loadError" class="alert alert-danger rounded-3 small mb-0 d-flex justify-content-between align-items-center gap-2" role="alert">
            <span>{{ loadError }}</span>
            <button type="button" class="btn btn-sm btn-outline-danger rounded-3" @click="fetchDashboard">Muat Ulang</button>
        </div>

        <div v-if="isLoading && !data" class="icl-dash-card text-center py-5" role="status">
            <div class="spinner-border text-primary mb-2" aria-hidden="true"></div>
            <div class="small text-secondary">Menyiapkan ringkasan analitik...</div>
        </div>

        <template v-else-if="data">
            <!-- 4 KPI Cards -->
            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3">
                <!-- Revenue -->
                <div class="col">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-2">
                        <div class="d-flex align-items-start gap-3">
                            <span class="icl-dash-kpi-icon" style="background-color: #e6f2ea; color: #165b33;">
                                <i class="fa-solid fa-rupiah-sign" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="small text-secondary fw-medium">Total Pendapatan</div>
                                <div class="fs-5 fw-bold text-dark tabular-nums text-truncate">{{ formatIdr(data.kpis.revenue.value) }}</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-end justify-content-between gap-2 pt-1">
                            <div class="small">
                                <span class="fw-bold tabular-nums" :class="deltaClass(data.kpis.revenue.delta_percent)">
                                    {{ formatDeltaLabel(data.kpis.revenue.delta_percent) }}
                                </span>
                                <span class="text-secondary d-block" style="font-size: 0.72rem;">vs periode lalu</span>
                            </div>
                            <svg width="92" height="32" viewBox="0 0 92 32" aria-hidden="true">
                                <polyline
                                    fill="none"
                                    stroke="#165b33"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :points="buildSparklinePoints(data.kpis.revenue.sparkline)"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Orders -->
                <div class="col">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-2">
                        <div class="d-flex align-items-start gap-3">
                            <span class="icl-dash-kpi-icon" style="background-color: #e6f6f4; color: #0d9488;">
                                <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="small text-secondary fw-medium">Total Pesanan</div>
                                <div class="fs-5 fw-bold text-dark tabular-nums">{{ data.kpis.orders.value }}</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-end justify-content-between gap-2 pt-1">
                            <div class="small">
                                <span class="fw-bold tabular-nums" :class="deltaClass(data.kpis.orders.delta_percent)">
                                    {{ formatDeltaLabel(data.kpis.orders.delta_percent) }}
                                </span>
                                <span class="text-secondary d-block" style="font-size: 0.72rem;">vs periode lalu</span>
                            </div>
                            <svg width="92" height="32" viewBox="0 0 92 32" aria-hidden="true">
                                <polyline
                                    fill="none"
                                    stroke="#0d9488"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :points="buildSparklinePoints(data.kpis.orders.sparkline)"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Customers -->
                <div class="col">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-2">
                        <div class="d-flex align-items-start gap-3">
                            <span class="icl-dash-kpi-icon" style="background-color: #fef3c7; color: #b45309;">
                                <i class="fa-solid fa-users" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="small text-secondary fw-medium">Pelanggan Unik</div>
                                <div class="fs-5 fw-bold text-dark tabular-nums">{{ data.kpis.customers.value }}</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-end justify-content-between gap-2 pt-1">
                            <div class="small">
                                <span class="fw-bold tabular-nums" :class="deltaClass(data.kpis.customers.delta_percent)">
                                    {{ formatDeltaLabel(data.kpis.customers.delta_percent) }}
                                </span>
                                <span class="text-secondary d-block" style="font-size: 0.72rem;">vs periode lalu</span>
                            </div>
                            <svg width="92" height="32" viewBox="0 0 92 32" aria-hidden="true">
                                <polyline
                                    fill="none"
                                    stroke="#d97706"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :points="buildSparklinePoints(data.kpis.customers.sparkline)"
                                />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Avg Order Value -->
                <div class="col">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-2">
                        <div class="d-flex align-items-start gap-3">
                            <span class="icl-dash-kpi-icon" style="background-color: #ecfdf3; color: #15803d;">
                                <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="small text-secondary fw-medium">Rata-rata Order</div>
                                <div class="fs-5 fw-bold text-dark tabular-nums text-truncate">{{ formatIdr(data.kpis.avg_order_value.value) }}</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-end justify-content-between gap-2 pt-1">
                            <div class="small">
                                <span class="fw-bold tabular-nums" :class="deltaClass(data.kpis.avg_order_value.delta_percent)">
                                    {{ formatDeltaLabel(data.kpis.avg_order_value.delta_percent) }}
                                </span>
                                <span class="text-secondary d-block" style="font-size: 0.72rem;">vs periode lalu</span>
                            </div>
                            <svg width="92" height="32" viewBox="0 0 92 32" aria-hidden="true">
                                <polyline
                                    fill="none"
                                    stroke="#15803d"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :points="buildSparklinePoints(data.kpis.avg_order_value.sparkline)"
                                />
                            </svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Middle Row: Sales Revenue Chart & Orders Donut -->
            <div class="row g-3">
                <div class="col-12 col-xl-8">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div>
                                <h2 class="h6 fw-bold text-dark mb-0">Pendapatan Penjualan</h2>
                                <div class="small text-secondary">Tren omzet dari order terkonfirmasi bayar</div>
                            </div>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Granularitas grafik">
                                <button
                                    type="button"
                                    class="btn"
                                    :class="granularity === 'daily' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="granularity = 'daily'"
                                >
                                    Harian
                                </button>
                                <button
                                    type="button"
                                    class="btn"
                                    :class="granularity === 'weekly' ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="granularity = 'weekly'"
                                >
                                    Mingguan
                                </button>
                            </div>
                        </div>

                        <div class="position-relative">
                            <svg
                                viewBox="0 0 680 224"
                                class="w-100"
                                style="height: auto; max-height: 245px; overflow: visible;"
                                role="img"
                                aria-label="Grafik tren pendapatan penjualan"
                            >
                                <defs>
                                    <linearGradient id="iclRevGrad" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#165b33" stop-opacity="0.24" />
                                        <stop offset="100%" stop-color="#165b33" stop-opacity="0.01" />
                                    </linearGradient>
                                </defs>

                                <!-- Gridlines & Y labels -->
                                <g v-for="(tick, tIdx) in chartGeometry.yTicks" :key="tIdx">
                                    <line
                                        :x1="chartConfig.padLeft"
                                        :x2="chartConfig.width - chartConfig.padRight"
                                        :y1="tick.y"
                                        :y2="tick.y"
                                        stroke="#e9eee9"
                                        stroke-dasharray="4 4"
                                    />
                                    <text
                                        :x="chartConfig.padLeft - 8"
                                        :y="tick.y + 4"
                                        text-anchor="end"
                                        fill="#6c776f"
                                        font-size="11"
                                    >
                                        {{ tick.label }}
                                    </text>
                                </g>

                                <!-- Area & Smooth Line -->
                                <path v-if="chartGeometry.areaPath" :d="chartGeometry.areaPath" fill="url(#iclRevGrad)" />
                                <path
                                    v-if="chartGeometry.linePath"
                                    :d="chartGeometry.linePath"
                                    fill="none"
                                    stroke="#165b33"
                                    stroke-width="2.5"
                                    stroke-linecap="round"
                                />

                                <!-- X-axis labels -->
                                <text
                                    v-for="(pt, xIdx) in chartGeometry.xLabels"
                                    :key="`xl-${xIdx}`"
                                    :x="pt.x"
                                    :y="chartGeometry.baselineY + 18"
                                    text-anchor="middle"
                                    fill="#6c776f"
                                    font-size="11"
                                >
                                    {{ pt.label }}
                                </text>

                                <!-- Interactive Hover Points -->
                                <g v-for="(pt, pIdx) in chartGeometry.points" :key="`pt-${pIdx}`">
                                    <circle
                                        :cx="pt.x"
                                        :cy="pt.y"
                                        :r="activeTooltipPoint && activeTooltipPoint.date === pt.date ? 5 : 3"
                                        :fill="activeTooltipPoint && activeTooltipPoint.date === pt.date ? '#165b33' : '#ffffff'"
                                        stroke="#165b33"
                                        stroke-width="2"
                                        style="cursor: pointer;"
                                        @mouseenter="hoveredPointIndex = pIdx"
                                        @focus="hoveredPointIndex = pIdx"
                                    />
                                </g>

                                <!-- Highlighted Tooltip Pill inside SVG -->
                                <g v-if="activeTooltipPoint">
                                    <line
                                        :x1="activeTooltipPoint.x"
                                        :x2="activeTooltipPoint.x"
                                        :y1="activeTooltipPoint.y"
                                        :y2="chartGeometry.baselineY"
                                        stroke="#165b33"
                                        stroke-opacity="0.3"
                                        stroke-dasharray="3 3"
                                    />
                                    <rect
                                        :x="Math.min(Math.max(activeTooltipPoint.x - 68, chartConfig.padLeft), chartConfig.width - 144)"
                                        :y="Math.max(activeTooltipPoint.y - 46, 4)"
                                        width="136"
                                        height="38"
                                        rx="8"
                                        fill="#ffffff"
                                        stroke="#d7e4da"
                                    />
                                    <text
                                        :x="Math.min(Math.max(activeTooltipPoint.x - 68, chartConfig.padLeft), chartConfig.width - 144) + 68"
                                        :y="Math.max(activeTooltipPoint.y - 46, 4) + 15"
                                        text-anchor="middle"
                                        fill="#5c665f"
                                        font-size="10"
                                    >
                                        {{ activeTooltipPoint.label }} &bull; {{ activeTooltipPoint.orders }} order
                                    </text>
                                    <text
                                        :x="Math.min(Math.max(activeTooltipPoint.x - 68, chartConfig.padLeft), chartConfig.width - 144) + 68"
                                        :y="Math.max(activeTooltipPoint.y - 46, 4) + 30"
                                        text-anchor="middle"
                                        fill="#165b33"
                                        font-weight="700"
                                        font-size="12"
                                    >
                                        {{ formatIdr(activeTooltipPoint.revenue) }}
                                    </text>
                                </g>
                            </svg>
                        </div>

                        <div class="row row-cols-2 row-cols-sm-4 g-2 pt-2 border-top small">
                            <div class="col">
                                <div class="fw-bold text-dark fs-6 tabular-nums">{{ formatIdr(data.chart_summary.total_revenue) }}</div>
                                <div class="text-secondary">Pendapatan</div>
                            </div>
                            <div class="col">
                                <div class="fw-bold text-dark fs-6 tabular-nums">{{ data.chart_summary.paid_orders }}</div>
                                <div class="text-secondary">Order Terbayar</div>
                            </div>
                            <div class="col">
                                <div class="fw-bold text-dark fs-6 tabular-nums">{{ data.chart_summary.unique_customers }}</div>
                                <div class="text-secondary">Pelanggan</div>
                            </div>
                            <div class="col">
                                <div class="fw-bold text-primary fs-6 tabular-nums">{{ data.chart_summary.completion_rate_percent }}%</div>
                                <div class="text-secondary">Rasio Selesai</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Orders Overview Donut -->
                <div class="col-12 col-xl-4">
                    <div class="icl-dash-card h-100 d-flex flex-column justify-content-between gap-3">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <h2 class="h6 fw-bold text-dark mb-0">Ringkasan Pesanan</h2>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" @click="handleOrdersNavigation">
                                Lihat Semua <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div class="d-flex justify-content-center my-1">
                            <div class="position-relative d-inline-flex align-items-center justify-content-center" style="width: 152px; height: 152px;">
                                <svg width="152" height="152" viewBox="0 0 132 132" role="img" aria-label="Grafik donat status pesanan">
                                    <circle
                                        cx="66"
                                        cy="66"
                                        :r="donutRadius"
                                        fill="none"
                                        stroke="#e9eee9"
                                        stroke-width="14"
                                    />
                                    <circle
                                        v-for="seg in donutSegments"
                                        :key="seg.key"
                                        cx="66"
                                        cy="66"
                                        :r="donutRadius"
                                        fill="none"
                                        :stroke="seg.color"
                                        stroke-width="14"
                                        :stroke-dasharray="seg.dasharray"
                                        :stroke-dashoffset="seg.dashoffset"
                                        transform="rotate(-90 66 66)"
                                    />
                                </svg>
                                <div class="position-absolute text-center">
                                    <div class="h5 fw-bold text-dark mb-0 tabular-nums">{{ data.orders_overview.total }}</div>
                                    <div class="text-secondary" style="font-size: 0.72rem;">Total Order</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-column gap-2 small">
                            <div
                                v-for="item in data.orders_overview.breakdown"
                                :key="item.key"
                                class="d-flex align-items-center justify-content-between gap-2"
                            >
                                <span class="d-inline-flex align-items-center gap-2 min-w-0">
                                    <span class="rounded-circle flex-shrink-0" :style="{ width: '10px', height: '10px', backgroundColor: item.color }"></span>
                                    <span class="text-dark text-truncate">{{ item.label }}</span>
                                </span>
                                <span class="d-inline-flex align-items-center gap-2 flex-shrink-0 tabular-nums">
                                    <strong class="text-dark">{{ item.count }}</strong>
                                    <span class="text-secondary" style="min-width: 40px; text-align: right;">{{ item.percent }}%</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pipeline & Category Breakdown Row -->
            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    <div class="icl-dash-card h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0">Alur Pemenuhan Pesanan</h2>
                            <span class="badge bg-success-subtle text-primary rounded-pill">{{ data.period.label }}</span>
                        </div>

                        <div class="row row-cols-2 row-cols-sm-4 g-2">
                            <div v-for="(step, idx) in data.pipeline" :key="step.key" class="col">
                                <div class="icl-dash-funnel-step d-flex flex-column align-items-center justify-content-between gap-1">
                                    <span
                                        class="rounded-circle d-inline-flex align-items-center justify-content-center mb-1"
                                        style="width: 34px; height: 34px; background-color: #e6f2ea; color: #165b33;"
                                    >
                                        <i
                                            class="fa-solid"
                                            :class="[
                                                idx === 0 ? 'fa-cart-plus' : '',
                                                idx === 1 ? 'fa-file-invoice' : '',
                                                idx === 2 ? 'fa-circle-check' : '',
                                                idx === 3 ? 'fa-truck-fast' : '',
                                            ]"
                                            aria-hidden="true"
                                        ></i>
                                    </span>
                                    <div class="h5 fw-bold text-dark mb-0 tabular-nums">{{ step.count }}</div>
                                    <div class="text-secondary lh-sm" style="font-size: 0.74rem;">{{ step.label }}</div>
                                    <div class="fw-semibold text-primary tabular-nums" style="font-size: 0.72rem;">
                                        {{ step.key === 'cart' ? 'Aktif saat ini' : `${step.rate_percent}%` }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-6">
                    <div class="icl-dash-card h-100">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0">Pendapatan per Kategori</h2>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" @click="handleProductsNavigation">
                                Kelola Produk <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div v-if="data.category_mix.length === 0" class="small text-secondary py-3 text-center">
                            Belum ada transaksi terbayar pada rentang waktu ini.
                        </div>

                        <div v-else class="d-flex flex-column gap-2 small">
                            <div v-for="cat in data.category_mix" :key="cat.category_id">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="fw-medium text-dark text-truncate">{{ cat.name }}</span>
                                    <span class="tabular-nums text-secondary flex-shrink-0">
                                        <strong class="text-dark">{{ formatIdr(cat.revenue) }}</strong> &bull; {{ cat.percent }}%
                                    </span>
                                </div>
                                <div class="progress" style="height: 8px; background-color: #ecf2ec;">
                                    <div
                                        class="progress-bar rounded-pill"
                                        role="progressbar"
                                        :style="{ width: `${Math.max(4, cat.percent)}%`, backgroundColor: cat.color }"
                                        :aria-valuenow="cat.percent"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tables Row: Best Selling Products & Recent Orders -->
            <div class="row g-3">
                <div class="col-12 col-xl-5">
                    <div class="icl-dash-card h-100">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0">Produk Terlaris</h2>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" @click="handleProductsNavigation">
                                Lihat Semua <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div v-if="filteredTopProducts.length === 0" class="small text-secondary py-4 text-center">
                            Belum ada data penjualan produk pada rentang waktu ini.
                        </div>

                        <div v-else class="table-responsive">
                            <table class="table table-sm align-middle mb-0 small">
                                <thead class="text-secondary">
                                    <tr>
                                        <th>#</th>
                                        <th>Produk</th>
                                        <th class="text-end">Terjual</th>
                                        <th class="text-end">Pendapatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(prod, idx) in filteredTopProducts" :key="prod.product_id">
                                        <td class="text-secondary tabular-nums fw-semibold">{{ idx + 1 }}</td>
                                        <td class="icl-wrap-anywhere">
                                            <div class="d-flex align-items-center gap-2 min-w-0">
                                                <img
                                                    v-if="safeMediaUrl(prod.thumbnail_url)"
                                                    :src="safeMediaUrl(prod.thumbnail_url)"
                                                    :alt="prod.name"
                                                    class="rounded-2 border flex-shrink-0 object-fit-cover"
                                                    width="34"
                                                    height="34"
                                                />
                                                <span
                                                    v-else
                                                    class="rounded-2 bg-light border d-inline-flex align-items-center justify-content-center flex-shrink-0 text-primary"
                                                    style="width: 34px; height: 34px;"
                                                >
                                                    <i class="fa-solid fa-box" aria-hidden="true"></i>
                                                </span>
                                                <div class="min-w-0">
                                                    <div class="fw-semibold text-dark text-truncate" style="max-width: 170px;">{{ prod.name }}</div>
                                                    <div class="text-secondary" style="font-size: 0.72rem;">{{ prod.sku }} &bull; Stok: {{ prod.available_stock }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end tabular-nums fw-semibold">{{ prod.units_sold }}</td>
                                        <td class="text-end tabular-nums fw-bold text-dark">{{ formatIdr(prod.revenue) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-7">
                    <div class="icl-dash-card h-100">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0">Pesanan Terbaru</h2>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" @click="handleOrdersNavigation">
                                Lihat Semua <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                            </button>
                        </div>

                        <div v-if="filteredRecentOrders.length === 0" class="small text-secondary py-4 text-center">
                            Belum ada pesanan masuk yang cocok.
                        </div>

                        <div v-else class="table-responsive">
                            <table class="table table-sm align-middle mb-0 small">
                                <thead class="text-secondary">
                                    <tr>
                                        <th>Order</th>
                                        <th>Pelanggan</th>
                                        <th v-if="showStoreColumn">Toko</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th class="text-end">Waktu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="ord in filteredRecentOrders" :key="ord.id">
                                        <td class="fw-semibold text-primary tabular-nums text-nowrap">{{ ord.code }}</td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="icl-dash-avatar" aria-hidden="true">{{ customerInitials(ord.customer_name) }}</span>
                                                <span class="fw-medium text-dark text-truncate" style="max-width: 135px;">{{ ord.customer_name }}</span>
                                            </div>
                                        </td>
                                        <td v-if="showStoreColumn" class="text-secondary text-truncate" style="max-width: 120px;">
                                            {{ ord.store_name }}
                                        </td>
                                        <td class="tabular-nums fw-semibold text-dark text-nowrap">{{ formatIdr(ord.total) }}</td>
                                        <td>
                                            <span class="badge rounded-pill px-2 py-1 fw-semibold" :class="statusPillClass(ord.status)">
                                                {{ ord.status_label }}
                                            </span>
                                        </td>
                                        <td class="text-end text-secondary text-nowrap tabular-nums">{{ formatRelativeTime(ord.created_at) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Green Actionable Operational Callout Banner -->
            <div class="icl-dash-banner d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span
                        class="rounded-3 bg-white text-primary d-inline-flex align-items-center justify-content-center flex-shrink-0 shadow-sm"
                        style="width: 48px; height: 48px;"
                    >
                        <i class="fa-solid fa-chart-column fa-lg" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="text-uppercase fw-semibold opacity-75" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                            ANTREAN OPERASIONAL AKTIF
                        </div>
                        <div class="h5 fw-bold mb-1">
                            <template v-if="canViewPayments">
                                {{ data.alerts.pending_manual_verifications }} verifikasi bukti &bull;
                            </template>
                            {{ data.alerts.pending_fulfillment }} siap dikemas/kirim &bull;
                            {{ data.alerts.low_stock_variants }} SKU stok rendah
                        </div>
                        <div v-if="canViewPayments && data.alerts.needs_review_payments > 0" class="small opacity-90">
                            Perhatian: {{ data.alerts.needs_review_payments }} transaksi late settlement membutuhkan tinjauan admin.
                        </div>
                    </div>
                </div>

                <button type="button" class="btn btn-light text-primary fw-bold rounded-3 px-4 py-2 flex-shrink-0" @click="handleOrdersNavigation">
                    {{ bannerCtaLabel }}
                    <i class="fa-solid fa-arrow-right ms-2" aria-hidden="true"></i>
                </button>
            </div>
        </template>
    </div>
</template>
