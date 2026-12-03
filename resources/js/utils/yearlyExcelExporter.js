import ExcelJS from 'exceljs';

const MONTH_KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
const MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const thinBorder = {
    top: { style: 'thin', color: { argb: 'FFE2E8F0' } },
    left: { style: 'thin', color: { argb: 'FFE2E8F0' } },
    bottom: { style: 'thin', color: { argb: 'FFE2E8F0' } },
    right: { style: 'thin', color: { argb: 'FFE2E8F0' } },
};

function triggerDownload(buffer, filename) {
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

function groupOutletsByBlock(outlets) {
    const groups = [];
    const map = new Map();

    (outlets || []).forEach((o) => {
        const blok = o.blok_wa || 'Lainnya';
        if (!map.has(blok)) {
            const grp = { blok, outlets: [] };
            map.set(blok, grp);
            groups.push(grp);
        }
        map.get(blok).outlets.push(o);
    });

    return groups;
}

function formatStandLabel(outlet) {
    const base = `${outlet.kode_stand} — ${outlet.nama_stand}`;
    return outlet.status_aktif ? base : `${base} (Tutup)`;
}

function styleHeaderRow(row, colCount) {
    row.height = 24;
    for (let c = 1; c <= colCount; c++) {
        const cell = row.getCell(c);
        cell.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 10 };
        cell.fill = {
            type: 'pattern',
            pattern: 'solid',
            fgColor: { argb: 'FF1E293B' },
        };
        cell.alignment = {
            vertical: 'middle',
            horizontal: c === 1 ? 'left' : 'right',
        };
        cell.border = thinBorder;
    }
}

function styleDataRow(row, colCount, options = {}) {
    const {
        isSubtotal = false,
        isGrandTotal = false,
        isInactive = false,
        numberCols = [],
        percentCols = [],
        signedPercentCols = [],
    } = options;

    row.height = isGrandTotal ? 24 : isSubtotal ? 21 : 19;

    for (let c = 1; c <= colCount; c++) {
        const cell = row.getCell(c);
        cell.border = thinBorder;
        cell.alignment = {
            vertical: 'middle',
            horizontal: c === 1 ? 'left' : 'right',
        };

        if (isGrandTotal) {
            cell.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 10 };
            cell.fill = {
                type: 'pattern',
                pattern: 'solid',
                fgColor: { argb: 'FFD97706' },
            };
        } else if (isSubtotal) {
            cell.font = { bold: true, color: { argb: 'FF1E293B' }, size: 10 };
            cell.fill = {
                type: 'pattern',
                pattern: 'solid',
                fgColor: { argb: 'FFF1F5F9' },
            };
        } else if (isInactive) {
            cell.font = { italic: true, color: { argb: 'FF64748B' }, size: 10 };
        } else {
            cell.font = { color: { argb: 'FF0F172A' }, size: 10 };
        }

        if (cell.value !== null && cell.value !== undefined && cell.value !== '') {
            if (numberCols.includes(c)) {
                cell.numFmt = '#,##0';
            } else if (percentCols.includes(c)) {
                cell.numFmt = '0.00%';
            } else if (signedPercentCols.includes(c)) {
                cell.numFmt = '+0.0%;-0.0%;0.0%';
                if (!isGrandTotal && !isSubtotal) {
                    if (typeof cell.value === 'number' && cell.value > 0) {
                        cell.font = { bold: true, color: { argb: 'FF047857' }, size: 10 };
                    } else if (typeof cell.value === 'number' && cell.value < 0) {
                        cell.font = { bold: true, color: { argb: 'FFBE123C' }, size: 10 };
                    }
                }
            }
        }
    }
}

function setPivotColumnWidths(ws, widths) {
    widths.forEach((w, idx) => {
        ws.getColumn(idx + 1).width = w;
    });
}

