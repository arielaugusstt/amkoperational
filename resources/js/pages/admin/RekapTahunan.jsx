import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
    CalendarRange, ChevronLeft, ChevronRight, Download, RefreshCw,
    TrendingUp, TrendingDown, Info, BarChart2, LineChart as LineChartIcon,
    Award, Store, Check
} from 'lucide-react';
import {
    ResponsiveContainer, LineChart, Line, BarChart, Bar, Cell,
    XAxis, YAxis, CartesianGrid, Tooltip, Legend
} from 'recharts';
import { formatRupiah } from '../../utils/formatters';
import { exportYearlyExcel } from '../../utils/yearlyExcelExporter';
import apiFetch from '../../utils/apiFetch';

const MONTH_KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
const MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const LINE_COLORS = [
    '#d97706', // amber-600
    '#059669', // emerald-600
    '#2563eb', // blue-600
    '#7c3aed', // violet-600
    '#e11d48', // rose-600
    '#0891b2', // cyan-600
];

const TOTAL_LINE_COLOR = '#0f172a'; // slate-900

const METRIC_TABS = [
    { key: 'omzet', label: 'Omzet' },
    { key: 'rata_harian', label: 'Rata-rata Harian' },
    { key: 'hari_lapor', label: 'Jumlah Hari Lapor' },
    { key: 'qris_tunai', label: 'QRIS vs Tunai' },
    { key: 'biaya', label: 'Biaya' },
];

