<?php
$isExcelExport = !empty($isExcelExport);
$hasPublicToken = !empty($kolab['share_enabled']) && !empty($kolab['share_token']);

$buildBastLink = function (array $grp) use ($kolab, $hasPublicToken): string {
    if (!empty($grp['bast_done'])) {
        return '';
    }
    $kode = urlencode((string)$grp['kode_paket']);
    $tujuan = urlencode((string)$grp['nama_tujuan']);
    if ($hasPublicToken) {
        return APP_URL . '/monitoring/' . urlencode((string)$kolab['share_token']) . '/cetakBast/' . $kode . '?tujuan=' . $tujuan;
    }
    return APP_URL . '/paket/cetakBast/' . $kode . '?tujuan=' . $tujuan;
};
?>
<?php if ($isExcelExport): ?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta charset="utf-8">
<style>
    table { border-collapse: collapse; font-family: Arial, sans-serif; font-size: 10pt; }
    th, td { border: 1px solid #94a3b8; padding: 6px 8px; vertical-align: middle; }
    th { background-color: #f1f5f9; font-weight: bold; text-align: center; }
    .paket-row td { background-color: #e2e8f0; font-weight: bold; text-align: left; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
</style>
</head>
<body>
<table>
    <thead>
        <tr>
            <th>SEKOLAH</th>
            <th>NAMA BARANG</th>
            <th>JUMLAH</th>
            <th>EKSPEDISI</th>
            <th>NOMOR RESI</th>
            <th>STATUS</th>
            <th>TINDAK LANJUT</th>
            <th>LINK BAST</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($groups)): ?>
            <tr><td colspan="8" class="center">Semua tujuan yang sudah 100% dipesan telah melengkapi Dokumentasi &amp; BAST.</td></tr>
        <?php else: ?>
            <?php
            $lastPaketId = null;
            foreach ($groups as $grp):
                if ($lastPaketId !== $grp['paket_id']):
                    $lastPaketId = $grp['paket_id'];
            ?>
                <tr class="paket-row">
                    <td colspan="8"><?= htmlspecialchars($grp['kode_paket'] . ' - ' . $grp['nama_paket'] . ' (' . $grp['perusahaan_nama'] . ')') ?></td>
                </tr>
            <?php endif;
                $rowCount = count($grp['items']);
                $bastUrl = $buildBastLink($grp);
                foreach ($grp['items'] as $idx => $it):
            ?>
                <tr>
                    <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowCount ?>" class="bold"><?= htmlspecialchars($grp['nama_tujuan']) ?></td>
                    <?php endif; ?>
                    <td><?= htmlspecialchars($it['nama_barang']) ?></td>
                    <td class="center"><?= (float)$it['jumlah'] ?> <?= htmlspecialchars($it['satuan']) ?></td>
                    <td class="center"><?= htmlspecialchars($it['ekspedisi'] ?: '-') ?></td>
                    <td class="center" style="mso-number-format:'\@';"><?= htmlspecialchars($it['no_resi'] ?: '-') ?></td>
                    <td class="center"><?= htmlspecialchars($it['status_label']) ?></td>
                    <td class="center bold"><?= htmlspecialchars($it['tindak_lanjut']) ?></td>
                    <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowCount ?>" class="center">
                            <?php if ($bastUrl !== ''): ?>
                                <a href="<?= htmlspecialchars($bastUrl) ?>"><?= htmlspecialchars($bastUrl) ?></a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
</body>
</html>
<?php exit; endif; ?>

<div class="max-w-7xl mx-auto space-y-4">
    <!-- Top Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <a href="<?= APP_URL ?>/kolaborasi/detail/<?= (int)$kolab['id'] ?>"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 font-semibold rounded-xl border border-slate-200 text-xs shadow-2xs">
                <ion-icon name="arrow-back-outline" class="text-sm"></ion-icon>
                <span>Kembali ke Kolaborasi</span>
            </a>
            <div>
                <h1 class="text-lg font-bold text-slate-800">Analisa Kelengkapan Dokumen</h1>
                <p class="text-[11px] text-slate-500">
                    <?= htmlspecialchars($kolab['nama']) ?> &bull; Tujuan dengan pemesanan 100%, namun Dokumentasi atau BAST belum 100%
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" onclick="copyKelengkapanTable()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 font-semibold rounded-xl border border-slate-200 text-xs shadow-2xs cursor-pointer">
                <ion-icon name="copy-outline" class="text-sm"></ion-icon>
                <span>Salin Tabel</span>
            </button>
            <a href="<?= APP_URL ?>/kolaborasi/kelengkapanDokumen/<?= (int)$kolab['id'] ?>?export=excel"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl text-xs shadow-xs">
                <ion-icon name="download-outline" class="text-sm"></ion-icon>
                <span>Download Excel (.xls)</span>
            </a>
        </div>
    </div>

    <!-- Spreadsheet Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-x-auto">
        <table id="kelengkapanSpreadsheetTable" class="w-full text-left text-xs border-collapse">
            <thead class="bg-slate-100 text-[11px] font-bold text-slate-700 uppercase tracking-wider border-b border-slate-300">
                <tr>
                    <th class="py-2.5 px-3 border-r border-slate-200">Sekolah</th>
                    <th class="py-2.5 px-3 border-r border-slate-200">Nama Barang</th>
                    <th class="py-2.5 px-3 text-center border-r border-slate-200">Jumlah</th>
                    <th class="py-2.5 px-3 text-center border-r border-slate-200">Ekspedisi</th>
                    <th class="py-2.5 px-3 text-center border-r border-slate-200">Nomor Resi</th>
                    <th class="py-2.5 px-3 text-center border-r border-slate-200">Status</th>
                    <th class="py-2.5 px-3 text-center border-r border-slate-200">Tindak Lanjut</th>
                    <th class="py-2.5 px-3 text-center">Link BAST</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                <?php if (empty($groups)): ?>
                    <tr>
                        <td colspan="8" class="py-10 text-center text-slate-400 text-xs">
                            Semua tujuan yang pemesanannya sudah 100% telah melengkapi Dokumentasi &amp; BAST.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $lastPaketId = null;
                    foreach ($groups as $grp):
                        if ($lastPaketId !== $grp['paket_id']):
                            $lastPaketId = $grp['paket_id'];
                    ?>
                        <tr class="bg-slate-100/80 border-y border-slate-300">
                            <td colspan="8" class="py-2 px-3 font-bold text-slate-800 text-xs">
                                <span class="font-mono text-blue-700 mr-1.5"><?= htmlspecialchars($grp['kode_paket']) ?></span>
                                <?= htmlspecialchars($grp['nama_paket']) ?>
                                <span class="font-normal text-slate-500 ml-1">&bull; <?= htmlspecialchars($grp['perusahaan_nama']) ?></span>
                            </td>
                        </tr>
                    <?php endif;
                        $rowCount = count($grp['items']);
                        $bastUrl = $buildBastLink($grp);
                        foreach ($grp['items'] as $idx => $it):
                    ?>
                        <tr class="hover:bg-slate-50/70">
                            <?php if ($idx === 0): ?>
                                <td rowspan="<?= $rowCount ?>" class="py-2 px-3 font-bold text-slate-800 border-r border-slate-200 align-middle bg-white">
                                    <?= htmlspecialchars($grp['nama_tujuan']) ?>
                                </td>
                            <?php endif; ?>
                            <td class="py-2 px-3 text-slate-800 border-r border-slate-200"><?= htmlspecialchars($it['nama_barang']) ?></td>
                            <td class="py-2 px-3 text-center font-semibold whitespace-nowrap border-r border-slate-200">
                                <?= (float)$it['jumlah'] ?> <?= htmlspecialchars($it['satuan']) ?>
                            </td>
                            <td class="py-2 px-3 text-center text-slate-600 border-r border-slate-200"><?= htmlspecialchars($it['ekspedisi'] ?: '-') ?></td>
                            <td class="py-2 px-3 text-center font-mono text-slate-600 border-r border-slate-200"><?= htmlspecialchars($it['no_resi'] ?: '-') ?></td>
                            <td class="py-2 px-3 text-center font-semibold whitespace-nowrap border-r border-slate-200">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $it['status_label'] === 'SAMPAI' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' ?>">
                                    <?= htmlspecialchars($it['status_label']) ?>
                                </span>
                            </td>
                            <td class="py-2 px-3 text-center font-bold text-rose-700 border-r border-slate-200">
                                <?= htmlspecialchars($it['tindak_lanjut']) ?>
                            </td>
                            <?php if ($idx === 0): ?>
                                <td rowspan="<?= $rowCount ?>" class="py-2 px-3 text-center align-middle bg-white">
                                    <?php if ($bastUrl !== ''): ?>
                                        <a href="<?= htmlspecialchars($bastUrl) ?>" target="_blank"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-semibold">
                                            <ion-icon name="print-outline"></ion-icon>
                                            <span>Cetak BAST</span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-slate-400">-</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function copyKelengkapanTable() {
    const tbl = document.getElementById('kelengkapanSpreadsheetTable');
    if (!tbl) return;
    const range = document.createRange();
    range.selectNode(tbl);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    try {
        document.execCommand('copy');
        if (window.ProToast) window.ProToast.success('Tabel disalin! Siap ditempel (Ctrl+V) ke Excel / Google Sheets.');
    } catch (e) {}
    sel.removeAllRanges();
}
</script>
