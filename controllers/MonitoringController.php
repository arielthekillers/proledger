<?php
/**
 * ProLedger - MonitoringController
 * Endpoint publik read-only (tanpa login) untuk pemantauan paket kolaborasi oleh Dinas/Stakeholder.
 * Route: /monitoring/{share_token}
 */

require_once MODEL_PATH . '/Kolaborasi.php';

class MonitoringController {
    private $kolabModel;

    public function __construct() {
        $this->kolabModel = new Kolaborasi();
    }

    /**
     * Redirect /monitoring ke halaman error jika tanpa token, atau tangani /monitoring/{token}/modalView/{kode}/{module}
     */
    public function index($token = null, $subAction = null, $paketIdOrKode = null, $module = 'info') {
        if (empty($token)) {
            $this->renderNotFound('Token monitoring tidak ditemukan.');
            return;
        }
        if ($subAction === 'modalView' && !empty($paketIdOrKode)) {
            $this->modalView((string)$token, (string)$paketIdOrKode, (string)$module);
            return;
        }
        if ($subAction === 'cetakBast' && !empty($paketIdOrKode)) {
            $this->cetakBast((string)$token, (string)$paketIdOrKode);
            return;
        }
        $this->show((string)$token);
    }

    private function cetakBast(string $token, string $paketIdOrKode) {
        $kolab = $this->kolabModel->getByShareToken($token);
        if (!$kolab) {
            $this->renderNotFound('Link monitoring tidak valid.');
            return;
        }

        $modalData = $this->kolabModel->getReadonlyModalData((int)$kolab['id'], $paketIdOrKode);
        if (!$modalData || empty($modalData['paket'])) {
            $this->renderNotFound('Paket tidak ditemukan dalam ruang kolaborasi ini.');
            return;
        }

        $paket = $modalData['paket'];
        $namaTujuan = trim((string)($_GET['tujuan'] ?? ''));
        if ($namaTujuan === '') {
            $this->renderNotFound('Lokasi tujuan penerima belum dipilih.');
            return;
        }

        require_once MODEL_PATH . '/PaketKegiatan.php';
        require_once MODEL_PATH . '/Perusahaan.php';
        require_once MODEL_PATH . '/PaketDistribusi.php';
        $paketModel = new PaketKegiatan();
        $perusahaanModel = new Perusahaan();
        $distribusiModel = new PaketDistribusi();

        $paket = $paketModel->getById((int)$modalData['paket']['id']);
        if (!$paket) {
            $this->renderNotFound('Data paket tidak ditemukan.');
            return;
        }
        $perusahaan = $perusahaanModel->getById($paket['perusahaan_id']);
        $items = $distribusiModel->getItemsByTujuan($paket['id'], $namaTujuan);
        if (empty($items)) {
            $this->renderNotFound('Tidak ada data barang untuk tujuan: ' . $namaTujuan);
            return;
        }

        $first = $items[0];
        $tujuan = [
            'nama_tujuan' => $first['nama_tujuan'],
            'kategori'    => $first['kategori'],
            'nama_pic'    => $first['nama_pic'] ?: ($first['master_pic'] ?? ''),
            'jabatan_pic' => $first['master_jabatan'] ?? 'Kepala Sekolah',
            'no_kontak'   => $first['no_kontak'] ?: ($first['master_kontak'] ?? ''),
            'alamat'      => $first['alamat'] ?: ($first['master_alamat'] ?? ''),
            'kab_kota'    => $first['kab_kota'] ?? ''
        ];
        $bastDate = !empty($_GET['tgl']) ? $_GET['tgl'] : ($first['tanggal_terima'] ?: date('Y-m-d'));

        require_once VIEW_PATH . '/paket/cetak_bast.php';
        exit;
    }

    private function modalView(string $token, string $paketIdOrKode, string $module) {
        $kolab = $this->kolabModel->getByShareToken($token);
        if (!$kolab) {
            http_response_code(404);
            echo '<div class="p-6 text-center text-xs text-rose-600">Link monitoring tidak valid.</div>';
            exit;
        }

        $allowedModules = ['info', 'items', 'pemesanan', 'distribusi', 'dokumentasi', 'dokumen', 'dokumen_paket'];
        $module = in_array($module, $allowedModules, true) ? $module : 'info';

        $modalData = $this->kolabModel->getReadonlyModalData((int)$kolab['id'], $paketIdOrKode);
        if (!$modalData) {
            http_response_code(404);
            echo '<div class="p-6 text-center text-xs text-slate-500">Data paket tidak ditemukan.</div>';
            exit;
        }

        require VIEW_PATH . '/kolaborasi/_readonly_modal.php';
        exit;
    }

    /**
     * Tangani /monitoring/{token} via magic __call jika token langsung menjadi $action
     */
    public function __call($name, $arguments) {
        $this->show((string)$name);
    }

    private function show(string $token) {
        $kolab = $this->kolabModel->getByShareToken($token);
        if (!$kolab) {
            $this->renderNotFound('Link monitoring tidak valid, sudah dinonaktifkan, atau ruang kolaborasi telah dihapus.');
            return;
        }

        $dashboard = $this->kolabModel->getDashboardData((int)$kolab['id']);
        $linkedGroups = $this->kolabModel->getLinkedGroups((int)$kolab['id']);

        $data = [
            'title'        => 'Monitoring: ' . $kolab['nama'],
            'kolab'        => $kolab,
            'pakets'       => $dashboard['pakets'],
            'companyStats' => $dashboard['companyStats'],
            'summary'      => $dashboard['summary'],
            'linkedGroups' => $linkedGroups,
        ];

        extract($data);
        require VIEW_PATH . '/kolaborasi/public_monitoring.php';
    }

    private function renderNotFound(string $message) {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Link Tidak Tersedia - SimPaket</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-100 flex items-center justify-center min-h-screen p-4 text-center"><div class="bg-white p-8 rounded-2xl shadow-sm border border-slate-200 max-w-md w-full"><div class="w-14 h-14 bg-amber-50 text-amber-500 rounded-2xl flex items-center justify-center mx-auto mb-4 text-2xl font-bold">!</div><h1 class="text-lg font-bold text-slate-800 mb-2">Link Monitoring Tidak Tersedia</h1><p class="text-xs text-slate-500 leading-relaxed">' . htmlspecialchars($message) . '</p></div></body></html>';
    }
}