function formatCompactRupiah(val) {
    if (val === null || val === undefined || Number.isNaN(Number(val))) return '–';
    const num = Number(val);
    const abs = Math.abs(num);
    if (abs >= 1_000_000_000) {
        return (num / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' M';
    }
    if (abs >= 1_000_000) {
        return (num / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
    }
    if (abs >= 1_000) {
        return (num / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' rb';
    }
    return num.toLocaleString('id-ID');
}

function calcMomPct(curr, prev) {
    if (curr === null || curr === undefined || prev === null || prev === undefined) return null;
    if (Number(prev) <= 0) return null;
    return ((Number(curr) - Number(prev)) / Number(prev)) * 100;
}

function CustomLineTooltip({ active, payload, label, prevMonthLookup }) {
    if (!active || !payload || payload.length === 0) return null;

    return (
        <div className="rounded-2xl border border-slate-200 bg-white/95 p-3 shadow-lg backdrop-blur-xs text-xs space-y-1.5 min-w-[210px]">
            <div className="font-black text-slate-800 border-b border-slate-100 pb-1">
                Bulan {label}
            </div>
            {payload.map((entry) => {
                const key = entry.dataKey;
                const val = entry.value;
                const prevVal = prevMonthLookup?.[key] ?? null;
                const mom = calcMomPct(val, prevVal);
                return (
                    <div key={key} className="flex items-center justify-between gap-3">
                        <div className="flex items-center space-x-1.5 min-w-0">
                            <span
                                className="inline-block h-2.5 w-2.5 rounded-full shrink-0"
                                style={{ backgroundColor: entry.color }}
                            />
                            <span className="font-bold text-slate-700 truncate">{entry.name}</span>
                        </div>
                        <div className="text-right shrink-0">
                            <div className="font-black text-slate-900 font-mono">
                                {val !== null && val !== undefined ? formatRupiah(val) : '–'}
                            </div>
                            {mom !== null && (
                                <div className={`text-[10px] font-bold ${mom >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                                    {mom >= 0 ? '+' : ''}{mom.toFixed(1)}% vs bln lalu
                                </div>
                            )}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

function CustomBarTooltip({ active, payload, label }) {
    if (!active || !payload || payload.length === 0) return null;
    const item = payload[0]?.payload;
    if (!item) return null;

    return (
        <div className="rounded-2xl border border-slate-200 bg-white/95 p-3 shadow-lg text-xs space-y-1">
            <div className="font-black text-slate-800">Bulan {label}</div>
            <div className="font-mono font-black text-amber-700 text-sm">
                {item.omzet !== null ? formatRupiah(item.omzet) : 'Belum ada data'}
            </div>
            {item.mom !== null && item.mom !== undefined && (
                <div className={`text-[11px] font-bold ${item.mom >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                    {item.mom >= 0 ? '+' : ''}{item.mom.toFixed(1)}% vs bulan lalu
                </div>
            )}
        </div>
    );
}

export default function RekapTahunan() {
    const currentYear = new Date().getFullYear();
    const [year, setYear] = useState(currentYear);
    const [yearlyData, setYearlyData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [exporting, setExporting] = useState(false);

    // Controls
    const [activeMetric, setActiveMetric] = useState('omzet');
    const [displayMode, setDisplayMode] = useState('nominal'); // 'nominal' | 'mom'
    const [blokFilter, setBlokFilter] = useState('all');
    const [showInactive, setShowInactive] = useState(true);

    // Chart Controls
    const [selectedChartStands, setSelectedChartStands] = useState([]);
    const [showTotalLine, setShowTotalLine] = useState(false);
    const chartSectionRef = useRef(null);

    const fetchYearlyData = async (targetYear) => {
        setLoading(true);
        setError('');
        try {
            const res = await apiFetch(`/api/admin/bi-yearly?year=${targetYear}`);
            const data = await res.json();
            if (!res.ok) {
                setError(data.message || 'Gagal memuat data Rekap Tahunan.');
                setYearlyData(null);
                return;
            }
            setYearlyData(data);
        } catch (err) {
            setError('Terjadi kesalahan koneksi saat memuat Rekap Tahunan.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchYearlyData(year);
    }, [year]);

    // Default chart stand selection -> R-1 (or first stand)
    useEffect(() => {
        const list = yearlyData?.outlets || [];
        if (list.length === 0) return;

        setSelectedChartStands((prev) => {
            const validPrev = prev.filter((id) => list.some((o) => o.stand_id === id));
            if (validPrev.length > 0) return validPrev;

            const r1 = list.find((o) => (o.kode_stand || '').toUpperCase() === 'R-1');
            return [r1 ? r1.stand_id : list[0].stand_id];
        });
    }, [yearlyData]);

    const allOutlets = yearlyData?.outlets || [];

    // Available blocks
    const availableBloks = useMemo(() => {
        const base = ['Blok 1', 'Blok 2', 'Blok 3'];
        const extra = [];
        allOutlets.forEach((o) => {
            if (o.blok_wa && !base.includes(o.blok_wa) && !extra.includes(o.blok_wa)) {
                extra.push(o.blok_wa);
            }
        });
        return [...base, ...extra];
    }, [allOutlets]);

    // Filtered outlets
    const filteredOutlets = useMemo(() => {
        return allOutlets.filter((o) => {
            if (!showInactive && !o.status_aktif) return false;
            if (blokFilter !== 'all' && o.blok_wa !== blokFilter) return false;
            return true;
        });
    }, [allOutlets, showInactive, blokFilter]);

    // Grouped by block for pivot table
    const groupedBlocks = useMemo(() => {
        const map = new Map();
        const groups = [];

        filteredOutlets.forEach((o) => {
            const blok = o.blok_wa || 'Lainnya';
            if (!map.has(blok)) {
                const grp = { blok, outlets: [] };
                map.set(blok, grp);
                groups.push(grp);
            }
            map.get(blok).outlets.push(o);
        });

        return groups;
    }, [filteredOutlets]);

    // Compute filtered totals per month & grand total
    const filteredTotals = useMemo(() => {
        const perMonth = {};
        let gtOmzet = 0;
        let gtHari = 0;
        let gtQris = 0;
        let gtTunai = 0;
        let gtBiaya = 0;
        let activeMonthCount = 0;

        MONTH_KEYS.forEach((mk) => {
            let omzet = 0;
            let hari = 0;
            let qris = 0;
            let tunai = 0;
            let biaya = 0;
            let hasAny = false;

            filteredOutlets.forEach((o) => {
                const c = o.monthly?.[mk];
                if (c) {
                    hasAny = true;
                    omzet += Number(c.omzet || 0);
                    hari += Number(c.hari_lapor || 0);
                    qris += Number(c.qris || 0);
                    tunai += Number(c.tunai || 0);
                    biaya += Number(c.biaya || 0);
                }
            });

            if (hasAny) {
                perMonth[mk] = {
                    omzet,
                    hari_lapor: hari,
                    rata_harian: hari > 0 ? Math.round(omzet / hari) : 0,
                    qris,
                    tunai,
                    biaya,
                };
                gtOmzet += omzet;
                gtHari += hari;
                gtQris += qris;
                gtTunai += tunai;
                gtBiaya += biaya;
                activeMonthCount++;
            } else {
                perMonth[mk] = null;
            }
        });

        // Best month overall
        let bestMonthIdx = null;
        let bestMonthOmzet = -1;
        MONTH_KEYS.forEach((mk, idx) => {
            const mt = perMonth[mk];
            if (mt && mt.omzet > bestMonthOmzet) {
                bestMonthOmzet = mt.omzet;
                bestMonthIdx = idx;
            }
        });

        return {
            perMonth,
            grand: {
                omzet: gtOmzet,
                hari_lapor: gtHari,
                rata_harian: gtHari > 0 ? Math.round(gtOmzet / gtHari) : 0,
                rata_bulanan: activeMonthCount > 0 ? Math.round(gtOmzet / activeMonthCount) : 0,
                qris: gtQris,
                tunai: gtTunai,
                biaya: gtBiaya,
                activeMonthCount,
                bestMonthLabel: bestMonthIdx !== null ? MONTH_LABELS[bestMonthIdx] : '–',
                bestMonthOmzet: bestMonthIdx !== null ? bestMonthOmzet : 0,
            },
        };
    }, [filteredOutlets]);

    // Helper: get numeric metric value from a monthly cell
    const getCellMetricValue = (cell, metric) => {
        if (!cell) return null;
        if (metric === 'omzet') return Number(cell.omzet ?? 0);
        if (metric === 'rata_harian') return Number(cell.rata_harian ?? 0);
        if (metric === 'hari_lapor') return Number(cell.hari_lapor ?? 0);
        if (metric === 'biaya') return Number(cell.biaya ?? 0);
        if (metric === 'qris_tunai') return Number(cell.qris ?? 0) + Number(cell.tunai ?? 0);
        return null;
    };

    // Format cell content for pivot table
    const renderCellContent = (cell, prevCell, metric, mode) => {
        if (!cell) {
            return <span className="text-slate-300">–</span>;
        }

        if (mode === 'mom') {
            const currVal = getCellMetricValue(cell, metric);
            const prevVal = getCellMetricValue(prevCell, metric);
            const pct = calcMomPct(currVal, prevVal);
            if (pct === null) {
                return <span className="text-slate-300">–</span>;
            }
            const isUp = pct > 0;
            const isDown = pct < 0;
            return (
                <span className={`inline-flex items-center font-mono font-bold text-[11px] ${isUp ? 'text-emerald-700' : isDown ? 'text-rose-600' : 'text-slate-500'}`}>
                    {isUp ? '+' : ''}{pct.toFixed(1)}%
                </span>
            );
        }

        if (metric === 'qris_tunai') {
            return (
                <div className="leading-tight font-mono text-[10px]">
                    <div className="text-indigo-700 font-bold" title={`QRIS: ${formatRupiah(cell.qris)}`}>
                        Q: {formatCompactRupiah(cell.qris)}
                    </div>
                    <div className="text-emerald-700 font-semibold" title={`Tunai: ${formatRupiah(cell.tunai)}`}>
                        T: {formatCompactRupiah(cell.tunai)}
                    </div>
                </div>
            );
        }

        if (metric === 'hari_lapor') {
            return <span className="font-mono font-bold">{Number(cell.hari_lapor || 0)} hr</span>;
        }

        const val = getCellMetricValue(cell, metric);
        return (
            <span className="font-mono" title={formatRupiah(val)}>
                {formatRupiah(val).replace(/^Rp\s*/, '')}
            </span>
        );
    };

    // Toggle stand selection for Line Chart (max 6)
    const toggleChartStand = (standId) => {
        setSelectedChartStands((prev) => {
            if (prev.includes(standId)) {
                return prev.filter((id) => id !== standId);
            }
            if (prev.length >= 6) {
                return [...prev.slice(1), standId];
            }
            return [...prev, standId];
        });
    };

    // Clicking stand name in pivot table selects it on chart & scrolls softly
    const handleClickStandRow = (standId) => {
        setSelectedChartStands((prev) => {
            if (prev.includes(standId)) return prev;
            if (prev.length >= 6) return [...prev.slice(1), standId];
            return [...prev, standId];
        });
        chartSectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    // Prepare Line Chart Data
    const { lineChartData, lineSeries, prevLookupByMonth } = useMemo(() => {
        const selectedOutlets = selectedChartStands
            .map((id) => allOutlets.find((o) => o.stand_id === id))
            .filter(Boolean);

        const series = selectedOutlets.map((o, idx) => ({
            key: `stand_${o.stand_id}`,
            name: o.status_aktif ? o.kode_stand : `${o.kode_stand} (Tutup)`,
            color: LINE_COLORS[idx % LINE_COLORS.length],
            outlet: o,
        }));

        if (showTotalLine) {
            series.push({
                key: 'total_all',
                name: 'Total Semua Stand',
                color: TOTAL_LINE_COLOR,
                isTotal: true,
            });
        }

        const prevLookup = {};
        const data = MONTH_KEYS.map((mk, idx) => {
            const label = MONTH_LABELS[idx];
            const row = { month: label, monthNum: idx + 1 };
            prevLookup[label] = {};

            const prevMk = idx > 0 ? MONTH_KEYS[idx - 1] : null;

            series.forEach((s) => {
                if (s.isTotal) {
                    const mt = yearlyData?.totals_per_month?.[mk];
                    const prevMt = prevMk ? yearlyData?.totals_per_month?.[prevMk] : null;
                    row[s.key] = mt ? Number(mt.omzet) : null;
                    prevLookup[label][s.key] = prevMt ? Number(prevMt.omzet) : null;
                } else {
                    const c = s.outlet.monthly?.[mk];
                    const prevC = prevMk ? s.outlet.monthly?.[prevMk] : null;
                    row[s.key] = c ? Number(c.omzet) : null;
                    prevLookup[label][s.key] = prevC ? Number(prevC.omzet) : null;
                }
            });

            return row;
        });

        return { lineChartData: data, lineSeries: series, prevLookupByMonth: prevLookup };
    }, [selectedChartStands, allOutlets, showTotalLine, yearlyData]);

    // Prepare Bar Chart Data (Total Omzet per Bulan)
    const { barChartData, peakMonthNum } = useMemo(() => {
        let peakVal = -1;
        let peakM = null;

        const data = MONTH_KEYS.map((mk, idx) => {
            const mt = filteredTotals.perMonth[mk];
            const prevMt = idx > 0 ? filteredTotals.perMonth[MONTH_KEYS[idx - 1]] : null;
            const omzet = mt ? Number(mt.omzet) : null;
            if (omzet !== null && omzet > peakVal) {
                peakVal = omzet;
                peakM = idx + 1;
            }
            return {
                month: MONTH_LABELS[idx],
                monthNum: idx + 1,
                omzet,
                mom: calcMomPct(omzet, prevMt ? Number(prevMt.omzet) : null),
            };
        });

        return { barChartData: data, peakMonthNum: peakM };
    }, [filteredTotals]);

    // Export Excel Handler
    const handleExportExcel = async () => {
        if (!yearlyData || exporting) return;
        setExporting(true);
        try {
            const res = await apiFetch(`/api/admin/bi-yearly/daily?year=${year}`);
            const dailyData = await res.json();
            await exportYearlyExcel(yearlyData, dailyData?.rows || []);
        } catch (err) {
            console.error('Gagal export Rekap Tahunan:', err);
            setError('Gagal mengekspor Excel Rekap Tahunan.');
        } finally {
            setExporting(false);
        }
    };

    // Helper for Block Subtotal computation
    const computeBlockSubtotal = (outletsInBlok) => {
        const monthly = {};
        let totalOmzet = 0;
        let totalHari = 0;
        let totalQris = 0;
        let totalTunai = 0;
        let totalBiaya = 0;
        let monthsCount = 0;

        MONTH_KEYS.forEach((mk) => {
            let omzet = 0;
            let hari = 0;
            let qris = 0;
            let tunai = 0;
            let biaya = 0;
            let hasAny = false;

            outletsInBlok.forEach((o) => {
                const c = o.monthly?.[mk];
                if (c) {
                    hasAny = true;
                    omzet += Number(c.omzet || 0);
                    hari += Number(c.hari_lapor || 0);
                    qris += Number(c.qris || 0);
                    tunai += Number(c.tunai || 0);
                    biaya += Number(c.biaya || 0);
                }
            });

            if (hasAny) {
                monthly[mk] = {
                    omzet,
                    hari_lapor: hari,
                    rata_harian: hari > 0 ? Math.round(omzet / hari) : 0,
                    qris,
                    tunai,
                    biaya,
                };
                totalOmzet += omzet;
                totalHari += hari;
                totalQris += qris;
                totalTunai += tunai;
                totalBiaya += biaya;
                monthsCount++;
            } else {
                monthly[mk] = null;
            }
        });

        const baseGrandOmzet = filteredTotals.grand.omzet;
        return {
            monthly,
            total: {
                omzet: totalOmzet,
                hari_lapor: totalHari,
                rata_harian: totalHari > 0 ? Math.round(totalOmzet / totalHari) : 0,
                rata_bulanan: monthsCount > 0 ? Math.round(totalOmzet / monthsCount) : 0,
                qris: totalQris,
                tunai: totalTunai,
                biaya: totalBiaya,
                kontribusi_persen: baseGrandOmzet > 0 ? Number(((totalOmzet / baseGrandOmzet) * 100).toFixed(2)) : 0,
                monthsCount,
            },
        };
    };

    const renderSummaryCols = (totObj, monthsCount) => {
        if (activeMetric === 'hari_lapor') {
            const avgDays = monthsCount > 0 ? Math.round((totObj.hari_lapor || 0) / monthsCount) : 0;
            return {
                totalText: `${Number(totObj.hari_lapor || 0).toLocaleString('id-ID')} hr`,
                avgText: `${avgDays} hr`,
            };
        }
        if (activeMetric === 'rata_harian') {
            return {
                totalText: formatRupiah(totObj.rata_harian || 0).replace(/^Rp\s*/, ''),
                avgText: formatRupiah(totObj.rata_bulanan || 0).replace(/^Rp\s*/, ''),
            };
        }
        if (activeMetric === 'qris_tunai') {
            return {
                totalText: (
                    <div className="leading-tight font-mono text-[10px]">
                        <div className="text-indigo-700 font-bold">Q: {formatCompactRupiah(totObj.qris)}</div>
                        <div className="text-emerald-700 font-semibold">T: {formatCompactRupiah(totObj.tunai)}</div>
                    </div>
                ),
                avgText: formatCompactRupiah((totObj.qris || 0) + (totObj.tunai || 0)),
            };
        }
        if (activeMetric === 'biaya') {
            const avgBiaya = monthsCount > 0 ? Math.round((totObj.biaya || 0) / monthsCount) : 0;
            return {
                totalText: formatRupiah(totObj.biaya || 0).replace(/^Rp\s*/, ''),
                avgText: formatRupiah(avgBiaya).replace(/^Rp\s*/, ''),
            };
        }
        return {
            totalText: formatRupiah(totObj.omzet || 0).replace(/^Rp\s*/, ''),
            avgText: formatRupiah(totObj.rata_bulanan || 0).replace(/^Rp\s*/, ''),
        };
    };

    return (
        <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 space-y-6">
            {/* TOP HEADER & CONTROLS */}
            <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div>
                        <div className="flex items-center space-x-2">
                            <CalendarRange className="h-6 w-6 text-amber-600" />
                            <h2 className="text-xl sm:text-2xl font-black tracking-tight text-slate-900">
                                Rekap Tahunan <span className="text-amber-600 font-mono">{year}</span>
                            </h2>
                        </div>
                        <p className="text-xs sm:text-sm font-semibold text-slate-500 mt-0.5">
                            Pivot Bulanan Jan–Des per Stand, Grafik Pergerakan Omzet, & Export Excel Setahun
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {/* Year Selector */}
                        <div className="flex items-center rounded-2xl border border-slate-200 bg-slate-50 p-1">
                            <button
                                onClick={() => setYear((y) => Math.max(2020, y - 1))}
                                disabled={year <= 2020 || loading}
                                className="rounded-xl p-2 text-slate-600 hover:bg-white hover:text-amber-600 disabled:opacity-40 cursor-pointer transition"
                                title="Tahun Sebelumnya"
                            >
                                <ChevronLeft className="h-4 w-4" />
                            </button>
                            <span className="px-3 text-sm font-black font-mono text-slate-900 select-none">
                                {year}
                            </span>
                            <button
                                onClick={() => setYear((y) => Math.min(2100, y + 1))}
                                disabled={year >= 2100 || loading}
                                className="rounded-xl p-2 text-slate-600 hover:bg-white hover:text-amber-600 disabled:opacity-40 cursor-pointer transition"
                                title="Tahun Berikutnya"
                            >
                                <ChevronRight className="h-4 w-4" />
                            </button>
                        </div>

                        <button
                            onClick={() => fetchYearlyData(year)}
                            disabled={loading}
                            className="flex items-center space-x-1.5 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer"
                        >
                            <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin text-amber-600' : ''}`} />
                            <span>Refresh</span>
                        </button>

                        <button
                            onClick={handleExportExcel}
                            disabled={exporting || !yearlyData}
                            className="flex items-center space-x-1.5 rounded-2xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white shadow-xs hover:bg-emerald-700 active:scale-95 disabled:opacity-50 cursor-pointer"
                        >
                            <Download className="h-4 w-4" />
                            <span>{exporting ? 'Mengekspor...' : 'Export Excel Setahun'}</span>
                        </button>
                    </div>
                </div>

                {/* Metric Tabs */}
                <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {METRIC_TABS.map((tab) => (
                            <button
                                key={tab.key}
                                onClick={() => setActiveMetric(tab.key)}
                                className={`rounded-xl px-3 py-1.5 text-xs font-bold transition cursor-pointer ${
                                    activeMetric === tab.key
                                        ? 'bg-amber-600 text-white shadow-xs'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>

                    {/* Toggle Nominal vs Pertumbuhan MoM % */}
                    <div className="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5 text-xs font-bold">
                        <button
                            onClick={() => setDisplayMode('nominal')}
                            className={`rounded-lg px-3 py-1.5 transition cursor-pointer ${
                                displayMode === 'nominal'
                                    ? 'bg-white text-slate-900 shadow-xs'
                                    : 'text-slate-500 hover:text-slate-800'
                            }`}
                        >
                            Nominal
                        </button>
                        <button
                            onClick={() => setDisplayMode('mom')}
                            className={`rounded-lg px-3 py-1.5 transition cursor-pointer ${
                                displayMode === 'mom'
                                    ? 'bg-white text-amber-700 shadow-xs'
                                    : 'text-slate-500 hover:text-slate-800'
                            }`}
                        >
                            Pertumbuhan MoM %
                        </button>
                    </div>
                </div>

                {/* Metric note when != omzet */}
                {activeMetric !== 'omzet' && (
                    <div className="flex items-center space-x-2 rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs font-semibold text-amber-800">
                        <Info className="h-4 w-4 shrink-0 text-amber-600" />
                        <span>Data sebelum app dipakai hanya berisi omzet.</span>
                    </div>
                )}

                {/* Block filter + Show inactive checkbox */}
                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="text-[11px] font-black uppercase text-slate-400 mr-1">Blok:</span>
                        <button
                            onClick={() => setBlokFilter('all')}
                            className={`rounded-lg px-2.5 py-1 text-xs font-bold transition cursor-pointer ${
                                blokFilter === 'all'
                                    ? 'bg-slate-800 text-white'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            }`}
                        >
                            Semua
                        </button>
                        {availableBloks.map((blok) => (
                            <button
                                key={blok}
                                onClick={() => setBlokFilter(blok)}
                                className={`rounded-lg px-2.5 py-1 text-xs font-bold transition cursor-pointer ${
                                    blokFilter === blok
                                        ? 'bg-slate-800 text-white'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                }`}
                            >
                                {blok}
                            </button>
                        ))}
                    </div>

                    <label className="inline-flex items-center space-x-2 text-xs font-bold text-slate-700 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            checked={showInactive}
                            onChange={(e) => setShowInactive(e.target.checked)}
                            className="h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                        />
                        <span>Tampilkan stand nonaktif</span>
                    </label>
                </div>
            </div>

            {error && (
                <div className="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs font-bold text-rose-700">
                    {error}
                </div>
            )}

            {/* KPI SUMMARY CARDS */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div className="rounded-3xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                        Total Omzet {year}
                    </p>
                    <p className="mt-1 text-lg sm:text-xl font-black text-slate-900 font-mono">
                        {formatRupiah(filteredTotals.grand.omzet)}
                    </p>
                    <p className="mt-0.5 text-[11px] font-semibold text-slate-500">
                        {filteredOutlets.length} stand · {filteredTotals.grand.activeMonthCount} bln berdata
                    </p>
                </div>

                <div className="rounded-3xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                        Rata-rata / Bulan
                    </p>
                    <p className="mt-1 text-lg sm:text-xl font-black text-amber-700 font-mono">
                        {formatRupiah(filteredTotals.grand.rata_bulanan)}
                    </p>
                    <p className="mt-0.5 text-[11px] font-semibold text-slate-500">
                        Dari bulan yang ada laporannya
                    </p>
                </div>

                <div className="rounded-3xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                        Rata-rata Harian / Laporan
                    </p>
                    <p className="mt-1 text-lg sm:text-xl font-black text-indigo-700 font-mono">
                        {formatRupiah(filteredTotals.grand.rata_harian)}
                    </p>
                    <p className="mt-0.5 text-[11px] font-semibold text-slate-500">
                        {filteredTotals.grand.hari_lapor.toLocaleString('id-ID')} total hari lapor
                    </p>
                </div>

                <div className="rounded-3xl border border-emerald-200 bg-emerald-50/40 p-4 shadow-xs">
                    <div className="flex items-center space-x-1 text-[10px] font-black uppercase tracking-wider text-emerald-700">
                        <Award className="h-3.5 w-3.5" />
                        <span>Bulan Tertinggi</span>
                    </div>
                    <p className="mt-1 text-lg sm:text-xl font-black text-emerald-800 font-mono">
                        {filteredTotals.grand.bestMonthLabel}{' '}
                        <span className="text-sm">({formatCompactRupiah(filteredTotals.grand.bestMonthOmzet)})</span>
                    </p>
                    <p className="mt-0.5 text-[11px] font-semibold text-emerald-700/80">
                        {filteredTotals.grand.bestMonthOmzet > 0 ? formatRupiah(filteredTotals.grand.bestMonthOmzet) : 'Belum ada data'}
                    </p>
                </div>
            </div>

            {/* PIVOT TABLE */}
            <div className="rounded-3xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-5 py-4 border-b border-slate-100">
                    <div>
                        <h3 className="text-sm sm:text-base font-black text-slate-900">
                            Tabel Pivot Bulanan — {METRIC_TABS.find((t) => t.key === activeMetric)?.label}
                            {displayMode === 'mom' ? ' (Pertumbuhan MoM %)' : ''}
                        </h3>
                        <p className="text-[11px] font-semibold text-slate-500">
                            Klik nama stand untuk menampilkan garisnya pada grafik di bawah. Hijau = bulan terbaik, Merah = bulan terendah.
                        </p>
                    </div>
                    {loading && (
                        <span className="text-xs font-bold text-amber-600 animate-pulse">Memuat data...</span>
                    )}
                </div>

                <div className="overflow-x-auto max-h-[640px]">
                    <table className="w-full text-xs border-collapse">
                        <thead className="sticky top-0 z-20 bg-slate-900 text-white">
                            <tr>
                                <th className="sticky left-0 z-30 bg-slate-900 px-3 py-3 text-left font-black uppercase tracking-wider min-w-[180px] border-r border-slate-700">
                                    Stand
                                </th>
                                {MONTH_LABELS.map((label) => (
                                    <th
                                        key={label}
                                        className="px-2.5 py-3 text-right font-black uppercase tracking-wider min-w-[96px] border-r border-slate-800"
                                    >
                                        {label}
                                    </th>
                                ))}
                                <th className="px-3 py-3 text-right font-black uppercase tracking-wider min-w-[116px] bg-slate-800 border-r border-slate-700">
                                    {activeMetric === 'rata_harian' ? 'Rata/Hari' : 'Total'}
                                </th>
                                <th className="px-3 py-3 text-right font-black uppercase tracking-wider min-w-[106px] bg-slate-800 border-r border-slate-700">
                                    Rata-rata/bln
                                </th>
                                <th className="px-3 py-3 text-right font-black uppercase tracking-wider min-w-[82px] bg-slate-800">
                                    % Kontrib
                                </th>
                            </tr>
                        </thead>

                        <tbody className="divide-y divide-slate-100">
                            {!loading && groupedBlocks.length === 0 && (
                                <tr>
                                    <td colSpan={16} className="px-4 py-10 text-center text-slate-400 font-bold">
                                        Tidak ada data stand untuk filter ini pada tahun {year}.
                                    </td>
                                </tr>
                            )}

                            {groupedBlocks.map((grp) => {
                                const sub = computeBlockSubtotal(grp.outlets);
                                const subSummary = renderSummaryCols(sub.total, sub.total.monthsCount);

                                return (
                                    <React.Fragment key={grp.blok}>
                                        {/* Block Header */}
                                        <tr className="bg-amber-50/70">
                                            <td
                                                colSpan={16}
                                                className="sticky left-0 px-3 py-1.5 text-[11px] font-black uppercase tracking-wider text-amber-800"
                                            >
                                                {grp.blok} ({grp.outlets.length} Stand)
                                            </td>
                                        </tr>

                                        {grp.outlets.map((outlet) => {
                                            const isSelectedInChart = selectedChartStands.includes(outlet.stand_id);
                                            const monthsCount = MONTH_KEYS.filter((mk) => outlet.monthly?.[mk] !== null && outlet.monthly?.[mk] !== undefined).length;
                                            const summaryCols = renderSummaryCols(outlet.total || {}, monthsCount);
                                            const contribPct = filteredTotals.grand.omzet > 0
                                                ? ((Number(outlet.total?.omzet || 0) / filteredTotals.grand.omzet) * 100).toFixed(1)
                                                : '0.0';
                                            const showHeatmap = displayMode === 'nominal'
                                                && (activeMetric === 'omzet' || activeMetric === 'rata_harian')
                                                && outlet.best_month !== null
                                                && outlet.worst_month !== null
                                                && outlet.best_month !== outlet.worst_month;

                                            return (
                                                <tr
                                                    key={outlet.stand_id}
                                                    className={`hover:bg-amber-50/30 transition ${!outlet.status_aktif ? 'bg-slate-50/50' : 'bg-white'}`}
                                                >
                                                    <td
                                                        onClick={() => handleClickStandRow(outlet.stand_id)}
                                                        className={`sticky left-0 z-10 px-3 py-2.5 border-r border-slate-200 cursor-pointer group ${
                                                            !outlet.status_aktif ? 'bg-slate-50' : 'bg-white'
                                                        } group-hover:bg-amber-50/40`}
                                                        title="Klik untuk tampilkan di grafik"
                                                    >
                                                        <div className="flex items-center justify-between gap-1.5">
                                                            <div className="min-w-0">
                                                                <div className="flex items-center gap-1.5">
                                                                    <span className={`font-black truncate ${isSelectedInChart ? 'text-amber-700' : 'text-slate-900'} group-hover:text-amber-700`}>
                                                                        {outlet.kode_stand}
                                                                    </span>
                                                                    {!outlet.status_aktif && (
                                                                        <span className="rounded-md bg-slate-200 px-1.5 py-0.5 text-[9px] font-black uppercase text-slate-600 shrink-0">
                                                                            Tutup
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <div className="text-[10px] font-medium text-slate-500 truncate max-w-[155px]">
                                                                    {outlet.nama_stand}
                                                                </div>
                                                            </div>
                                                            {isSelectedInChart && (
                                                                <span className="h-2 w-2 rounded-full bg-amber-500 shrink-0" title="Terpilih di grafik" />
                                                            )}
                                                        </div>
                                                    </td>

                                                    {MONTH_KEYS.map((mk, idx) => {
                                                        const mNum = idx + 1;
                                                        const cell = outlet.monthly?.[mk] || null;
                                                        const prevCell = idx > 0 ? (outlet.monthly?.[MONTH_KEYS[idx - 1]] || null) : null;

                                                        let cellBg = '';
                                                        if (showHeatmap && cell) {
                                                            if (mNum === outlet.best_month) {
                                                                cellBg = 'bg-emerald-50/90 text-emerald-900 font-bold';
                                                            } else if (mNum === outlet.worst_month) {
                                                                cellBg = 'bg-rose-50/90 text-rose-900 font-bold';
                                                            }
                                                        }

                                                        return (
                                                            <td
                                                                key={mk}
                                                                className={`px-2.5 py-2.5 text-right border-r border-slate-100 whitespace-nowrap ${cellBg}`}
                                                            >
                                                                {renderCellContent(cell, prevCell, activeMetric, displayMode)}
                                                            </td>
                                                        );
                                                    })}

                                                    <td className="px-3 py-2.5 text-right font-mono font-black text-slate-900 bg-slate-50/70 border-r border-slate-200 whitespace-nowrap">
                                                        {summaryCols.totalText}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right font-mono font-semibold text-slate-700 bg-slate-50/40 border-r border-slate-200 whitespace-nowrap">
                                                        {summaryCols.avgText}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right font-mono font-bold text-amber-700 bg-slate-50/40 whitespace-nowrap">
                                                        {contribPct}%
                                                    </td>
                                                </tr>
                                            );
                                        })}

                                        {/* Block Subtotal Row */}
                                        <tr className="bg-slate-100/90 font-bold text-slate-800 border-t border-slate-200">
                                            <td className="sticky left-0 z-10 bg-slate-100 px-3 py-2.5 font-black text-slate-800 border-r border-slate-200">
                                                Subtotal {grp.blok}
                                            </td>
                                            {MONTH_KEYS.map((mk, idx) => {
                                                const cell = sub.monthly[mk];
                                                const prevCell = idx > 0 ? sub.monthly[MONTH_KEYS[idx - 1]] : null;
                                                return (
                                                    <td key={mk} className="px-2.5 py-2.5 text-right border-r border-slate-200/70 whitespace-nowrap">
                                                        {renderCellContent(cell, prevCell, activeMetric, displayMode)}
                                                    </td>
                                                );
                                            })}
                                            <td className="px-3 py-2.5 text-right font-mono font-black text-slate-900 border-r border-slate-200 whitespace-nowrap">
                                                {subSummary.totalText}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono font-bold text-slate-700 border-r border-slate-200 whitespace-nowrap">
                                                {subSummary.avgText}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono font-black text-amber-700 whitespace-nowrap">
                                                {sub.total.kontribusi_persen.toFixed(1)}%
                                            </td>
                                        </tr>
                                    </React.Fragment>
                                );
                            })}
                        </tbody>

                        {/* GRAND TOTAL ROW */}
                        {filteredOutlets.length > 0 && (() => {
                            const gtSummary = renderSummaryCols(filteredTotals.grand, filteredTotals.grand.activeMonthCount);
                            return (
                                <tfoot className="sticky bottom-0 z-20">
                                    <tr className="bg-amber-600 text-white font-black">
                                        <td className="sticky left-0 z-30 bg-amber-600 px-3 py-3 uppercase tracking-wider border-r border-amber-500">
                                            TOTAL SEMUA STAND
                                        </td>
                                        {MONTH_KEYS.map((mk, idx) => {
                                            const cell = filteredTotals.perMonth[mk];
                                            const prevCell = idx > 0 ? filteredTotals.perMonth[MONTH_KEYS[idx - 1]] : null;
                                            if (!cell) {
                                                return (
                                                    <td key={mk} className="px-2.5 py-3 text-right border-r border-amber-500/60 text-amber-200">
                                                        –
                                                    </td>
                                                );
                                            }
                                            if (displayMode === 'mom') {
                                                const pct = calcMomPct(
                                                    getCellMetricValue(cell, activeMetric),
                                                    getCellMetricValue(prevCell, activeMetric)
                                                );
                                                return (
                                                    <td key={mk} className="px-2.5 py-3 text-right font-mono border-r border-amber-500/60 whitespace-nowrap">
                                                        {pct === null ? '–' : `${pct > 0 ? '+' : ''}${pct.toFixed(1)}%`}
                                                    </td>
                                                );
                                            }
                                            if (activeMetric === 'qris_tunai') {
                                                return (
                                                    <td key={mk} className="px-2.5 py-2 text-right font-mono text-[10px] border-r border-amber-500/60 whitespace-nowrap">
                                                        <div>Q: {formatCompactRupiah(cell.qris)}</div>
                                                        <div className="text-amber-100">T: {formatCompactRupiah(cell.tunai)}</div>
                                                    </td>
                                                );
                                            }
                                            if (activeMetric === 'hari_lapor') {
                                                return (
                                                    <td key={mk} className="px-2.5 py-3 text-right font-mono border-r border-amber-500/60 whitespace-nowrap">
                                                        {cell.hari_lapor} hr
                                                    </td>
                                                );
                                            }
                                            const val = getCellMetricValue(cell, activeMetric);
                                            return (
                                                <td key={mk} className="px-2.5 py-3 text-right font-mono border-r border-amber-500/60 whitespace-nowrap" title={formatRupiah(val)}>
                                                    {formatRupiah(val).replace(/^Rp\s*/, '')}
                                                </td>
                                            );
                                        })}
                                        <td className="px-3 py-3 text-right font-mono border-r border-amber-500 bg-amber-700 whitespace-nowrap">
                                            {gtSummary.totalText}
                                        </td>
                                        <td className="px-3 py-3 text-right font-mono border-r border-amber-500 bg-amber-700 whitespace-nowrap">
                                            {gtSummary.avgText}
                                        </td>
                                        <td className="px-3 py-3 text-right font-mono bg-amber-700 whitespace-nowrap">
                                            {filteredTotals.grand.omzet > 0 ? '100.0%' : '0.0%'}
                                        </td>
                                    </tr>
                                </tfoot>
                            );
                        })()}
                    </table>
                </div>
            </div>

            {/* CHARTS SECTION */}
            <div ref={chartSectionRef} className="space-y-6">
                {/* 1. LINE CHART: Pergerakan Omzet Bulanan */}
                <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div>
                            <div className="flex items-center space-x-2">
                                <LineChartIcon className="h-5 w-5 text-amber-600" />
                                <h3 className="text-base font-black text-slate-900">
                                    Pergerakan Omzet Bulanan ({year})
                                </h3>
                            </div>
                            <p className="text-xs font-semibold text-slate-500">
                                Pilih hingga 6 stand untuk membandingkan tren Jan–Des. Bulan tanpa data tidak digambar.
                            </p>
                        </div>

                        <label className="inline-flex items-center space-x-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-800 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                checked={showTotalLine}
                                onChange={(e) => setShowTotalLine(e.target.checked)}
                                className="h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-500"
                            />
                            <span>Garis Total Semua Stand</span>
                        </label>
                    </div>

                    {/* Multi-select Stand Chips */}
                    <div className="flex flex-wrap gap-1.5">
                        {allOutlets.map((o) => {
                            const idx = selectedChartStands.indexOf(o.stand_id);
                            const selected = idx !== -1;
                            const color = selected ? LINE_COLORS[idx % LINE_COLORS.length] : null;
                            return (
                                <button
                                    key={o.stand_id}
                                    onClick={() => toggleChartStand(o.stand_id)}
                                    className={`inline-flex items-center space-x-1.5 rounded-full px-3 py-1 text-xs font-bold border transition cursor-pointer ${
                                        selected
                                            ? 'text-white border-transparent shadow-xs'
                                            : 'bg-white text-slate-600 border-slate-200 hover:border-amber-400 hover:text-amber-700'
                                    }`}
                                    style={selected ? { backgroundColor: color } : undefined}
                                >
                                    {selected && <Check className="h-3 w-3 stroke-[3]" />}
                                    <span>{o.kode_stand}</span>
                                    {!o.status_aktif && (
                                        <span className={`text-[9px] uppercase ${selected ? 'text-white/80' : 'text-slate-400'}`}>
                                            (Tutup)
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    <div className="h-[320px] sm:h-[360px] w-full pt-2">
                        <ResponsiveContainer width="100%" height="100%">
                            <LineChart data={lineChartData} margin={{ top: 10, right: 16, left: 4, bottom: 5 }}>
                                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                                <XAxis
                                    dataKey="month"
                                    tick={{ fontSize: 11, fontWeight: 700, fill: '#475569' }}
                                    axisLine={{ stroke: '#cbd5e1' }}
                                />
                                <YAxis
                                    tickFormatter={formatCompactRupiah}
                                    tick={{ fontSize: 11, fontWeight: 700, fill: '#475569' }}
                                    axisLine={{ stroke: '#cbd5e1' }}
                                    width={62}
                                />
                                <Tooltip
                                    content={({ active, payload, label }) => (
                                        <CustomLineTooltip
                                            active={active}
                                            payload={payload}
                                            label={label}
                                            prevMonthLookup={prevLookupByMonth[label]}
                                        />
                                    )}
                                />
                                <Legend wrapperStyle={{ fontSize: '12px', fontWeight: 700 }} />
                                {lineSeries.map((s) => (
                                    <Line
                                        key={s.key}
                                        type="monotone"
                                        dataKey={s.key}
                                        name={s.name}
                                        stroke={s.color}
                                        strokeWidth={s.isTotal ? 3 : 2.5}
                                        strokeDasharray={s.isTotal ? '6 4' : undefined}
                                        dot={{ r: 3.5, strokeWidth: 2 }}
                                        activeDot={{ r: 6 }}
                                        connectNulls={false}
                                    />
                                ))}
                            </LineChart>
                        </ResponsiveContainer>
                    </div>
                </div>

                {/* 2. BAR CHART: Total Omzet per Bulan */}
                <div className="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div className="flex items-center space-x-2">
                                <BarChart2 className="h-5 w-5 text-emerald-600" />
                                <h3 className="text-base font-black text-slate-900">
                                    Total Omzet per Bulan ({year})
                                </h3>
                            </div>
                            <p className="text-xs font-semibold text-slate-500">
                                Akumulasi omzet seluruh stand per bulan ({blokFilter === 'all' ? 'Semua Blok' : blokFilter}). Batang hijau menandai bulan dengan omzet tertinggi.
                            </p>
                        </div>
                    </div>

                    <div className="h-[300px] sm:h-[340px] w-full pt-2">
                        <ResponsiveContainer width="100%" height="100%">
                            <BarChart data={barChartData} margin={{ top: 10, right: 16, left: 4, bottom: 5 }}>
                                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" vertical={false} />
                                <XAxis
                                    dataKey="month"
                                    tick={{ fontSize: 11, fontWeight: 700, fill: '#475569' }}
                                    axisLine={{ stroke: '#cbd5e1' }}
                                />
                                <YAxis
                                    tickFormatter={formatCompactRupiah}
                                    tick={{ fontSize: 11, fontWeight: 700, fill: '#475569' }}
                                    axisLine={{ stroke: '#cbd5e1' }}
                                    width={62}
                                />
                                <Tooltip content={<CustomBarTooltip />} />
                                <Bar dataKey="omzet" name="Total Omzet" radius={[10, 10, 0, 0]}>
                                    {barChartData.map((entry) => (
                                        <Cell
                                            key={entry.month}
                                            fill={entry.monthNum === peakMonthNum ? '#059669' : '#f59e0b'}
                                        />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                </div>
            </div>
        </div>
    );
}
