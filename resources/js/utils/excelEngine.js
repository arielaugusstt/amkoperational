import ExcelJS from 'exceljs';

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

function addDataSheet(wb, sheetName, data) {
    const ws = wb.addWorksheet(sheetName);
    if (!data || data.length === 0) return ws;

    const headers = Object.keys(data[0]);
    ws.columns = headers.map(h => ({
        header: h,
        key: h,
        width: Math.max(h.length + 4, 15),
    }));

    const headerRow = ws.getRow(1);
    headerRow.font = { bold: true };
    data.forEach(item => ws.addRow(item));
    return ws;
}

export async function downloadTemplate1(stands = [], spgList = []) {
    const wb = new ExcelJS.Workbook();

    // Sheet 1: Master_Stand
    const standData = stands.map(s => ({
        Kode_Stand: s.kode_stand,
        Nama_Stand: s.nama_stand,
        Wilayah_Laporan: s.wilayah_laporan,
        Blok_WA: s.blok_wa,
        Urutan_Tampil: s.urutan_tampil,
        Price_Tier: s.price_tier || 'all_outlet',
        Is_Premium: s.is_premium ? 'Ya' : 'Tidak',
        Punya_AMKopi: s.punya_amkopi ? 'Ya' : 'Tidak',
        Tampilkan_Csdng_WA: s.tampilkan_csdng_wa ? 'Ya' : 'Tidak',
        Tampilkan_PTT_WA: s.tampilkan_ptt_wa ? 'Ya' : 'Tidak',
        Status_Aktif: s.status_aktif ? 'Aktif' : 'Non-Aktif',
    }));
    addDataSheet(wb, 'Master_Stand', standData);

    // Sheet 2: Master_SPG (Note: PIN is masked/defaulted for template, no raw plain PINs exposed)
    const spgData = (spgList && spgList.length > 0)
        ? spgList.map(u => ({
            ID_SPG: u.id_spg || '',
            Nama_SPG: u.name,
            Username_Login: u.username,
            PIN_Baru_Default: '1234',
            Status_Aktif: u.status_aktif ? 'Aktif' : 'Non-Aktif',
        }))
        : [{
            ID_SPG: 'SPG-01',
            Nama_SPG: 'Contoh Nama SPG',
            Username_Login: 'spg1',
            PIN_Baru_Default: '1234',
            Status_Aktif: 'Aktif',
        }];
    addDataSheet(wb, 'Master_SPG', spgData);

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, 'Template1_Master_Outlet_dan_SPG.xlsx');
}

export async function downloadTemplate2(nominals = [], qtys = []) {
    const wb = new ExcelJS.Workbook();

    const nomData = nominals.map(n => ({
        Kode_Kategori: n.kode_kategori,
        Label_Input_Nominal: n.label_input_nominal,
        Keterangan_Bantu: n.keterangan_bantu || '',
        Urutan_Tampil: n.urutan,
        Status_Aktif: n.status_aktif ? 'Aktif' : 'Non-Aktif',
    }));
    addDataSheet(wb, 'Menu1_Kategori_Nominal', nomData);

    const qtyData = qtys.map(q => ({
        Kode_QTY_Menu1: q.kode_qty_menu1,
        Label_Input_QTY: q.label_input_qty,
        Urutan_Tampil: q.urutan,
        Status_Aktif: q.status_aktif ? 'Aktif' : 'Non-Aktif',
    }));
    addDataSheet(wb, 'Menu1_Item_QTY', qtyData);

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, 'Template2_Konfigurasi_Menu1.xlsx');
}

