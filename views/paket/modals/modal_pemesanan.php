<?php
/**
 * Modal View: Pemesanan Toko / Supplier (Dikelompokkan Per Tujuan + Limit Belanja)
 */
$role = $_SESSION['admin_role'] ?? 'user';
$persenPasal = isset($paket['persen_pasal']) && $paket['persen_pasal'] !== '' ? (float)$paket['persen_pasal'] : 13.0;
$persenAdmin = isset($paket['persen_admin']) && $paket['persen_admin'] !== '' ? (float)$paket['persen_admin'] : 2.0;
$totalPotonganPersen = $persenPasal + $persenAdmin;
$limitFactor = max(0, 1 - ($totalPotonganPersen / 100));

$pesanDone = 0;
$totalBeli = 0;
$totalOngkir = 0;
$totalQty = 0;
$totalLimit = 0;
$tujuanGroups = [];

foreach ($distribusiList as $dist) {
    $isPesan = (($dist['status_barang'] ?? '') === 'Sudah Dipesan');
    if ($isPesan) {
        $pesanDone++;
    }

    $qty = (float)($dist['jumlah'] ?? 0);
    $hSatuan = (float)($dist['harga_satuan'] ?? 0);
    $ongkirRow = (float)($dist['ongkos_kirim'] ?? 0);
    $subBeli = ($hSatuan > 0 ? ($hSatuan * $qty) : 0) + ($ongkirRow > 0 ? $ongkirRow : 0);

    $itemHargaKontrak = (float)($dist['item_harga_satuan'] ?? 0);
    $limitUnit = round($itemHargaKontrak * $limitFactor);
    $limitRow = round(($itemHargaKontrak * $qty) * $limitFactor);

    $totalBeli += $subBeli;
    if ($ongkirRow > 0) $totalOngkir += $ongkirRow;
    $totalQty += $qty;
    $totalLimit += $limitRow;

    $namaTujuan = trim((string)($dist['nama_tujuan'] ?? '')) ?: 'Tanpa Tujuan';
    if (!isset($tujuanGroups[$namaTujuan])) {
        $tujuanGroups[$namaTujuan] = [
            'nama_tujuan' => $namaTujuan,
            'kab_kota'    => trim((string)($dist['kab_kota'] ?? '')),
            'total_qty'   => 0,
            'total_limit' => 0,
            'total_beli'  => 0,
            'pesan_done'  => 0,
            'items'       => [],
        ];
    }

    $dist['_limit_unit'] = $limitUnit;
    $dist['_limit_row'] = $limitRow;
    $dist['_sub_beli'] = $subBeli;
    $tujuanGroups[$namaTujuan]['items'][] = $dist;
    $tujuanGroups[$namaTujuan]['total_qty'] += $qty;
    $tujuanGroups[$namaTujuan]['total_limit'] += $limitRow;
    $tujuanGroups[$namaTujuan]['total_beli'] += $subBeli;
    if ($isPesan) {
        $tujuanGroups[$namaTujuan]['pesan_done']++;
    }
}

$tujuanList = array_values($tujuanGroups);
usort($tujuanList, fn($a, $b) => strcasecmp($a['nama_tujuan'], $b['nama_tujuan']));

$totalDist = count($distribusiList);
$pctPesan = ($totalDist > 0) ? round(($pesanDone / $totalDist) * 100) : 0;
?>

<!-- Header Action Teleport Source -->
<div id="modalActionSource" class="hidden">
    <span class="text-xs font-bold px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 inline-flex items-center gap-1 shadow-2xs">
        <ion-icon name="bag-check-outline" class="text-amber-600"></ion-icon>
        <span>Progres: <?= $pesanDone ?>/<?= $totalDist ?> (<?= $pctPesan ?>%)</span>
    </span>
</div>

