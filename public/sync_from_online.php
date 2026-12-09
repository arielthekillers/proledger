<?php
/**
 * Local Browser Sync UI: http://localhost:8000/sync_from_online.php
 * Local PHP -> Online Sync API (/sync/export) -> Online DB -> Local PHP -> Local DB
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (php_sapi_name() === 'cli');
$localDbHost = strtolower(trim((string)DB_HOST));
$isLocalDb = in_array($localDbHost, ['localhost', '127.0.0.1', '::1'], true);

if (!$isCli) {
    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
    $httpHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
    $isLocalRequest = in_array($remoteAddr, ['127.0.0.1', '::1'], true)
        && in_array($httpHost, ['localhost', '127.0.0.1'], true);

    if (!$isLocalRequest || !$isLocalDb) {
        http_response_code(403);
        exit('Akses ditolak: Halaman sync ini hanya boleh dijalankan di server lokal (localhost).');
    }
} elseif (!$isLocalDb) {
    fwrite(STDERR, "[!] DIBATALKAN: DB_HOST bukan localhost/127.0.0.1.\n");
    exit(1);
}

function syncEnvVal(string $key, string $default = ''): string {
    $v = getenv($key);
    if ($v === false) {
        $v = $_ENV[$key] ?? ($_SERVER[$key] ?? $default);
    }
    return trim((string)$v);
}

function runLocalDbSync(string $syncUrl, string $syncKey, string $adminEmail, string $adminPass): array {
    $startTime = microtime(true);
    $logs = [];

    $syncUrl = rtrim($syncUrl, '/');
    if ($syncUrl === '') {
        throw new RuntimeException('SYNC_API_URL belum diisi.');
    }

    $endpoint = $syncUrl . '/sync/export';
    $postFields = http_build_query([
        'sync_key' => $syncKey,
        'email'    => $adminEmail,
        'password' => $adminPass,
    ]);

    $rawResponse = false;
    $httpCode = 0;
    $curlErr = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        $headers = ['Accept: application/x-gzip, application/json'];
        if ($syncKey !== '') {
            $headers[] = 'X-Sync-Key: ' . $syncKey;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $rawResponse = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
    } else {
        $headerStr = "Content-Type: application/x-www-form-urlencoded\r\n";
        if ($syncKey !== '') {
            $headerStr .= "X-Sync-Key: {$syncKey}\r\n";
        }
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => $headerStr,
                'content'       => $postFields,
                'timeout'       => 180,
                'ignore_errors' => true,
            ],
        ]);
        $rawResponse = @file_get_contents($endpoint, false, $ctx);
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int)$m[1];
        }
    }

    if ($rawResponse === false || $rawResponse === '') {
        throw new RuntimeException('Tidak bisa menghubungi Sync API: ' . ($curlErr ?: "HTTP {$httpCode}"));
    }

    $jsonText = $rawResponse;
    if (substr($rawResponse, 0, 2) === "\x1f\x8b" && function_exists('gzdecode')) {
        $decodedGz = @gzdecode($rawResponse);
        if ($decodedGz !== false) {
            $jsonText = $decodedGz;
        }
    }

    $data = json_decode($jsonText, true);
    if (!is_array($data)) {
        throw new RuntimeException("Respons server bukan JSON valid (HTTP {$httpCode}). Pastikan SyncController sudah ter-deploy di server online.");
    }
    if (empty($data['success']) || $httpCode >= 400) {
        throw new RuntimeException(($data['message'] ?? 'Server menolak permintaan sync.') . " (HTTP {$httpCode})");
    }

    $tables = $data['tables'] ?? [];
    $views = $data['views'] ?? [];
    $sizeKb = number_format(strlen($rawResponse) / 1024, 1);

    $localDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $localPdo = new PDO($localDsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $onlineTableNames = array_column($tables, 'name');
    $localTables = [];
    $localViews = [];
    $lStmt = $localPdo->query("SHOW FULL TABLES");
    while ($lRow = $lStmt->fetch(PDO::FETCH_NUM)) {
        if (strtoupper((string)($lRow[1] ?? 'BASE TABLE')) === 'VIEW') {
            $localViews[] = $lRow[0];
        } else {
            $localTables[] = $lRow[0];
        }
    }

    try {
        $supportedCollations = [];
        foreach ($localPdo->query("SHOW COLLATION")->fetchAll(PDO::FETCH_ASSOC) as $colRow) {
            $supportedCollations[strtolower($colRow['Collation'])] = true;
        }

        $localPdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $localPdo->exec("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");

        foreach ($localViews as $lv) {
            $localPdo->exec("DROP VIEW IF EXISTS `{$lv}`");
        }
        foreach (array_diff($localTables, $onlineTableNames) as $extraTbl) {
            $localPdo->exec("DROP TABLE IF EXISTS `{$extraTbl}`");
        }

        $totalRows = 0;
        $batchSize = 500;

        foreach ($tables as $tbl) {
            $tStart = microtime(true);
            $table = $tbl['name'];
            $createSql = $tbl['create_sql'] ?? '';
            $columns = $tbl['columns'] ?? [];
            $rows = $tbl['rows'] ?? [];
            if ($createSql === '') continue;

            // Ganti collation dari MariaDB/MySQL versi baru (mis. utf8mb4_uca1400_ai_ci) jika tidak dikenali DB lokal
            $createSql = preg_replace_callback('/\b(utf8mb4_[a-z0-9_]+)\b/i', function ($m) use ($supportedCollations) {
                return isset($supportedCollations[strtolower($m[1])]) ? $m[1] : 'utf8mb4_unicode_ci';
            }, $createSql);

            $localPdo->exec("DROP TABLE IF EXISTS `{$table}`");
            $localPdo->exec($createSql);

            $copied = count($rows);
            if ($copied > 0 && !empty($columns)) {
                $colList = implode(', ', array_map(fn($c) => '`' . $c . '`', $columns));
                $batchValues = [];
                foreach ($rows as $r) {
                    $quoted = [];
                    foreach ($r as $val) {
                        $quoted[] = ($val === null) ? 'NULL' : $localPdo->quote((string)$val);
                    }
                    $batchValues[] = '(' . implode(', ', $quoted) . ')';
                    if (count($batchValues) >= $batchSize) {
                        $localPdo->exec("INSERT INTO `{$table}` ({$colList}) VALUES " . implode(', ', $batchValues));
                        $batchValues = [];
                    }
                }
                if (!empty($batchValues)) {
                    $localPdo->exec("INSERT INTO `{$table}` ({$colList}) VALUES " . implode(', ', $batchValues));
                }
            }

            $totalRows += $copied;
            $logs[] = [
                'table' => $table,
                'rows'  => $copied,
                'time'  => number_format(microtime(true) - $tStart, 2) . 's',
            ];
        }

        foreach ($views as $v) {
            if (!empty($v['create_sql'])) {
                $localPdo->exec("DROP VIEW IF EXISTS `{$v['name']}`");
                $localPdo->exec($v['create_sql']);
            }
        }

        $localPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (Throwable $e) {
        try { $localPdo->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Throwable $ignored) {}
        throw $e;
    }

    return [
        'total_tables' => count($logs),
        'total_rows'   => $totalRows,
        'size_kb'      => $sizeKb,
        'elapsed'      => number_format(microtime(true) - $startTime, 2) . 's',
        'logs'         => $logs,
    ];
}

$syncUrl = syncEnvVal('SYNC_API_URL', 'https://simpaket.sintesacorp.id');
$syncKey = syncEnvVal('SYNC_API_KEY');
$adminEmail = syncEnvVal('SYNC_ADMIN_EMAIL');
$adminPass = syncEnvVal('SYNC_ADMIN_PASSWORD');

if ($isCli) {
    try {
        $res = runLocalDbSync($syncUrl, $syncKey, $adminEmail, $adminPass);
        echo "[SELESAI] {$res['total_tables']} tabel, {$res['total_rows']} baris ({$res['size_kb']} KB) dalam {$res['elapsed']}.\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "[GAGAL] " . $e->getMessage() . "\n");
        exit(1);
    }
    exit;
}

$result = null;
$errorMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postUrl   = trim((string)($_POST['sync_url'] ?? $syncUrl));
    $postKey   = trim((string)($_POST['sync_key'] ?? $syncKey));
    $postEmail = trim((string)($_POST['email'] ?? $adminEmail));
    $postPass  = (string)($_POST['password'] ?? $adminPass);

    try {
        $result = runLocalDbSync($postUrl, $postKey, $postEmail, $postPass);
        $syncUrl = $postUrl;
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sync Database Online -> Lokal</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4 font-sans text-slate-800">
    <div class="w-full max-w-xl bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div>
                <h1 class="text-base font-bold">Sync Database Online &rarr; Lokal</h1>
                <p class="text-xs text-slate-300">Local PHP &rarr; Online Sync API &rarr; Online DB &rarr; Local DB (<?= htmlspecialchars(DB_NAME) ?>)</p>
            </div>
            <a href="/" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-xs font-semibold">Dashboard</a>
        </div>

        <div class="p-6 space-y-4">
            <?php if ($errorMsg): ?>
                <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
                    <strong>Gagal:</strong> <?= htmlspecialchars($errorMsg) ?>
                </div>
            <?php endif; ?>

            <?php if ($result): ?>
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs space-y-2">
                    <div class="font-bold text-sm">Sinkronisasi Selesai!</div>
                    <div>Total <strong><?= (int)$result['total_tables'] ?> tabel</strong> dan <strong><?= number_format($result['total_rows']) ?> baris</strong> (<?= htmlspecialchars($result['size_kb']) ?> KB) tersinkron dalam <strong><?= htmlspecialchars($result['elapsed']) ?></strong>.</div>
                    <div class="max-h-52 overflow-y-auto bg-white rounded-lg border border-emerald-200 divide-y divide-slate-100 mt-2">
                        <?php foreach ($result['logs'] as $lg): ?>
                            <div class="px-3 py-1.5 flex items-center justify-between text-[11px]">
                                <span class="font-mono font-semibold text-slate-700"><?= htmlspecialchars($lg['table']) ?></span>
                                <span class="text-slate-500"><?= (int)$lg['rows'] ?> baris &bull; <?= htmlspecialchars($lg['time']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-3" onsubmit="const b=document.getElementById('btnSyncNow'); b.disabled=true; b.textContent='Sedang Menyinkronkan...';">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">URL Server Online</label>
                    <input type="url" name="sync_url" required value="<?= htmlspecialchars($syncUrl) ?>"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-blue-500 focus:bg-white">
                </div>

                <?php if ($syncKey !== ''): ?>
                    <div class="p-2.5 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-xs">
                        Menggunakan <strong>SYNC_API_KEY</strong> dari file <code>.env</code>.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Email Admin Online</label>
                            <input type="email" name="email" value="<?= htmlspecialchars($adminEmail) ?>" placeholder="admin@email.com"
                                   class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-blue-500 focus:bg-white">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Password Admin Online</label>
                            <input type="password" name="password" placeholder="••••••••"
                                   class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-blue-500 focus:bg-white">
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-400">Atau isi <code>SYNC_API_KEY</code> di <code>.env</code> lokal &amp; Coolify agar tidak perlu mengetik login admin.</p>
                <?php endif; ?>

                <button type="submit" id="btnSyncNow"
                        class="w-full py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs cursor-pointer shadow-sm transition-colors">
                    Sync Database Sekarang
                </button>
            </form>
        </div>
    </div>
</body>
</html>