export async function downloadTemplate3(menu2Items = []) {
    const wb = new ExcelJS.Workbook();

    const getTier = (item, tier) => {
        const found = (item.prices || []).find(p => p.price_tier === tier);
        return found && found.price !== null ? found.price : '';
    };

    const rows = (menu2Items || []).map(item => ({
        Urutan: item.sort_order,
        Nama_Menu: item.name,
        Kelompok_Menu: item.menu_group,
        Kategori_Laporan: item.report_category,
        Kode_Gelas: item.cup_ingredient?.code || '',
        Harga_All_Outlet: getTier(item, 'all_outlet'),
        Harga_TP1: getTier(item, 'tp1'),
        Harga_PTC: getTier(item, 'ptc'),
        Harga_TP2: getTier(item, 'tp2'),
        Status_Aktif: item.is_active ? 'Aktif' : 'Non-Aktif',
    }));

    addDataSheet(wb, 'Menu_4Tier_Harga', rows);
    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, 'Template3_54_Menu_dan_4Tier_Harga.xlsx');
}

export async function downloadTemplate4(ingredients = [], baseRecipes = [], menu2Items = []) {
    const wb = new ExcelJS.Workbook();

    // Sheet 1: Master_Bahan_Baku
    const ingRows = (ingredients || []).map(ing => ({
        Urutan: ing.display_order,
        Kode_Bahan: ing.code,
        Nama_Bahan_Baku: ing.name,
        Kategori: ing.category,
        Dashboard_Tier: ing.dashboard_tier,
        Satuan_Dasar: ing.base_unit,
        Satuan_Konversi: ing.conversion_unit || '',
        Faktor_Konversi: ing.conversion_factor || '',
        Massa_Jenis: ing.density_g_per_ml || '',
        Catatan: ing.notes || '',
    }));
    addDataSheet(wb, 'Master_Bahan_Baku', ingRows);

    // Sheet 2: Base_Adonan
    const baseRows = (baseRecipes || []).map(b => ({
        Kode_Base: b.code,
        Nama_Base: b.name,
        Yield_ML: b.yield_ml,
    }));
    addDataSheet(wb, 'Base_Adonan', baseRows);

    // Sheet 3: Komposisi_Base_Adonan
    const baseCompRows = [];
    (baseRecipes || []).forEach(b => {
        (b.items || []).forEach(it => {
            baseCompRows.push({
                Kode_Base: b.code,
                Tipe_Komponen: it.child_base_recipe ? 'CHILD_BASE' : 'INGREDIENT',
                Kode_Komponen: it.ingredient?.code || it.child_base_recipe?.code || '',
                Nama_Komponen: it.ingredient?.name || it.child_base_recipe?.name || '',
                Takaran: it.quantity,
                Satuan: it.unit,
            });
        });
    });
    addDataSheet(wb, 'Komposisi_Base_Adonan', baseCompRows);

    // Sheet 4: Formula_Resep_Menu
    const formulaRows = [];
    (menu2Items || []).forEach(m => {
        (m.recipe_items || []).forEach(ri => {
            formulaRows.push({
                Urutan_Menu: m.sort_order,
                Nama_Menu: m.name,
                Kode_Gelas: m.cup_ingredient?.code || '',
                Tipe_Komponen: ri.base_recipe ? 'BASE_ADONAN' : 'INGREDIENT',
                Kode_Komponen: ri.base_recipe?.code || ri.ingredient?.code || '',
                Nama_Komponen: ri.base_recipe?.name || ri.ingredient?.name || '',
                Takaran: ri.quantity,
                Satuan: ri.input_unit,
            });
        });
    });
    addDataSheet(wb, 'Formula_Resep_Menu', formulaRows);

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, 'Template4_28_Bahan_7_Base_dan_54_Formula_BOM.xlsx');
}

