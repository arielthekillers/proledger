<?php
/**
 * ProLedger - Sync API Controller
 * Menyediakan endpoint aman agar aplikasi lokal dapat menarik snapshot database online
 * tanpa perlu membuka port MySQL ke publik.
 */

class SyncController {
    /**
     * Cek status endpoint sync
     */
    public function ping() {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'app'     => APP_NAME,
            'time'    => date('c'),
        ]);
        exit;
    }

    /**
     * Export struktur & data database online sebagai JSON terkompresi gzip
     * Autentikasi:
     * 1. Header X-Sync-Key (atau POST sync_key) cocok dengan SYNC_API_KEY di env server, ATAU
     * 2. Jika SYNC_API_KEY belum diset di server, verifikasi email & password user role 'admin'
     */
    public function export() {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Method Not Allowed. Gunakan POST.']);
            exit;
        }

        $db = Database::getInstance()->getConnection();

        if (!$this->isAuthorized($db)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Akses ditolak. SYNC_API_KEY atau kredensial admin tidak valid.',
            ]);
            exit;
        }

        try {
            $tables = [];
            $views = [];

            $tblStmt = $db->query("SHOW FULL TABLES");
            $baseTableNames = [];
            $viewNames = [];
            while ($row = $tblStmt->fetch(PDO::FETCH_NUM)) {
                $name = $row[0];
                $type = strtoupper((string)($row[1] ?? 'BASE TABLE'));
                if ($type === 'VIEW') {
                    $viewNames[] = $name;
                } else {
                    $baseTableNames[] = $name;
                }
            }

            foreach ($baseTableNames as $table) {
                $createRow = $db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
                $createSql = $createRow[1] ?? '';
                if ($createSql === '') continue;

                $colInfo = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
                $columns = array_column($colInfo, 'Field');

                $dataStmt = $db->query("SELECT * FROM `{$table}`");
                $rows = $dataStmt->fetchAll(PDO::FETCH_NUM);

                $tables[] = [
                    'name'       => $table,
                    'create_sql' => $createSql,
                    'columns'    => $columns,
                    'rows'       => $rows,
                ];
            }

            foreach ($viewNames as $view) {
                $vRow = $db->query("SHOW CREATE VIEW `{$view}`")->fetch(PDO::FETCH_NUM);
                if (!empty($vRow[1])) {
                    $vSql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s+/i', '', $vRow[1]);
                    $views[] = [
                        'name'       => $view,
                        'create_sql' => $vSql,
                    ];
                }
            }

            $payload = json_encode([
                'success'      => true,
                'generated_at' => date('c'),
                'table_count'  => count($tables),
                'tables'       => $tables,
                'views'        => $views,
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            if ($payload === false) {
                throw new RuntimeException('Gagal meng-encode payload JSON: ' . json_last_error_msg());
            }

            if (function_exists('gzencode')) {
                $gz = gzencode($payload, 6);
                header('Content-Type: application/x-gzip');
                header('X-Sync-Format: json-gzip');
                header('Content-Length: ' . strlen($gz));
                echo $gz;
            } else {
                header('Content-Type: application/json');
                header('X-Sync-Format: json');
                echo $payload;
            }
            exit;
        } catch (Throwable $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Gagal mengekspor database: ' . $e->getMessage(),
            ]);
            exit;
        }
    }

    private function isAuthorized(PDO $db): bool {
        $serverKey = trim((string)(getenv('SYNC_API_KEY') ?: ($_ENV['SYNC_API_KEY'] ?? ($_SERVER['SYNC_API_KEY'] ?? ''))));
        $providedKey = trim((string)($_SERVER['HTTP_X_SYNC_KEY'] ?? ($_POST['sync_key'] ?? '')));

        if ($serverKey !== '') {
            return $providedKey !== '' && hash_equals($serverKey, $providedKey);
        }

        // Fallback jika SYNC_API_KEY belum diset di env server: wajib login admin valid
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($email === '' || $password === '') {
            return false;
        }

        $stmt = $db->prepare("SELECT id, password, role FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || ($user['role'] ?? '') !== 'admin') {
            return false;
        }

        return password_verify($password, (string)($user['password'] ?? ''));
    }
}
