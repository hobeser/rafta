<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function usage(): void {
    echo "Rafta local launcher\n";
    echo "  php rafta.php                 Start your shop (first-run setup if needed).\n";
    echo "  php rafta.php demo            Start a fresh, isolated sample shop.\n";
    echo "  php rafta.php demo --port=8080 Use a different local port.\n";
    echo "  php rafta.php --help          Show this help.\n";
    echo "Requires PHP 8.1+ with pdo_sqlite and mbstring. Local use only.\n";
}
if (in_array('--help', $argv, true) || in_array('-h', $argv, true)) { usage(); exit; }
if (PHP_VERSION_ID < 80100 || !extension_loaded('pdo_sqlite') || !extension_loaded('mbstring') || !function_exists('proc_open')) {
    fwrite(STDERR, "PHP 8.1+ with pdo_sqlite, mbstring and proc_open is required.\n");
    exit(1);
}
$demo = false; $port = 8000;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === 'demo' && !$demo) { $demo = true; continue; }
    if (preg_match('/^--port=([0-9]{1,5})$/D', $arg, $m) && (int)$m[1] >= 1024 && (int)$m[1] <= 65535) {
        $port = (int)$m[1]; continue;
    }
    fwrite(STDERR, "Unknown or invalid argument: $arg\n"); usage(); exit(1);
}

require_once __DIR__ . '/src/core.php';
$demoDir = null; $demoPath = null; $process = null;
try {
    if ($demo) {
        require_once __DIR__ . '/src/demo.php';
        // Discard any inherited production database setting. Each launch creates an independent database.
        $demoDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rafta-demo-' . bin2hex(random_bytes(12));
        if (!mkdir($demoDir, 0700)) throw new RuntimeException('Could not create an isolated demo directory.');
        $demoPath = $demoDir . DIRECTORY_SEPARATOR . 'demo.sqlite';
        $accounts = seed_demo($demoPath);
        db(':memory:'); // Close the seed connection before serving.
        putenv('RAFTA_DB=' . $demoPath);
        putenv('RAFTA_DEMO=1');
    } else {
        putenv('RAFTA_DEMO');
        $path = getenv('RAFTA_DB') ?: ROOT . '/data/rafta.sqlite';
        if (!is_dir(dirname($path)) || !is_writable(dirname($path))) {
            throw new RuntimeException('The database directory must exist and be writable: ' . dirname($path));
        }
    }
    $url = "http://127.0.0.1:$port";
    echo "\nRafta " . ($demo ? "DEMO (sample data only)" : "local shop") . "\n";
    echo "Open $url in your browser. Press Ctrl+C in this terminal to stop.\n";
    if ($demo) {
        echo "Admin: demo-admin / {$accounts['admin']}\n";
        echo "Staff: demo-staff / {$accounts['staff']}\n";
        echo "This demo is separate from your store and starts fresh every time.\n";
    }
    // Array arguments avoid shell quoting issues on paths containing spaces or accented characters.
    $args = [PHP_BINARY];
    if ($demo) array_push($args, '-d', 'session.save_path=' . $demoDir);
    array_push($args, '-S', "127.0.0.1:$port", '-t', __DIR__ . '/public');
    $process = proc_open($args,
        [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, __DIR__);
    if (!is_resource($process)) throw new RuntimeException('Could not start the local PHP server.');
    $exit = proc_close($process); $process = null;
} catch (Throwable $e) {
    fwrite(STDERR, 'Rafta: ' . $e->getMessage() . "\n"); $exit = 1;
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    if ($demoPath !== null) {
        db(':memory:');
        foreach ([$demoPath, $demoPath . '-wal', $demoPath . '-shm'] as $file) if (is_file($file)) @unlink($file);
        // Only the demo-specific session files in the generated directory are removed.
        foreach (glob($demoDir . DIRECTORY_SEPARATOR . 'sess_*') ?: [] as $file) if (is_file($file)) @unlink($file);
        @rmdir($demoDir);
    }
}
exit($exit);