<div class="space-y-3">
    <?php if (empty($tujuanList)): ?>
        <div class="bg-white rounded-xl border border-slate-200/90 py-8 text-center text-slate-400 text-xs shadow-2xs">
            <div class="w-10 h-10 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-2 text-xl text-slate-300">
                <ion-icon name="bag-outline"></ion-icon>
            </div>
            <h4 class="text-xs font-bold text-slate-700 mb-0.5">Belum Ada Daftar Pesanan</h4>
            <p class="text-[11px] text-slate-400">Tambahkan alokasi distribusi terlebih dahulu pada modul Distribusi.</p>
        </div>
    <?php else: ?>
        <?php foreach ($tujuanList as $grp):
            $grpTotal = count($grp['items']);
            $grpAllDone = ($grpTotal > 0 && $grp['pesan_done'] >= $grpTotal);
            $grpOverLimit = ($grp['total_limit'] > 0 && $grp['total_beli'] > $grp['total_limit']);
        ?>
            <div class="bg-white rounded-xl border border-slate-200/90 overflow-visible shadow-2xs">
                <div class="px-3.5 py-2.5 bg-slate-50/80 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 cursor-pointer rounded-t-xl"
                     onclick="this.nextElementSibling.classList.toggle('hidden')">
                    <div class="flex items-center gap-2 flex-wrap min-w-0">
                        <span class="font-bold text-slate-800 text-xs sm:text-sm"><?= htmlspecialchars($grp['nama_tujuan']) ?></span>
                        <?php if ($grp['kab_kota'] !== ''): ?>
                            <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-slate-600 text-[10px] font-semibold">
                                <?= htmlspecialchars($grp['kab_kota']) ?>
                            </span>
                        <?php endif; ?>
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                            <?= $grpTotal ?> Item &bull; <?= number_format($grp['total_qty'], 0, ',', '.') ?> Unit
                        </span>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap text-[10px]">
                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold font-mono">
                            Limit: Rp <?= number_format($grp['total_limit'], 0, ',', '.') ?>
                        </span>
                        <span class="px-2 py-0.5 rounded-md font-bold font-mono border <?= $grpOverLimit ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-white text-slate-700 border-slate-200' ?>">
                            Belanja: Rp <?= number_format($grp['total_beli'], 0, ',', '.') ?>
                        </span>
                        <span class="px-2 py-0.5 rounded-full font-bold border <?= $grpAllDone ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' ?>">
                            <?= $grp['pesan_done'] ?>/<?= $grpTotal ?> Dipesan
                        </span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs table-fixed">
                        <thead class="bg-white text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="py-2 px-3 w-10 text-center">NO</th>
                                <th class="py-2 px-3">KOMPONEN BARANG</th>
                                <th class="py-2 px-2 text-center w-20">QTY</th>
                                <th class="py-2 px-3 text-right w-32" title="Batas belanja setelah potongan <?= $totalPotonganPersen ?>%">LIMIT (-<?= $totalPotonganPersen ?>%)</th>
                                <th class="py-2 px-3 w-32">PESANAN TOKO</th>
                                <th class="py-2 px-3 text-right w-28">HARGA BELI</th>
                                <th class="py-2 px-3 text-right w-24">ONGKIR</th>
                                <th class="py-2 px-3 text-right w-32">TOTAL BELI</th>
                                <th class="py-2 px-3 text-center w-40">STATUS PESANAN</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $no = 1; foreach ($grp['items'] as $dist): ?>
                                <?php
                                $isPesan = (($dist['status_barang'] ?? '') === 'Sudah Dipesan');
                                $hSatuan = (float)($dist['harga_satuan'] ?? 0);
                                $ongkirVal = (float)($dist['ongkos_kirim'] ?? 0);
                                $subTotalBeli = $dist['_sub_beli'];
                                $limitRow = $dist['_limit_row'];
                                $limitUnit = $dist['_limit_unit'];
                                $isOverLimit = ($limitRow > 0 && $subTotalBeli > $limitRow);
                                $namaKomp = $dist['nama_komponen'] ?? $dist['komponen'] ?? '-';
                                $spekKomp = trim((string)($dist['spesifikasi'] ?? ''));
                                ?>
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="py-2 px-3 text-center text-slate-400 font-mono text-[11px]"><?= $no++ ?></td>
                                    <td class="py-2 px-3 text-xs">
                                        <div class="font-bold text-slate-800 break-words"><?= htmlspecialchars($namaKomp) ?></div>
                                        <?php if ($spekKomp !== ''): ?>
                                            <div class="text-[11px] font-normal text-slate-500 truncate mt-0.5 pro-dark-tooltip cursor-help"
                                                 data-tooltip-title="<?= htmlspecialchars($namaKomp) ?>"
                                                 data-tooltip-body="<?= htmlspecialchars($spekKomp) ?>">
                                                <?= htmlspecialchars($spekKomp) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 px-2 text-center whitespace-nowrap font-bold text-slate-800 text-xs">
                                        <?= (float)$dist['jumlah'] ?> <?= htmlspecialchars($dist['satuan'] ?? 'Unit') ?>
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap font-mono">
                                        <?php if ($limitRow > 0): ?>
                                            <div class="text-xs font-bold text-emerald-700">Rp <?= number_format($limitRow, 0, ',', '.') ?></div>
                                            <div class="text-[10px] text-slate-400">@ Rp <?= number_format($limitUnit, 0, ',', '.') ?></div>
                                        <?php else: ?>
                                            <span class="text-slate-400">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 px-3 text-xs text-slate-700">
                                        <?php if (!empty($dist['nama_barang'])): ?>
                                            <?php $hasShipping = !empty($dist['ekspedisi']) || !empty($dist['no_resi']); ?>
                                            <div class="relative group/toko inline-flex items-center gap-1 max-w-full cursor-default">
                                                <span class="font-medium text-slate-800 truncate"><?= htmlspecialchars($dist['nama_barang']) ?></span>
                                                <?php if ($hasShipping): ?>
                                                    <ion-icon name="information-circle-outline" class="text-blue-500 text-xs shrink-0"></ion-icon>
                                                    <div class="hidden group-hover/toko:block absolute left-0 bottom-full mb-1.5 z-40 w-56 p-2.5 bg-slate-800 text-white rounded-xl shadow-xl text-[11px] leading-relaxed pointer-events-none">
                                                        <div class="font-bold text-white border-b border-slate-700 pb-1 mb-1 flex items-center gap-1.5">
                                                            <ion-icon name="storefront-outline" class="text-blue-400"></ion-icon>
                                                            <span class="truncate"><?= htmlspecialchars($dist['nama_barang']) ?></span>
                                                        </div>
                                                        <?php if (!empty($dist['ekspedisi'])): ?>
                                                            <div class="flex items-center justify-between gap-2 text-slate-300">
                                                                <span>Ekspedisi:</span>
                                                                <span class="font-semibold text-white"><?= htmlspecialchars($dist['ekspedisi']) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <?php if (!empty($dist['no_resi'])): ?>
                                                            <div class="flex items-center justify-between gap-2 text-slate-300">
                                                                <span>No. Resi:</span>
                                                                <span class="font-mono text-emerald-300"><?= htmlspecialchars($dist['no_resi']) ?></span>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-slate-400 italic text-[11px]">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap text-xs font-mono text-slate-700">
                                        <?= $hSatuan > 0 ? 'Rp ' . number_format($hSatuan, 0, ',', '.') : '-' ?>
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap text-xs font-mono text-amber-700">
                                        <?php
                                        $ongkirItemsArr = !empty($dist['ongkir_items']) ? json_decode($dist['ongkir_items'], true) : [];
                                        $ongkirCount = is_array($ongkirItemsArr) ? count($ongkirItemsArr) : ($ongkirVal > 0 ? 1 : 0);
                                        ?>
                                        <?php if ($role === 'admin' || $role === 'user'): ?>
                                            <button type="button"
                                                    onclick='openNativeOngkirModal(<?= json_encode($dist, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                    class="inline-flex items-center justify-end gap-1 px-2 py-0.5 rounded-md hover:bg-amber-50 border border-transparent hover:border-amber-200 transition-all cursor-pointer group"
                                                    title="Klik untuk tambah/edit rincian ongkos kirim">
                                                <?php if ($ongkirVal > 0): ?>
                                                    <span class="font-semibold text-amber-700">Rp <?= number_format($ongkirVal, 0, ',', '.') ?></span>
                                                    <?php if ($ongkirCount > 1): ?>
                                                        <span class="px-1 py-0.2 rounded bg-amber-100 text-amber-800 text-[9px] font-sans font-bold"><?= $ongkirCount ?>x</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-slate-400 group-hover:text-amber-600 text-[11px] font-sans">+ Ongkir</span>
                                                <?php endif; ?>
                                            </button>
                                        <?php else: ?>
                                            <?= $ongkirVal > 0 ? 'Rp ' . number_format($ongkirVal, 0, ',', '.') : '-' ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 px-3 text-right whitespace-nowrap text-xs font-mono font-bold <?= $isOverLimit ? 'text-rose-600' : 'text-slate-800' ?>"
                                        <?= $isOverLimit ? 'title="Melebihi limit belanja"' : '' ?>>
                                        <?= $subTotalBeli > 0 ? 'Rp ' . number_format($subTotalBeli, 0, ',', '.') : '-' ?>
                                    </td>
                                    <td class="py-2 px-3 text-center whitespace-nowrap">
                                        <?php if ($role === 'admin' || $role === 'user'): ?>
                                            <button type="button"
                                                    onclick='openNativeUpdateStatusBarangModal(<?= json_encode($dist, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-all cursor-pointer shadow-2xs hover:scale-102 <?= $isPesan ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100 hover:border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100 hover:border-amber-300' ?>"
                                                    title="Klik untuk mengubah status pesanan & rincian toko">
                                                <ion-icon name="<?= $isPesan ? 'checkmark-circle' : 'time-outline' ?>" class="text-xs"></ion-icon>
                                                <span><?= $isPesan ? 'Sudah Dipesan' : 'Belum Dipesan' ?></span>
                                                <ion-icon name="create-outline" class="text-[11px] opacity-60"></ion-icon>
                                            </button>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-medium border <?= $isPesan ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200' ?>">
                                                <ion-icon name="<?= $isPesan ? 'checkmark-circle' : 'time-outline' ?>" class="text-xs"></ion-icon>
                                                <span><?= $isPesan ? 'Sudah Dipesan' : 'Belum Dipesan' ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Ringkasan Keseluruhan -->
        <div class="bg-slate-50/90 rounded-xl border border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="text-slate-700">
                <span class="text-slate-500">Total Alokasi:</span>
                <strong><?= count($tujuanList) ?> Tujuan</strong> &bull;
                <strong><?= $totalDist ?> Titik Pesanan</strong> (<?= number_format($totalQty, 0, ',', '.') ?> Unit)
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <div>
                    <span class="text-slate-500">Limit Belanja:</span>
                    <strong class="font-mono text-emerald-700">Rp <?= number_format($totalLimit, 0, ',', '.') ?></strong>
                </div>
                <div>
                    <span class="text-slate-500">Ongkir:</span>
                    <strong class="font-mono text-amber-700"><?= $totalOngkir > 0 ? 'Rp ' . number_format($totalOngkir, 0, ',', '.') : '-' ?></strong>
                </div>
                <div>
                    <span class="text-slate-500">Total Belanja (HPP):</span>
                    <strong class="font-mono <?= ($totalLimit > 0 && $totalBeli > $totalLimit) ? 'text-rose-600' : 'text-slate-900' ?>">Rp <?= number_format($totalBeli, 0, ',', '.') ?></strong>
                </div>
                <span class="font-bold text-emerald-700"><?= $pesanDone ?>/<?= $totalDist ?> Selesai</span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Informasi Tambahan -->
    <div class="flex items-center justify-between text-[11px] text-slate-500 px-1">
        <div class="flex items-center gap-1.5">
            <ion-icon name="information-circle-outline" class="text-amber-500 text-sm"></ion-icon>
            <span>Klik tombol pada kolom <strong>Status Pesanan</strong> untuk mengupdate status, toko, no. resi, dan harga beli.</span>
        </div>
        <span class="font-medium text-slate-600">Realisasi Pesanan: <strong><?= $pesanDone ?></strong> dari <strong><?= $totalDist ?></strong> barang (<?= $pctPesan ?>%)</span>
    </div>
</div>
