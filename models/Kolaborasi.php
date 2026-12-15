<?php
/**
 * ProLedger - Kolaborasi Model
 * Mengelola Ruang Kolaborasi, Anggota/Undangan, Link Group Paket,
 * serta agregasi progres & nilai kontrak (tanpa data privat HPP/Profit/Belanja).
 */

class Kolaborasi {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->ensureSchema();
    }

    /**
     * Pastikan tabel kolaborasi tersedia
     */
    public function ensureSchema(): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS kolaborasi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                owner_id INT NOT NULL,
                nama VARCHAR(255) NOT NULL,
                instansi VARCHAR(255) NULL,
                tahun_anggaran INT NOT NULL DEFAULT 2026,
                deskripsi TEXT NULL,
                invite_code VARCHAR(32) NOT NULL UNIQUE,
                share_token VARCHAR(64) NOT NULL UNIQUE,
                share_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS kolaborasi_anggota (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kolaborasi_id INT NOT NULL,
                user_id INT NOT NULL,
                role ENUM('owner','member') NOT NULL DEFAULT 'member',
                status ENUM('pending','joined','declined') NOT NULL DEFAULT 'pending',
                invited_by INT NULL,
                joined_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_kolab_user (kolaborasi_id, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS kolaborasi_groups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kolaborasi_id INT NOT NULL,
                group_id INT NOT NULL,
                user_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_kolab_group (kolaborasi_id, group_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /**
     * Generate kode undangan unik (misal: KOLAB-A8F2K)
     */
    private function generateInviteCode(): string {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'KOLAB-';
            for ($i = 0; $i < 5; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $stmt = $this->db->prepare("SELECT id FROM kolaborasi WHERE invite_code = ?");
            $stmt->execute([$code]);
        } while ($stmt->fetch());
        return $code;
    }

    /**
     * Generate token read-only publik
     */
    private function generateShareToken(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Buat ruang kolaborasi baru dan daftarkan pembuat sebagai owner
     */
    public function create(array $data): int {
        $inviteCode = $this->generateInviteCode();
        $shareToken = $this->generateShareToken();

        $stmt = $this->db->prepare("
            INSERT INTO kolaborasi (owner_id, nama, instansi, tahun_anggaran, deskripsi, invite_code, share_token, share_enabled)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $stmt->execute([
            (int)$data['owner_id'],
            $data['nama'],
            $data['instansi'] ?: null,
            (int)($data['tahun_anggaran'] ?? date('Y')),
            $data['deskripsi'] ?: null,
            $inviteCode,
            $shareToken
        ]);
        $kolabId = (int)$this->db->lastInsertId();

        $stmtMember = $this->db->prepare("
            INSERT INTO kolaborasi_anggota (kolaborasi_id, user_id, role, status, invited_by, joined_at)
            VALUES (?, ?, 'owner', 'joined', ?, NOW())
        ");
        $stmtMember->execute([$kolabId, (int)$data['owner_id'], (int)$data['owner_id']]);

        return $kolabId;
    }

    /**
     * Update info ruang kolaborasi
     */
    public function update(int $id, array $data): bool {
        $stmt = $this->db->prepare("
            UPDATE kolaborasi
            SET nama = ?, instansi = ?, tahun_anggaran = ?, deskripsi = ?
            WHERE id = ?
        ");
        return $stmt->execute([
            $data['nama'],
            $data['instansi'] ?: null,
            (int)($data['tahun_anggaran'] ?? date('Y')),
            $data['deskripsi'] ?: null,
            $id
        ]);
    }

    /**
     * Hapus ruang kolaborasi beserta anggota & relasi group
     */
    public function delete(int $id): bool {
        $this->db->prepare("DELETE FROM kolaborasi_groups WHERE kolaborasi_id = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM kolaborasi_anggota WHERE kolaborasi_id = ?")->execute([$id]);
        return $this->db->prepare("DELETE FROM kolaborasi WHERE id = ?")->execute([$id]);
    }

    /**
     * Toggle atau regenerate link monitoring read-only
     */
    public function toggleShare(int $id, int $enabled): bool {
        $stmt = $this->db->prepare("UPDATE kolaborasi SET share_enabled = ? WHERE id = ?");
        return $stmt->execute([$enabled ? 1 : 0, $id]);
    }

    public function regenerateShareToken(int $id): string {
        $token = $this->generateShareToken();
        $stmt = $this->db->prepare("UPDATE kolaborasi SET share_token = ? WHERE id = ?");
        $stmt->execute([$token, $id]);
        return $token;
    }

    /**
     * Ambil detail kolaborasi by ID
     */
    public function getById(int $id) {
        $stmt = $this->db->prepare("
            SELECT k.*, a.name as owner_name, a.email as owner_email
            FROM kolaborasi k
            LEFT JOIN users a ON k.owner_id = a.id
            WHERE k.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Ambil detail kolaborasi by Share Token (untuk link publik read-only)
     */
    public function getByShareToken(string $token) {
        $stmt = $this->db->prepare("
            SELECT k.*, a.name as owner_name
            FROM kolaborasi k
            LEFT JOIN users a ON k.owner_id = a.id
            WHERE k.share_token = ? AND k.share_enabled = 1
        ");
        $stmt->execute([$token]);
        return $stmt->fetch();
    }

    /**
     * Ambil detail kolaborasi by Invite Code
     */
    public function getByInviteCode(string $code) {
        $stmt = $this->db->prepare("SELECT * FROM kolaborasi WHERE invite_code = ?");
        $stmt->execute([strtoupper(trim($code))]);
        return $stmt->fetch();
    }

    /**
     * Daftar kolaborasi milik/diikuti user (beserta ringkasan jumlah anggota & paket)
     */
    public function getForUser(int $userId): array {
        $stmt = $this->db->prepare("
            SELECT k.*, ka.role as my_role, ka.status as my_status,
                   a.name as owner_name,
                   (SELECT COUNT(*) FROM kolaborasi_anggota ka2 WHERE ka2.kolaborasi_id = k.id AND ka2.status = 'joined') as total_anggota,
                   (SELECT COUNT(*) FROM kolaborasi_groups kg WHERE kg.kolaborasi_id = k.id) as total_groups,
                   (SELECT COUNT(*) FROM paket_kegiatan pk
                    INNER JOIN kolaborasi_groups kg2 ON pk.group_id = kg2.group_id
                    WHERE kg2.kolaborasi_id = k.id) as total_paket
            FROM kolaborasi k
            INNER JOIN kolaborasi_anggota ka ON k.id = ka.kolaborasi_id AND ka.user_id = ?
            LEFT JOIN users a ON k.owner_id = a.id
            WHERE ka.status IN ('joined', 'pending')
            ORDER BY FIELD(ka.status, 'pending', 'joined'), k.created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Cek keanggotaan user pada kolaborasi
     */
    public function getMembership(int $kolabId, int $userId) {
        $stmt = $this->db->prepare("SELECT * FROM kolaborasi_anggota WHERE kolaborasi_id = ? AND user_id = ?");
        $stmt->execute([$kolabId, $userId]);
        return $stmt->fetch();
    }

    /**
     * Undang user via email
     */
    public function inviteByEmail(int $kolabId, string $email, int $invitedBy): array {
        $stmtUser = $this->db->prepare("SELECT id, name, email, role, status FROM users WHERE email = ? LIMIT 1");
        $stmtUser->execute([trim($email)]);
        $user = $stmtUser->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'Pengguna dengan email tersebut tidak ditemukan.'];
        }
        if ($user['role'] === 'admin') {
            return ['success' => false, 'message' => 'Akun administrator sistem tidak dapat diundang ke kolaborasi.'];
        }

        $existing = $this->getMembership($kolabId, (int)$user['id']);
        if ($existing) {
            if ($existing['status'] === 'joined') {
                return ['success' => false, 'message' => $user['name'] . ' sudah bergabung di kolaborasi ini.'];
            }
            if ($existing['status'] === 'pending') {
                return ['success' => false, 'message' => 'Undangan untuk ' . $user['name'] . ' sudah dikirim dan menunggu konfirmasi.'];
            }
            // Jika sebelumnya declined, kirim ulang undangan
            $stmtUp = $this->db->prepare("UPDATE kolaborasi_anggota SET status = 'pending', invited_by = ? WHERE id = ?");
            $stmtUp->execute([$invitedBy, $existing['id']]);
            return ['success' => true, 'message' => 'Undangan berhasil dikirim ulang ke ' . $user['name'] . '.'];
        }

        $stmtIns = $this->db->prepare("
            INSERT INTO kolaborasi_anggota (kolaborasi_id, user_id, role, status, invited_by)
            VALUES (?, ?, 'member', 'pending', ?)
        ");
        $stmtIns->execute([$kolabId, (int)$user['id'], $invitedBy]);

        return ['success' => true, 'message' => 'Undangan berhasil dikirim ke ' . $user['name'] . '.'];
    }

    /**
     * Gabung menggunakan kode undangan
     */
    public function joinByCode(string $code, int $userId): array {
        $kolab = $this->getByInviteCode($code);
        if (!$kolab) {
            return ['success' => false, 'message' => 'Kode undangan tidak valid atau tidak ditemukan.'];
        }

        $existing = $this->getMembership((int)$kolab['id'], $userId);
        if ($existing) {
            if ($existing['status'] === 'joined') {
                return ['success' => true, 'kolab_id' => (int)$kolab['id'], 'message' => 'Anda sudah tergabung di kolaborasi ini.'];
            }
            $this->db->prepare("UPDATE kolaborasi_anggota SET status = 'joined', joined_at = NOW() WHERE id = ?")
                     ->execute([$existing['id']]);
            return ['success' => true, 'kolab_id' => (int)$kolab['id'], 'message' => 'Berhasil bergabung ke kolaborasi ' . $kolab['nama'] . '!'];
        }

        $this->db->prepare("
            INSERT INTO kolaborasi_anggota (kolaborasi_id, user_id, role, status, invited_by, joined_at)
            VALUES (?, ?, 'member', 'joined', ?, NOW())
        ")->execute([(int)$kolab['id'], $userId, (int)$kolab['owner_id']]);

        return ['success' => true, 'kolab_id' => (int)$kolab['id'], 'message' => 'Berhasil bergabung ke kolaborasi ' . $kolab['nama'] . '!'];
    }

    /**
     * Respon undangan (accept / decline)
     */
    public function respondInvite(int $kolabId, int $userId, string $decision): bool {
        $status = ($decision === 'accept') ? 'joined' : 'declined';
        $joinedAt = ($decision === 'accept') ? date('Y-m-d H:i:s') : null;
        $stmt = $this->db->prepare("
            UPDATE kolaborasi_anggota
            SET status = ?, joined_at = COALESCE(?, joined_at)
            WHERE kolaborasi_id = ? AND user_id = ?
        ");
        return $stmt->execute([$status, $joinedAt, $kolabId, $userId]);
    }

    /**
     * Keluarkan anggota (oleh owner) atau keluar sendiri
     */
    public function removeMember(int $kolabId, int $targetUserId): bool {
        $this->db->prepare("DELETE FROM kolaborasi_groups WHERE kolaborasi_id = ? AND user_id = ?")
                 ->execute([$kolabId, $targetUserId]);
        return $this->db->prepare("DELETE FROM kolaborasi_anggota WHERE kolaborasi_id = ? AND user_id = ? AND role != 'owner'")
                        ->execute([$kolabId, $targetUserId]);
    }

    /**
     * Daftar anggota pada kolaborasi
     */
    public function getMembers(int $kolabId): array {
        $stmt = $this->db->prepare("
            SELECT ka.*, a.name, a.email,
                   (SELECT COUNT(*) FROM kolaborasi_groups kg WHERE kg.kolaborasi_id = ka.kolaborasi_id AND kg.user_id = ka.user_id) as linked_groups_count
            FROM kolaborasi_anggota ka
            INNER JOIN users a ON ka.user_id = a.id
            WHERE ka.kolaborasi_id = ?
            ORDER BY FIELD(ka.role, 'owner', 'member'), FIELD(ka.status, 'joined', 'pending', 'declined'), a.name ASC
        ");
        $stmt->execute([$kolabId]);
        return $stmt->fetchAll();
    }

    /**
     * Hubungkan Group Paket milik user ke Kolaborasi
     */
    public function linkGroup(int $kolabId, int $groupId, int $userId): bool {
        $stmt = $this->db->prepare("
            INSERT IGNORE INTO kolaborasi_groups (kolaborasi_id, group_id, user_id)
            VALUES (?, ?, ?)
        ");
        return $stmt->execute([$kolabId, $groupId, $userId]);
    }

    /**
     * Lepas Group Paket dari Kolaborasi
     */
    public function unlinkGroup(int $kolabId, int $groupId, int $userId, bool $isOwner = false): bool {
        if ($isOwner) {
            return $this->db->prepare("DELETE FROM kolaborasi_groups WHERE kolaborasi_id = ? AND group_id = ?")
                            ->execute([$kolabId, $groupId]);
        }
        return $this->db->prepare("DELETE FROM kolaborasi_groups WHERE kolaborasi_id = ? AND group_id = ? AND user_id = ?")
                        ->execute([$kolabId, $groupId, $userId]);
    }

    /**
     * Daftar group yang sudah di-share ke kolaborasi ini
     */
    public function getLinkedGroups(int $kolabId): array {
        $stmt = $this->db->prepare("
            SELECT kg.*, pg.nama_group, pg.kode_group, p.nama as perusahaan_nama, a.name as user_name
            FROM kolaborasi_groups kg
            INNER JOIN paket_group pg ON kg.group_id = pg.id
            LEFT JOIN perusahaan p ON pg.perusahaan_id = p.id
            LEFT JOIN users a ON kg.user_id = a.id
            WHERE kg.kolaborasi_id = ?
            ORDER BY p.nama ASC, pg.nama_group ASC
        ");
        $stmt->execute([$kolabId]);
        return $stmt->fetchAll();
    }

    /**
     * Ambil seluruh paket & rekapitulasi aman untuk Dashboard Kolaborasi
     * STRICT PRIVACY: Tidak pernah mengambil/mengembalikan HPP, belanja toko, profit, atau supplier.
     */
    public function getDashboardData(int $kolabId): array {
        $stmt = $this->db->prepare("
            SELECT pk.id, pk.kode_paket, pk.nama_paket, pk.tahun_anggaran, pk.tags,
                   pk.pagu, pk.pagu_nego, pk.pagu_diterima, pk.tipe_potongan, pk.persen_pasal, pk.persen_admin,
                   pk.status, pk.group_id, pk.perusahaan_id, pk.created_at,
                   COALESCE(pi_sum.total_item_harga, 0) as total_item_harga,
                   COALESCE(pi_sum.total_item_qty, 0) as total_item_qty,
                   COALESCE(pi_sum.total_item_count, 0) as total_item_count,
                   COALESCE(p_prog.total_dist, 0) as total_dist,
                   COALESCE(p_prog.pesan_done, 0) as pesan_done,
                   COALESCE(p_prog.dist_done, 0) as dist_done,
                   CASE WHEN COALESCE(pk.is_dok_selesai, 0) = 1 THEN COALESCE(p_prog.total_dist, 0) ELSE COALESCE(p_prog.dok_done, 0) END as dok_done,
                   COALESCE(p_prog.total_bast, 0) as total_bast,
                   COALESCE(p_prog.bast_done, 0) as bast_done,
                   COALESCE(pdoc_chk.has_sp, 0) as has_sp,
                   COALESCE(pdoc_chk.has_bast_paket, 0) as has_bast_paket,
                   COALESCE(pdoc_chk.has_fp, 0) as has_fp,
                   p.nama as perusahaan_nama,
                   pg.nama_group, pg.kode_group,
                   a.name as pic_user_name
            FROM kolaborasi_groups kg
            INNER JOIN paket_group pg ON kg.group_id = pg.id
            INNER JOIN paket_kegiatan pk ON pk.group_id = pg.id
            LEFT JOIN perusahaan p ON pk.perusahaan_id = p.id
            LEFT JOIN users a ON kg.user_id = a.id
            LEFT JOIN (
                SELECT paket_id,
                       COUNT(*) as total_item_count,
                       SUM(jumlah) as total_item_qty,
                       SUM(total_harga) as total_item_harga
                FROM paket_items
                GROUP BY paket_id
            ) pi_sum ON pk.id = pi_sum.paket_id
            LEFT JOIN (
                SELECT 
                    pd.paket_id,
                    COUNT(DISTINCT pd.id) as total_dist,
                    COUNT(DISTINCT CASE WHEN pd.status_barang = 'Sudah Dipesan' THEN pd.id END) as pesan_done,
                    COUNT(DISTINCT CASE WHEN pd.status_distribusi IN ('Tiba di Tujuan', 'Tiba di Gudang') THEN pd.id END) as dist_done,
                    COUNT(DISTINCT CASE WHEN pdk.distribusi_id IS NOT NULL THEN pdk.distribusi_id END) as dok_done,
                    COUNT(DISTINCT pd.nama_tujuan) as total_bast,
                    COUNT(DISTINCT CASE WHEN EXISTS (
                        SELECT 1 FROM paket_dokumen pdoc
                        WHERE pdoc.paket_id = pd.paket_id
                        AND (pdoc.nama_dokumen LIKE CONCAT('%', pd.nama_tujuan, '%') OR pdoc.nama_file_asli LIKE CONCAT('%', pd.nama_tujuan, '%'))
                    ) THEN pd.nama_tujuan END) as bast_done
                FROM paket_distribusi pd
                LEFT JOIN paket_dokumentasi pdk ON pd.id = pdk.distribusi_id
                GROUP BY pd.paket_id
            ) p_prog ON pk.id = p_prog.paket_id
            LEFT JOIN (
                SELECT paket_id,
                       MAX(CASE WHEN UPPER(jenis_dokumen) = 'SURAT_PESANAN' THEN 1 ELSE 0 END) AS has_sp,
                       MAX(CASE WHEN UPPER(jenis_dokumen) = 'BAST_PAKET' OR (UPPER(jenis_dokumen) = 'BAST' AND nama_dokumen NOT LIKE 'BAST - %') THEN 1 ELSE 0 END) AS has_bast_paket,
                       MAX(CASE WHEN UPPER(jenis_dokumen) = 'FAKTUR_PAJAK' THEN 1 ELSE 0 END) AS has_fp
                FROM paket_dokumen
                GROUP BY paket_id
            ) pdoc_chk ON pk.id = pdoc_chk.paket_id
            WHERE kg.kolaborasi_id = ?
              AND (
                  pk.perusahaan_id IS NULL
                  OR EXISTS (
                      SELECT 1 FROM kolaborasi_anggota km
                      WHERE km.kolaborasi_id = kg.kolaborasi_id
                        AND km.user_id = p.user_id
                        AND km.status = 'joined'
                  )
              )
            ORDER BY p.nama ASC, pk.created_at DESC
        ");
        $stmt->execute([$kolabId]);
        $rows = $stmt->fetchAll();

        if (!class_exists('PaketSetoranPasal')) {
            require_once MODEL_PATH . '/PaketSetoranPasal.php';
        }
        $setoranModel = new PaketSetoranPasal();
        $setoranSumMap = $setoranModel->getSumByPaketIds(array_column($rows, 'id'));

        $pakets = [];
        $companyStats = [];
        $summary = [
            'total_paket'       => 0,
            'total_kontrak'     => 0,
            'total_dpp'         => 0,
            'total_pasal'       => 0,
            'total_pasal_utama' => 0,
            'total_admin_fee'   => 0,
            'total_setor_pasal' => 0,
            'total_setor_utama' => 0,
            'total_setor_admin' => 0,
            'pasal_by_rate'     => [],
            'admin_by_rate'     => [],
            'total_bersih'      => 0,
            'total_items'     => 0,
            'total_units'     => 0,
            'total_lokasi'    => 0,
            'paket_selesai'   => 0,
            'paket_proses'    => 0,
            'paket_belum'     => 0,
            'order_pct'       => 0,
            'dist_pct'        => 0,
            'dok_pct'         => 0,
            'bast_pct'        => 0,
            'total_perusahaan'=> 0,
        ];

        $sumOrder = 0; $sumDist = 0; $sumDok = 0; $sumBast = 0;

        foreach ($rows as $r) {
            $itemTotal = (float)($r['total_item_harga'] ?? 0);
            $effectivePagu = ((float)($r['pagu'] ?? 0) > 0) ? (float)$r['pagu'] : $itemTotal;
            $hasNego = (!empty($r['pagu_nego']) && (float)$r['pagu_nego'] > 0);
            $acuan = $hasNego ? (float)$r['pagu_nego'] : $effectivePagu;

            $tipePotongan = $r['tipe_potongan'] ?? 'dpp';
            $dpp = calculateDPP($acuan);
            $basis = ($tipePotongan === 'kontrak') ? $acuan : $dpp;
            $persenPasal = isset($r['persen_pasal']) && $r['persen_pasal'] !== '' ? (float)$r['persen_pasal'] : 13.0;
            $persenAdmin = isset($r['persen_admin']) && $r['persen_admin'] !== '' ? (float)$r['persen_admin'] : 2.0;
            $pasalVal = calculatePasal($basis, $persenPasal);
            $adminVal = calculateAdmin($basis, $persenAdmin);
            $totalPasal = $pasalVal + $adminVal;
            $totalSetorPasal = (float)($setoranSumMap[(int)$r['id']] ?? 0);
            $persenSetorPasal = ($totalPasal > 0) ? min(100, (int)round(($totalSetorPasal / $totalPasal) * 100)) : 0;
            $setorUtamaVal = ($totalPasal > 0) ? round($totalSetorPasal * ($pasalVal / $totalPasal)) : 0;
            $setorAdminVal = max(0, $totalSetorPasal - $setorUtamaVal);
            $basisProfit = (!empty($r['pagu_diterima']) && (float)$r['pagu_diterima'] > 0) ? (float)$r['pagu_diterima'] : $dpp;
            $nilaiBersih = $basisProfit - $totalPasal;

            $totalDist = (int)$r['total_dist'];
            $totalBast = (int)$r['total_bast'];
            $orderPct = $totalDist > 0 ? (int)round(((int)$r['pesan_done'] / $totalDist) * 100) : 0;
            $distPct  = $totalDist > 0 ? (int)round(((int)$r['dist_done'] / $totalDist) * 100) : 0;
            $dokPct   = $totalDist > 0 ? (int)round(((int)$r['dok_done'] / $totalDist) * 100) : 0;
            $bastPct  = $totalBast > 0 ? (int)round(((int)$r['bast_done'] / $totalBast) * 100) : 0;

            $rawSt = strtolower(trim($r['status'] ?? 'proses'));
            if ($rawSt === 'cair' || $rawSt === 'selesai') {
                $normStatus = 'selesai';
                $summary['paket_selesai']++;
            } elseif ($rawSt === 'belum') {
                $normStatus = 'belum';
                $summary['paket_belum']++;
            } else {
                $normStatus = 'proses';
                $summary['paket_proses']++;
            }

            $compKey = (string)($r['perusahaan_nama'] ?: ('User: ' . ($r['pic_user_name'] ?? 'Lainnya')));
            if (!isset($companyStats[$compKey])) {
                $companyStats[$compKey] = [
                    'nama'          => $compKey,
                    'total_paket'   => 0,
                    'total_kontrak' => 0,
                    'selesai'       => 0,
                    'proses'        => 0,
                    'belum'         => 0,
                    'sum_order'     => 0,
                    'sum_dist'      => 0,
                    'sum_dok'         => 0,
                    'sum_bast'        => 0,
                    'total_pasal'     => 0,
                    'total_admin'     => 0,
                    'total_kewajiban' => 0,
                    'total_setor'     => 0,
                ];
            }
            $companyStats[$compKey]['total_paket']++;
            $companyStats[$compKey]['total_kontrak'] += $acuan;
            $companyStats[$compKey][$normStatus]++;
            $companyStats[$compKey]['sum_order'] += $orderPct;
            $companyStats[$compKey]['sum_dist']  += $distPct;
            $companyStats[$compKey]['sum_dok']   += $dokPct;
            $companyStats[$compKey]['sum_bast']  += $bastPct;
            $companyStats[$compKey]['total_pasal']     += $pasalVal;
            $companyStats[$compKey]['total_admin']     += $adminVal;
            $companyStats[$compKey]['total_kewajiban'] += $totalPasal;
            $companyStats[$compKey]['total_setor']     += $totalSetorPasal;

            $summary['total_paket']++;
            $summary['total_kontrak']     += $acuan;
            $summary['total_dpp']         += $dpp;
            $summary['total_pasal']       += $totalPasal;
            $summary['total_pasal_utama'] += $pasalVal;
            $summary['total_admin_fee']   += $adminVal;
            $summary['total_setor_pasal'] += $totalSetorPasal;
            $summary['total_setor_utama'] += $setorUtamaVal;
            $summary['total_setor_admin'] += $setorAdminVal;
            $summary['total_bersih']      += $nilaiBersih;

            // Kelompokkan berdasarkan tarif persentase masing-masing (untuk laporan koordinator)
            $pRateKey = (string)$persenPasal;
            if (!isset($summary['pasal_by_rate'][$pRateKey])) {
                $summary['pasal_by_rate'][$pRateKey] = ['rate' => $persenPasal, 'paket_count' => 0, 'tagihan' => 0, 'tersetor' => 0];
            }
            $summary['pasal_by_rate'][$pRateKey]['paket_count']++;
            $summary['pasal_by_rate'][$pRateKey]['tagihan']  += $pasalVal;
            $summary['pasal_by_rate'][$pRateKey]['tersetor'] += $setorUtamaVal;

            $aRateKey = (string)$persenAdmin;
            if (!isset($summary['admin_by_rate'][$aRateKey])) {
                $summary['admin_by_rate'][$aRateKey] = ['rate' => $persenAdmin, 'paket_count' => 0, 'tagihan' => 0, 'tersetor' => 0];
            }
            $summary['admin_by_rate'][$aRateKey]['paket_count']++;
            $summary['admin_by_rate'][$aRateKey]['tagihan']  += $adminVal;
            $summary['admin_by_rate'][$aRateKey]['tersetor'] += $setorAdminVal;
            $summary['total_items']   += (int)$r['total_item_count'];
            $summary['total_units']   += (float)$r['total_item_qty'];
            $summary['total_lokasi']  += $totalBast;

            $sumOrder += $orderPct;
            $sumDist  += $distPct;
            $sumDok   += $dokPct;
            $sumBast  += $bastPct;

            $pakets[] = [
                'id'              => (int)$r['id'],
                'kode_paket'      => $r['kode_paket'],
                'nama_paket'      => $r['nama_paket'],
                'tahun_anggaran'  => $r['tahun_anggaran'],
                'tags'            => $r['tags'],
                'status'          => $r['status'],
                'norm_status'     => $normStatus,
                'perusahaan_nama' => $compKey,
                'nama_group'      => $r['nama_group'],
                'effective_pagu'  => $effectivePagu,
                'acuan'           => $acuan,
                'dpp'             => $dpp,
                'total_pasal'       => $totalPasal,
                'pasal_val'         => $pasalVal,
                'admin_val'         => $adminVal,
                'persen_pasal'      => $persenPasal,
                'persen_admin'      => $persenAdmin,
                'total_setor_pasal' => $totalSetorPasal,
                'setor_pasal_val'   => $setorUtamaVal,
                'setor_admin_val'   => $setorAdminVal,
                'persen_setor_pasal'=> $persenSetorPasal,
                'total_persen'      => $persenPasal + $persenAdmin,
                'nilai_bersih'    => $nilaiBersih,
                'item_count'      => (int)$r['total_item_count'],
                'item_qty'        => (float)$r['total_item_qty'],
                'total_dist'      => $totalDist,
                'pesan_done'      => (int)$r['pesan_done'],
                'dist_done'       => (int)$r['dist_done'],
                'dok_done'        => (int)$r['dok_done'],
                'total_bast'      => $totalBast,
                'total_lokasi'    => $totalBast,
                'bast_done'       => (int)$r['bast_done'],
                'order_pct'       => $orderPct,
                'dist_pct'        => $distPct,
                'dok_pct'         => $dokPct,
                'bast_pct'        => $bastPct,
                'has_sp'          => !empty($r['has_sp']),
                'has_bast_paket'  => !empty($r['has_bast_paket']),
                'has_fp'          => !empty($r['has_fp']),
            ];
        }

        if ($summary['total_paket'] > 0) {
            $summary['order_pct'] = (int)round($sumOrder / $summary['total_paket']);
            $summary['dist_pct']  = (int)round($sumDist / $summary['total_paket']);
            $summary['dok_pct']   = (int)round($sumDok / $summary['total_paket']);
            $summary['bast_pct']  = (int)round($sumBast / $summary['total_paket']);
        }

        foreach ($companyStats as &$cs) {
            $n = max(1, $cs['total_paket']);
            $cs['order_pct'] = (int)round($cs['sum_order'] / $n);
            $cs['dist_pct']  = (int)round($cs['sum_dist'] / $n);
            $cs['dok_pct']   = (int)round($cs['sum_dok'] / $n);
            $cs['bast_pct']  = (int)round($cs['sum_bast'] / $n);
            $cs['avg_pct']   = (int)round(($cs['order_pct'] + $cs['dist_pct'] + $cs['dok_pct'] + $cs['bast_pct']) / 4);
        }
        unset($cs);

        $summary['total_perusahaan'] = count($companyStats);

        // Urutkan default berdasarkan rata-rata progres (Order, Dist, Dok, BAST) paling rendah
        usort($pakets, function ($a, $b) {
            $progA = ($a['order_pct'] + $a['dist_pct'] + $a['dok_pct'] + $a['bast_pct']);
            $progB = ($b['order_pct'] + $b['dist_pct'] + $b['dok_pct'] + $b['bast_pct']);
            if ($progA !== $progB) {
                return $progA <=> $progB;
            }
            if ($a['order_pct'] !== $b['order_pct']) {
                return $a['order_pct'] <=> $b['order_pct'];
            }
            return $b['id'] <=> $a['id'];
        });

        return [
            'pakets'       => $pakets,
            'companyStats' => array_values($companyStats),
            'summary'      => $summary,
        ];
    }

    /**
     * Analisa distribusi per tujuan penerima lintas perusahaan dalam ruang kolaborasi
     */
    public function getDistribusiPerTujuan(int $kolabId) {
        $stmt = $this->db->prepare("
            SELECT pd.id, pd.paket_id, pd.item_id, pd.nama_tujuan,
                   COALESCE(NULLIF(TRIM(pd.kab_kota), ''), lp.kab_kota) as kab_kota,
                   COALESCE(NULLIF(TRIM(pd.alamat), ''), lp.alamat_lengkap) as alamat,
                   COALESCE(NULLIF(TRIM(pd.nama_pic), ''), lp.nama_pic) as nama_pic,
                   COALESCE(NULLIF(TRIM(pd.no_kontak), ''), lp.no_kontak) as no_kontak,
                   pd.jumlah, pd.status_barang, pd.status_distribusi,
                   pd.ekspedisi, pd.no_resi,
                   pk.kode_paket, pk.nama_paket,
                   pi.komponen, pi.satuan,
                   p.id as perusahaan_id, p.nama as perusahaan_nama
            FROM kolaborasi_groups kg
            INNER JOIN paket_group pg ON kg.group_id = pg.id
            INNER JOIN paket_kegiatan pk ON pk.group_id = pg.id
            INNER JOIN paket_distribusi pd ON pd.paket_id = pk.id
            LEFT JOIN lokasi_penerima lp ON pd.lokasi_id = lp.id
            LEFT JOIN paket_items pi ON pd.item_id = pi.id
            LEFT JOIN perusahaan p ON pk.perusahaan_id = p.id
            WHERE kg.kolaborasi_id = ?
              AND (
                  pk.perusahaan_id IS NULL
                  OR EXISTS (
                      SELECT 1 FROM kolaborasi_anggota km
                      WHERE km.kolaborasi_id = kg.kolaborasi_id
                        AND km.user_id = p.user_id
                        AND km.status = 'joined'
                  )
              )
            ORDER BY pd.nama_tujuan ASC, p.nama ASC, pk.id DESC
        ");
        $stmt->execute([$kolabId]);
        $rows = $stmt->fetchAll();

        $tujuanMap = [];
        $totals = ['tujuan' => 0, 'items' => 0, 'terkirim' => 0, 'sedang_dikirim' => 0, 'belum_dipesan' => 0];

        foreach ($rows as $r) {
            $rawTujuan = trim((string)($r['nama_tujuan'] ?? ''));
            if ($rawTujuan === '') continue;
            $key = mb_strtoupper($rawTujuan);

            if (!isset($tujuanMap[$key])) {
                $tujuanMap[$key] = [
                    'key'              => $key,
                    'nama_tujuan'      => $rawTujuan,
                    'kab_kota'         => trim((string)($r['kab_kota'] ?? '')),
                    'alamat'           => trim((string)($r['alamat'] ?? '')),
                    'nama_pic'         => trim((string)($r['nama_pic'] ?? '')),
                    'no_kontak'        => trim((string)($r['no_kontak'] ?? '')),
                    'paket_ids'        => [],
                    'perusahaan_names' => [],
                    'cnt_terkirim'     => 0,
                    'cnt_sedang'       => 0,
                    'cnt_belum'        => 0,
                    'items'            => [],
                ];
            }

            if ($tujuanMap[$key]['kab_kota'] === '' && !empty($r['kab_kota'])) $tujuanMap[$key]['kab_kota'] = trim($r['kab_kota']);
            if ($tujuanMap[$key]['alamat'] === '' && !empty($r['alamat'])) $tujuanMap[$key]['alamat'] = trim($r['alamat']);
            if ($tujuanMap[$key]['nama_pic'] === '' && !empty($r['nama_pic'])) $tujuanMap[$key]['nama_pic'] = trim($r['nama_pic']);
            if ($tujuanMap[$key]['no_kontak'] === '' && !empty($r['no_kontak'])) $tujuanMap[$key]['no_kontak'] = trim($r['no_kontak']);

            $tujuanMap[$key]['paket_ids'][(int)$r['paket_id']] = true;
            if (!empty($r['perusahaan_nama'])) {
                $tujuanMap[$key]['perusahaan_names'][$r['perusahaan_nama']] = true;
            }

            $isOrdered = (($r['status_barang'] ?? '') === 'Sudah Dipesan');
            $sDist = trim((string)($r['status_distribusi'] ?? ''));
            if (!$isOrdered) {
                $bucket = 'belum_dipesan';
                $statusLabel = 'Belum Dipesan';
                $tujuanMap[$key]['cnt_belum']++;
                $totals['belum_dipesan']++;
            } elseif ($sDist === 'Tiba di Tujuan' || $sDist === 'Tiba di Gudang') {
                $bucket = 'terkirim';
                $statusLabel = $sDist;
                $tujuanMap[$key]['cnt_terkirim']++;
                $totals['terkirim']++;
            } else {
                $bucket = 'sedang_dikirim';
                $statusLabel = $sDist !== '' ? $sDist : 'Sudah Dipesan / Menunggu Kirim';
                $tujuanMap[$key]['cnt_sedang']++;
                $totals['sedang_dikirim']++;
            }

            $totals['items']++;
            $tujuanMap[$key]['items'][] = [
                'kode_paket'      => $r['kode_paket'] ?: ('#' . $r['paket_id']),
                'nama_paket'      => $r['nama_paket'] ?? '-',
                'perusahaan_nama' => $r['perusahaan_nama'] ?? '-',
                'komponen'        => $r['komponen'] ?? '-',
                'jumlah'          => (float)($r['jumlah'] ?? 0),
                'satuan'          => $r['satuan'] ?: 'Unit',
                'bucket'          => $bucket,
                'status_label'    => $statusLabel,
                'ekspedisi'       => trim((string)($r['ekspedisi'] ?? '')),
                'no_resi'         => trim((string)($r['no_resi'] ?? '')),
            ];
        }

        $list = [];
        foreach ($tujuanMap as $t) {
            $t['total_paket']      = count($t['paket_ids']);
            $t['total_perusahaan'] = count($t['perusahaan_names']);
            $t['total_items']      = count($t['items']);
            $t['pending_count']    = $t['cnt_sedang'] + $t['cnt_belum'];
            unset($t['paket_ids'], $t['perusahaan_names']);
            $list[] = $t;
        }

        // Prioritaskan tujuan yang masih punya barang perlu dikirim / dipesan terbanyak
        usort($list, function ($a, $b) {
            if ($a['pending_count'] !== $b['pending_count']) {
                return $b['pending_count'] <=> $a['pending_count'];
            }
            if ($a['total_items'] !== $b['total_items']) {
                return $b['total_items'] <=> $a['total_items'];
            }
            return strcmp($a['nama_tujuan'], $b['nama_tujuan']);
        });

        $totals['tujuan'] = count($list);
        return ['tujuanList' => $list, 'totals' => $totals];
    }

    /**
     * Ambil 1 paket yang terverifikasi berada di dalam kolaborasi untuk popup read-only
     */
    public function getPaketInKolaborasi(int $kolabId, string $idOrKode) {
        $stmt = $this->db->prepare("
            SELECT pk.id, pk.kode_paket, pk.nama_paket, pk.nomor_sp, pk.kab_kota,
                   pk.tahun_anggaran, pk.tags, pk.pagu, pk.pagu_nego,
                   pk.tipe_potongan, pk.persen_pasal, pk.persen_admin, pk.status,
                   p.nama as perusahaan_nama, pg.nama_group
            FROM kolaborasi_groups kg
            INNER JOIN paket_kegiatan pk ON pk.group_id = kg.group_id
            LEFT JOIN perusahaan p ON pk.perusahaan_id = p.id
            LEFT JOIN paket_group pg ON pk.group_id = pg.id
            WHERE kg.kolaborasi_id = ?
              AND (pk.kode_paket = ? OR pk.id = ?)
            LIMIT 1
        ");
        $stmt->execute([$kolabId, $idOrKode, is_numeric($idOrKode) ? (int)$idOrKode : -1]);
        return $stmt->fetch();
    }

    /**
     * Ambil data read-only untuk modal detail di halaman Kolaborasi / Monitoring Publik
     * STRICT PRIVACY: Tidak menyertakan harga belanja toko, supplier/toko, HPP, atau profit.
     */
    public function getReadonlyModalData(int $kolabId, string $idOrKode): ?array {
        $paket = $this->getPaketInKolaborasi($kolabId, $idOrKode);
        if (!$paket) return null;

        $paketId = (int)$paket['id'];

        require_once MODEL_PATH . '/PaketItem.php';
        require_once MODEL_PATH . '/PaketDistribusi.php';
        require_once MODEL_PATH . '/PaketDokumentasi.php';
        require_once MODEL_PATH . '/PaketDokumen.php';

        $itemModel = new PaketItem();
        $distModel = new PaketDistribusi();
        $fotoModel = new PaketDokumentasi();
        $dokModel  = new PaketDokumen();

        $items = $itemModel->getByPaketId($paketId);
        $itemSummary = $itemModel->getSummaryByPaketId($paketId);
        $rawDist = $distModel->getByPaketId($paketId);
        $groupedDistribusi = $distModel->getGroupedByTujuan($paketId);
        $fotos = $fotoModel->getByPaketId($paketId);
        $dokumentasiMap = $fotoModel->getGroupedByDistribusi($paketId);
        $dokumens = $dokModel->getByPaketId($paketId);

        // Sanitasi distribusi: hapus harga_satuan (harga beli toko) dan nama_toko/supplier
        $distribusi = array_map(function ($d) {
            return [
                'id'               => (int)$d['id'],
                'item_id'          => (int)$d['item_id'],
                'nama_item'        => $d['nama_item'] ?? $d['nama_komponen'] ?? '-',
                'nama_komponen'    => $d['nama_komponen'] ?? $d['nama_item'] ?? '-',
                'satuan'           => $d['satuan'] ?? 'Unit',
                'nama_tujuan'      => $d['nama_tujuan'] ?? '-',
                'alamat_tujuan'    => $d['alamat_tujuan'] ?? '',
                'kabupaten'        => $d['kabupaten'] ?? '',
                'jumlah'           => (float)($d['jumlah'] ?? 0),
                'status_barang'    => $d['status_barang'] ?? 'Belum Dipesan',
                'status_distribusi'=> $d['status_distribusi'] ?? 'Belum Dikirim',
            ];
        }, $rawDist);

        $itemTotal = (float)($itemSummary['grand_total'] ?? 0);
        $effectivePagu = ($itemTotal > 0) ? $itemTotal : (float)$paket['pagu'];
        $hasNego = (!empty($paket['pagu_nego']) && (float)$paket['pagu_nego'] > 0);
        $acuan = $hasNego ? (float)$paket['pagu_nego'] : $effectivePagu;
        $dpp = calculateDPP($acuan);
        $basis = (($paket['tipe_potongan'] ?? 'dpp') === 'kontrak') ? $acuan : $dpp;
        $persenPasal = isset($paket['persen_pasal']) && $paket['persen_pasal'] !== '' ? (float)$paket['persen_pasal'] : 13.0;
        $persenAdmin = isset($paket['persen_admin']) && $paket['persen_admin'] !== '' ? (float)$paket['persen_admin'] : 2.0;
        $totalPasal = calculatePasal($basis, $persenPasal) + calculateAdmin($basis, $persenAdmin);
        $nilaiBersih = $dpp - $totalPasal;

        return [
            'paket'             => $paket,
            'items'             => $items,
            'distribusi'        => $distribusi,
            'groupedDistribusi' => $groupedDistribusi,
            'fotos'             => $fotos,
            'dokumentasiMap'    => $dokumentasiMap,
            'dokumens'          => $dokumens,
            'finansial'         => [
                'effective_pagu' => $effectivePagu,
                'acuan'          => $acuan,
                'dpp'            => $dpp,
                'persen_pasal'   => $persenPasal,
                'persen_admin'   => $persenAdmin,
                'total_pasal'    => $totalPasal,
                'nilai_bersih'   => $nilaiBersih,
            ],
        ];
    }

    /**
     * Analisa Kelengkapan Dokumen per Paket -> per Tujuan
     * Syarat: Pemesanan di (paket, tujuan) sudah 100%, tetapi Dokumentasi atau BAST belum 100%.
     */
    public function getKelengkapanDokumen(int $kolabId): array {
        $stmt = $this->db->prepare("
            SELECT pd.id, pd.paket_id, pd.item_id, pd.nama_tujuan, pd.kab_kota,
                   pd.jumlah, pd.status_barang, pd.status_distribusi,
                   pd.ekspedisi, pd.no_resi,
                   pk.kode_paket, pk.nama_paket, pk.is_dok_selesai,
                   pi.komponen, pi.satuan,
                   p.nama as perusahaan_nama,
                   COALESCE(pdk.dok_cnt, 0) as dok_cnt
            FROM kolaborasi_groups kg
            INNER JOIN paket_group pg ON kg.group_id = pg.id
            INNER JOIN paket_kegiatan pk ON pk.group_id = pg.id
            INNER JOIN paket_distribusi pd ON pd.paket_id = pk.id
            LEFT JOIN paket_items pi ON pd.item_id = pi.id
            LEFT JOIN perusahaan p ON pk.perusahaan_id = p.id
            LEFT JOIN (
                SELECT distribusi_id, COUNT(*) as dok_cnt
                FROM paket_dokumentasi
                GROUP BY distribusi_id
            ) pdk ON pd.id = pdk.distribusi_id
            WHERE kg.kolaborasi_id = ?
              AND (
                  pk.perusahaan_id IS NULL
                  OR EXISTS (
                      SELECT 1 FROM kolaborasi_anggota km
                      WHERE km.kolaborasi_id = kg.kolaborasi_id
                        AND km.user_id = p.user_id
                        AND km.status = 'joined'
                  )
              )
            ORDER BY pk.nama_paket ASC, pd.nama_tujuan ASC, pd.id ASC
        ");
        $stmt->execute([$kolabId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return ['groups' => [], 'total_items' => 0];
        }

        // Ambil seluruh dokumen BAST paket yang terlibat
        $paketIds = array_values(array_unique(array_map('intval', array_column($rows, 'paket_id'))));
        $docsByPaket = [];
        if (!empty($paketIds)) {
            $ph = implode(',', array_fill(0, count($paketIds), '?'));
            $dStmt = $this->db->prepare("SELECT paket_id, nama_dokumen, nama_file_asli FROM paket_dokumen WHERE paket_id IN ($ph)");
            $dStmt->execute($paketIds);
            foreach ($dStmt->fetchAll(PDO::FETCH_ASSOC) as $doc) {
                $docsByPaket[(int)$doc['paket_id']][] = $doc;
            }
        }

        // Kelompokkan per (paket_id, nama_tujuan)
        $grouped = [];
        foreach ($rows as $r) {
            $rawTujuan = trim((string)($r['nama_tujuan'] ?? ''));
            if ($rawTujuan === '') continue;
            $pid = (int)$r['paket_id'];
            $gKey = $pid . '|' . mb_strtoupper($rawTujuan);

            if (!isset($grouped[$gKey])) {
                $grouped[$gKey] = [
                    'paket_id'        => $pid,
                    'kode_paket'      => $r['kode_paket'] ?: ('#' . $pid),
                    'nama_paket'      => $r['nama_paket'] ?? '-',
                    'perusahaan_nama' => $r['perusahaan_nama'] ?? '-',
                    'is_dok_selesai'  => ((int)($r['is_dok_selesai'] ?? 0) === 1),
                    'nama_tujuan'     => $rawTujuan,
                    'kab_kota'        => trim((string)($r['kab_kota'] ?? '')),
                    'all_ordered'     => true,
                    'all_dok_done'    => true,
                    'bast_done'       => false,
                    'rows'            => [],
                ];
            }

            if (($r['status_barang'] ?? '') !== 'Sudah Dipesan') {
                $grouped[$gKey]['all_ordered'] = false;
            }

            $hasDok = $grouped[$gKey]['is_dok_selesai'] || ((int)($r['dok_cnt'] ?? 0) > 0);
            if (!$hasDok) {
                $grouped[$gKey]['all_dok_done'] = false;
            }

            $r['_has_dok'] = $hasDok;
            $grouped[$gKey]['rows'][] = $r;
        }

        // Cek BAST & filter hanya yang pemesanan 100% TAPI (dok atau bast belum 100%)
        $resultGroups = [];
        $totalItems = 0;

        foreach ($grouped as $g) {
            if (!$g['all_ordered']) {
                continue;
            }

            $bastDone = false;
            foreach (($docsByPaket[$g['paket_id']] ?? []) as $doc) {
                if (stripos((string)$doc['nama_dokumen'], $g['nama_tujuan']) !== false
                    || stripos((string)$doc['nama_file_asli'], $g['nama_tujuan']) !== false) {
                    $bastDone = true;
                    break;
                }
            }
            $g['bast_done'] = $bastDone;

            // Jika dokumentasi & BAST di tujuan ini sudah 100%, tidak perlu ditampilkan
            if ($g['all_dok_done'] && $g['bast_done']) {
                continue;
            }

            $itemsOut = [];
            foreach ($g['rows'] as $r) {
                $sDist = trim((string)($r['status_distribusi'] ?? ''));
                if ($sDist === 'Tiba di Tujuan' || $sDist === 'Tiba di Gudang') {
                    $statusLabel = 'SAMPAI';
                } elseif ($sDist === 'Tiba di Rumah' || stripos($sDist, 'rumah') !== false) {
                    $statusLabel = $sDist !== '' ? strtoupper($sDist) : 'TRANSIT';
                } elseif ($sDist !== '') {
                    $statusLabel = strtoupper($sDist);
                } else {
                    $statusLabel = 'BELUM DIKIRIM';
                }

                $missing = [];
                if (!$g['bast_done']) {
                    $missing[] = 'BAST';
                }
                if (!$r['_has_dok']) {
                    $missing[] = 'DOKUMENTASI';
                }

                $itemsOut[] = [
                    'nama_barang'   => $r['komponen'] ?? '-',
                    'jumlah'        => (float)($r['jumlah'] ?? 0),
                    'satuan'        => $r['satuan'] ?: 'Unit',
                    'ekspedisi'     => trim((string)($r['ekspedisi'] ?? '')),
                    'no_resi'       => trim((string)($r['no_resi'] ?? '')),
                    'status_label'  => $statusLabel,
                    'has_dok'       => $r['_has_dok'],
                    'tindak_lanjut' => !empty($missing) ? implode(', ', $missing) : '-',
                ];
                $totalItems++;
            }

            unset($g['rows']);
            $g['items'] = $itemsOut;
            $resultGroups[] = $g;
        }

        return [
            'groups'      => $resultGroups,
            'total_items' => $totalItems,
        ];
    }
}