function buildPivotSheet(wb, sheetName, yearlyData, mode) {
    const ws = wb.addWorksheet(sheetName);
    const outlets = yearlyData?.outlets || [];
    const totalsPerMonth = yearlyData?.totals_per_month || {};
    const grandTotal = yearlyData?.grand_total || {};
    const grandTotalOmzet = Number(grandTotal.omzet || 0);
    const groups = groupOutletsByBlock(outlets);

    let summaryHeaders;
    if (mode === 'omzet') {
        summaryHeaders = ['Total', 'Rata-rata/bln', '% Kontribusi'];
    } else if (mode === 'rata_harian') {
        summaryHeaders = ['Rata-rata Harian', 'Rata-rata/bln', '% Kontribusi'];
    } else {
        summaryHeaders = ['Total Hari', 'Rata-rata/bln', '% Kontribusi'];
    }

    const headers = ['Stand', ...MONTH_LABELS, ...summaryHeaders];
    const colCount = headers.length;
    const numberCols = [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];
    const percentCols = [16];

    const headerRow = ws.addRow(headers);
    styleHeaderRow(headerRow, colCount);

    groups.forEach((grp) => {
        grp.outlets.forEach((outlet) => {
            const monthValues = MONTH_KEYS.map((mk) => {
                const cell = outlet.monthly?.[mk];
                if (!cell) return null;
                if (mode === 'omzet') return Number(cell.omzet ?? 0);
                if (mode === 'rata_harian') return Number(cell.rata_harian ?? 0);
                return Number(cell.hari_lapor ?? 0);
            });

            const monthsWithData = MONTH_KEYS.filter((mk) => outlet.monthly?.[mk] !== null && outlet.monthly?.[mk] !== undefined).length;
            let colTotal = 0;
            let colAvg = 0;

            if (mode === 'omzet') {
                colTotal = Number(outlet.total?.omzet || 0);
                colAvg = Number(outlet.total?.rata_bulanan || 0);
            } else if (mode === 'rata_harian') {
                colTotal = Number(outlet.total?.rata_harian || 0);
                const validMonthlyAvgs = monthValues.filter((v) => v !== null);
                colAvg = validMonthlyAvgs.length > 0
                    ? Math.round(validMonthlyAvgs.reduce((a, b) => a + b, 0) / validMonthlyAvgs.length)
                    : 0;
            } else {
                colTotal = Number(outlet.total?.hari_lapor || 0);
                colAvg = monthsWithData > 0 ? Math.round(colTotal / monthsWithData) : 0;
            }

            const contrib = grandTotalOmzet > 0
                ? Number(outlet.total?.omzet || 0) / grandTotalOmzet
                : 0;

            const r = ws.addRow([
                formatStandLabel(outlet),
                ...monthValues,
                colTotal > 0 ? colTotal : null,
                colAvg > 0 ? colAvg : null,
                contrib,
            ]);

            styleDataRow(r, colCount, {
                isInactive: !outlet.status_aktif,
                numberCols,
                percentCols,
            });
        });

        // Block subtotal row
        let blokOmzet = 0;
        let blokHari = 0;
        let blokMonthsWithData = 0;

        const blokMonthValues = MONTH_KEYS.map((mk) => {
            let sumOmzet = 0;
            let sumHari = 0;
            let hasAny = false;

            grp.outlets.forEach((o) => {
                const cell = o.monthly?.[mk];
                if (cell) {
                    hasAny = true;
                    sumOmzet += Number(cell.omzet || 0);
                    sumHari += Number(cell.hari_lapor || 0);
                }
            });

            if (!hasAny) return null;
            blokMonthsWithData++;
            blokOmzet += sumOmzet;
            blokHari += sumHari;

            if (mode === 'omzet') return sumOmzet;
            if (mode === 'rata_harian') return sumHari > 0 ? Math.round(sumOmzet / sumHari) : null;
            return sumHari;
        });

        let subTotal = null;
        let subAvg = null;
        if (blokMonthsWithData > 0) {
            if (mode === 'omzet') {
                subTotal = blokOmzet;
                subAvg = Math.round(blokOmzet / blokMonthsWithData);
            } else if (mode === 'rata_harian') {
                subTotal = blokHari > 0 ? Math.round(blokOmzet / blokHari) : null;
                const validSub = blokMonthValues.filter((v) => v !== null);
                subAvg = validSub.length > 0
                    ? Math.round(validSub.reduce((a, b) => a + b, 0) / validSub.length)
                    : null;
            } else {
                subTotal = blokHari;
                subAvg = Math.round(blokHari / blokMonthsWithData);
            }
        }

        const blokContrib = grandTotalOmzet > 0 ? blokOmzet / grandTotalOmzet : 0;
        const subRow = ws.addRow([
            `Subtotal ${grp.blok}`,
            ...blokMonthValues,
            subTotal,
            subAvg,
            blokContrib,
        ]);
        styleDataRow(subRow, colCount, {
            isSubtotal: true,
            numberCols,
            percentCols,
        });
    });

    // Grand total row
    let grandMonthsWithData = 0;
    const grandMonthValues = MONTH_KEYS.map((mk) => {
        const mt = totalsPerMonth[mk];
        if (!mt) return null;
        grandMonthsWithData++;
        if (mode === 'omzet') return Number(mt.omzet || 0);
        if (mode === 'rata_harian') return Number(mt.rata_harian || 0);
        return Number(mt.hari_lapor || 0);
    });

    let gtTotal = null;
    let gtAvg = null;
    if (grandMonthsWithData > 0) {
        if (mode === 'omzet') {
            gtTotal = Number(grandTotal.omzet || 0);
            gtAvg = Math.round(gtTotal / grandMonthsWithData);
        } else if (mode === 'rata_harian') {
            gtTotal = Number(grandTotal.rata_harian || 0);
            const validGt = grandMonthValues.filter((v) => v !== null);
            gtAvg = validGt.length > 0
                ? Math.round(validGt.reduce((a, b) => a + b, 0) / validGt.length)
                : null;
        } else {
            gtTotal = Number(grandTotal.hari_lapor || 0);
            gtAvg = Math.round(gtTotal / grandMonthsWithData);
        }
    }

    const totalRow = ws.addRow([
        'TOTAL SEMUA STAND',
        ...grandMonthValues,
        gtTotal,
        gtAvg,
        grandTotalOmzet > 0 ? 1 : 0,
    ]);
    styleDataRow(totalRow, colCount, {
        isGrandTotal: true,
        numberCols,
        percentCols,
    });

    ws.views = [{ state: 'frozen', xSplit: 1, ySplit: 1 }];
    setPivotColumnWidths(ws, [28, 14, 14, 14, 14, 14, 14, 14, 14, 14, 14, 14, 14, 17, 16, 14]);
}