export async function parseExcelFile(file) {
    const arrayBuffer = await file.arrayBuffer();
    const workbook = new ExcelJS.Workbook();
    await workbook.xlsx.load(arrayBuffer);
    const result = {};

    workbook.eachSheet((worksheet) => {
        const sheetName = worksheet.name;
        const rows = [];
        let headers = [];

        worksheet.eachRow((row, rowNumber) => {
            const values = Array.isArray(row.values) ? row.values.slice(1) : [];
            if (rowNumber === 1) {
                headers = values.map(v => (v !== null && v !== undefined ? String(v).trim() : ''));
            } else {
                const rowObj = {};
                let hasData = false;
                headers.forEach((h, idx) => {
                    if (h) {
                        let val = values[idx];
                        if (val && typeof val === 'object') {
                            if (val.result !== undefined) {
                                val = val.result;
                            } else if (val.richText) {
                                val = val.richText.map(t => t.text).join('');
                            } else if (val.text) {
                                val = val.text;
                            }
                        }
                        if (val !== undefined && val !== null && val !== '') {
                            hasData = true;
                        }
                        rowObj[h] = val ?? '';
                    }
                });
                if (hasData) {
                    rows.push(rowObj);
                }
            }
        });

        result[sheetName] = rows;
    });

    return result;
}

export async function exportComprehensiveReport(summary, standsProgress, tanggal, auditData = []) {
    const wb = new ExcelJS.Workbook();

    const rekapData = standsProgress.map(p => ({
        Kode_Stand: p.kode_stand,
        Nama_Stand: p.nama_stand,
        Wilayah: p.wilayah,
        Blok_WA: p.blok_wa,
        Status_Menu1: p.m1_status,
        Total_Penjualan_Menu1: p.m1_total,
        QRIS: p.m1_data ? p.m1_data.nominal_qris : 0,
        Tunai: p.m1_data ? p.m1_data.nominal_tunai : 0,
        Biaya: p.m1_data ? p.m1_data.total_biaya : 0,
        Sisa_Setoran: p.m1_data ? p.m1_data.sisa_setoran_tunai : 0,
        Status_Menu2: p.m2_status,
        Grand_Total_Menu2: p.m2_total,
        Status_Menu3: p.m3_status,
    }));
    addDataSheet(wb, 'Rekap_Operasional', rekapData);

    if (auditData && auditData.length > 0) {
        const auditRows = auditData.map(a => ({
            Kode_Bahan: a.kode_bahan || a.code,
            Nama_Bahan_Baku: a.nama_bahan_baku || a.name,
            Satuan: a.satuan || a.base_unit,
            Pemakaian_Teoritis_Menu2: a.teoritis ?? a.quantity,
            Pemakaian_Aktual_Menu3: a.aktual,
            Selisih_Aktual_Min_Teoritis: a.selisih,
            Deviasi_Persen: a.deviasi_percent + '%',
            Status_Audit: a.status,
        }));
        addDataSheet(wb, 'Audit_Reverse_Resep', auditRows);
    }

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, `Laporan_Operasional_AMK_${tanggal}.xlsx`);
}

export async function exportAuditReport(auditData, tanggal, standNama = 'Semua Stand') {
    const wb = new ExcelJS.Workbook();
    const rows = (auditData || []).map(a => ({
        Kode_Bahan: a.kode_bahan || a.code,
        Nama_Bahan_Baku: a.nama_bahan_baku || a.name,
        Kategori: a.category || '',
        Tier: a.dashboard_tier || '',
        Satuan: a.satuan || a.base_unit,
        Pemakaian_Teoritis_Menu2: a.teoritis ?? a.quantity,
        Konversi_Sekunder: a.converted_quantity ? `${a.converted_quantity} ${a.conversion_unit}` : '-',
        Pemakaian_Aktual_Menu3: a.aktual,
        Selisih: a.selisih,
        Deviasi_Persen: a.deviasi_percent + '%',
        Status_Audit: a.status,
    }));
    addDataSheet(wb, 'Audit_Reverse_Resep', rows);

    const buffer = await wb.xlsx.writeBuffer();
    triggerDownload(buffer, `Audit_Reverse_Resep_${tanggal}_${standNama.replace(/\s+/g, '_')}.xlsx`);
}