function buildMomSheet(wb, yearlyData) {
    const ws = wb.addWorksheet('Pertumbuhan MoM');
    const outlets = yearlyData?.outlets || [];
    const totalsPerMonth = yearlyData?.totals_per_month || {};
    const groups = groupOutletsByBlock(outlets);

    const headers = ['Stand', ...MONTH_LABELS, 'Rata-rata MoM'];
    const colCount = headers.length;
    const signedPercentCols = [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14];

    const headerRow = ws.addRow(headers);
    styleHeaderRow(headerRow, colCount);

    const computeMomArray = (getVal) => {
        const moms = [];
        for (let i = 0; i < 12; i++) {
            if (i === 0) {
                moms.push(null);
                continue;
            }
            const curr = getVal(MONTH_KEYS[i]);
            const prev = getVal(MONTH_KEYS[i - 1]);
            if (curr === null || prev === null || prev <= 0) {
                moms.push(null);
            } else {
                moms.push((curr - prev) / prev);
            }
        }
        const valid = moms.filter((v) => v !== null);
        const avg = valid.length > 0 ? valid.reduce((a, b) => a + b, 0) / valid.length : null;
        return { moms, avg };
    };

    groups.forEach((grp) => {
        grp.outlets.forEach((outlet) => {
            const { moms, avg } = computeMomArray((mk) => {
                const c = outlet.monthly?.[mk];
                return c ? Number(c.omzet || 0) : null;
            });

            const r = ws.addRow([formatStandLabel(outlet), ...moms, avg]);
            styleDataRow(r, colCount, {
                isInactive: !outlet.status_aktif,
                signedPercentCols,
            });
        });

        const { moms: subMoms, avg: subAvg } = computeMomArray((mk) => {
            let sum = 0;
            let hasAny = false;
            grp.outlets.forEach((o) => {
                const c = o.monthly?.[mk];
                if (c) {
                    hasAny = true;
                    sum += Number(c.omzet || 0);
                }
            });
            return hasAny ? sum : null;
        });

        const subRow = ws.addRow([`Subtotal ${grp.blok}`, ...subMoms, subAvg]);
        styleDataRow(subRow, colCount, {
            isSubtotal: true,
            signedPercentCols,
        });
    });

    const { moms: gtMoms, avg: gtAvg } = computeMomArray((mk) => {
        const mt = totalsPerMonth[mk];
        return mt ? Number(mt.omzet || 0) : null;
    });

    const totalRow = ws.addRow(['TOTAL SEMUA STAND', ...gtMoms, gtAvg]);
    styleDataRow(totalRow, colCount, {
        isGrandTotal: true,
        signedPercentCols,
    });

    ws.views = [{ state: 'frozen', xSplit: 1, ySplit: 1 }];
    setPivotColumnWidths(ws, [28, 12, 12, 12, 12, 12, 12, 12, 12, 12, 12, 12, 12, 15]);
}

function buildDailySheet(wb, dailyRows) {
    const ws = wb.addWorksheet('Data Harian');
    const headers = ['Tanggal', 'Kode Stand', 'Nama Stand', 'Omzet', 'QRIS', 'Tunai', 'Biaya'];
    const colCount = headers.length;

    const headerRow = ws.addRow(headers);
    styleHeaderRow(headerRow, colCount);
    headerRow.getCell(2).alignment = { vertical: 'middle', horizontal: 'left' };
    headerRow.getCell(3).alignment = { vertical: 'middle', horizontal: 'left' };

    (dailyRows || []).forEach((row) => {
        const r = ws.addRow([
            row.tanggal,
            row.kode_stand,
            row.nama_stand,
            Number(row.omzet || 0),
            Number(row.qris || 0),
            Number(row.tunai || 0),
            Number(row.biaya || 0),
        ]);
        styleDataRow(r, colCount, {
            numberCols: [4, 5, 6, 7],
        });
        r.getCell(2).alignment = { vertical: 'middle', horizontal: 'left' };
        r.getCell(3).alignment = { vertical: 'middle', horizontal: 'left' };
    });

    ws.views = [{ state: 'frozen', xSplit: 0, ySplit: 1 }];
    setPivotColumnWidths(ws, [14, 14, 26, 16, 15, 15, 14]);
}

/**
 * Export full-year Rekap Tahunan workbook (5 sheets) using ExcelJS.
 */
export async function exportYearlyExcel(yearlyData, dailyRows = []) {
    const wb = new ExcelJS.Workbook();
    wb.creator = 'AMK Operational';
    wb.created = new Date();

    const year = yearlyData?.year || new Date().getFullYear();

    // Sheet 1: Omzet {tahun}
    buildPivotSheet(wb, `Omzet ${year}`, yearlyData, 'omzet');

    // Sheet 2: Rata-rata Harian
    buildPivotSheet(wb, 'Rata-rata Harian', yearlyData, 'rata_harian');

    // Sheet 3: Hari Lapor
    buildPivotSheet(wb, 'Hari Lapor', yearlyData, 'hari_lapor');

    // Sheet 4: Pertumbuhan MoM
    buildMomSheet(wb, yearlyData);

    // Sheet 5: Data Harian
    buildDailySheet(wb, dailyRows);

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, `Rekap Tahunan AMK ${year}.xlsx`);
}
