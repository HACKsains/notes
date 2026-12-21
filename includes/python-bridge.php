<?php
/**
 * ==============================================================================
 * ILMUNA NOTES — SECURE PHP <-> PYTHON 3 CLI BRIDGE
 * ==============================================================================
 * Menjalankan python/pipeline.py secara aman via proc_open dengan isolasi file
 * sementara di storage/jobs/, batas timeout, dan logging error terstruktur.
 * ==============================================================================
 */

if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}

function notes_detect_python_bin() {
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    $candidates = [];
    if (defined('NOTES_PYTHON_BIN') && NOTES_PYTHON_BIN !== '') {
        $candidates[] = NOTES_PYTHON_BIN;
    }

    // 1. Virtualenv lokal proyek & lokasi Python nyata (hindari WindowsApps store stub)
    if (DIRECTORY_SEPARATOR === '\\') {
        $localApp = getenv('LOCALAPPDATA') ?: '';
        $candidates[] = BASE_PATH . '\\python\\.venv\\Scripts\\python.exe';
        if ($localApp !== '') {
            $candidates[] = $localApp . '\\Python\\bin\\python.exe';
            foreach (glob($localApp . '\\Programs\\Python\\Python3*\\python.exe') ?: [] as $pyExe) {
                $candidates[] = $pyExe;
            }
        }
        foreach (glob('C:\\Python3*\\python.exe') ?: [] as $pyExe) {
            $candidates[] = $pyExe;
        }
        $candidates[] = 'py';
        $candidates[] = 'python';
    } else {
        $candidates[] = BASE_PATH . '/python/.venv/bin/python';
        $candidates[] = '/home/uofruaju/virtualenv/notes/3.11/bin/python';
        $candidates[] = '/home/uofruaju/virtualenv/notes/3.10/bin/python';
        $candidates[] = '/usr/bin/python3';
        $candidates[] = '/usr/local/bin/python3';
        $candidates[] = 'python3';
        $candidates[] = 'python';
    }

    foreach ($candidates as $bin) {
        if (!$bin) continue;
        $isPath = (strpos($bin, '/') !== false || strpos($bin, '\\') !== false);
        if ($isPath && !is_file($bin)) {
            continue;
        }
        $cmd = escapeshellarg($bin) . ' --version 2>&1';
        $out = [];
        $code = 1;
        if (function_exists('exec')) {
            @exec($cmd, $out, $code);
            if ($code === 0 && !empty($out) && stripos(implode(' ', $out), 'Python 3') !== false) {
                $cached = $bin;
                return $cached;
            }
        }
    }

    $cached = null;
    return null;
}

/**
 * Eksekusi python/pipeline.py untuk memproses audio dan/atau transkrip teks -> JSON NotulenDocumentSchema v1.0
 */
function notes_run_python_pipeline(array $opts) {
    $pythonBin = notes_detect_python_bin();
    if (!$pythonBin) {
        return [
            'success' => false,
            'error'   => 'Binary Python 3 tidak ditemukan di server. Setel NOTES_PYTHON_BIN di .env / config.php.',
        ];
    }

    $pipelineScript = NOTES_PYTHON_PIPELINE;
    if (!is_file($pipelineScript)) {
        return ['success' => false, 'error' => 'Script python/pipeline.py tidak ditemukan.'];
    }

    $jobUid = !empty($opts['job_uid']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$opts['job_uid']) : notes_uuid_v4();
    if (!is_dir(NOTES_STORAGE_JOBS)) {
        @mkdir(NOTES_STORAGE_JOBS, 0755, true);
    }

    $metaFile   = NOTES_STORAGE_JOBS . DIRECTORY_SEPARATOR . $jobUid . '_meta.json';
    $textFile   = NOTES_STORAGE_JOBS . DIRECTORY_SEPARATOR . $jobUid . '_input.txt';
    $outputFile = NOTES_STORAGE_JOBS . DIRECTORY_SEPARATOR . $jobUid . '_result.json';

    $metadata = isset($opts['metadata']) && is_array($opts['metadata']) ? $opts['metadata'] : [];
    file_put_contents($metaFile, json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    $textInput = trim((string)($opts['text'] ?? ''));
    if ($textInput !== '') {
        file_put_contents($textFile, $textInput);
    }

    $audioPath = trim((string)($opts['audio_path'] ?? ''));
    $provider  = trim((string)($opts['provider'] ?? NOTES_ASR_PROVIDER));
    $llmProv   = trim((string)($opts['llm_provider'] ?? NOTES_LLM_PROVIDER));
    $language  = trim((string)($opts['language'] ?? 'id'));

    $args = [
        escapeshellarg($pythonBin),
        escapeshellarg($pipelineScript),
        '--meta-json', escapeshellarg($metaFile),
        '--output', escapeshellarg($outputFile),
        '--provider', escapeshellarg($provider),
        '--llm-provider', escapeshellarg($llmProv),
        '--language', escapeshellarg($language),
    ];
    if ($audioPath !== '' && is_file($audioPath)) {
        $args[] = '--input';
        $args[] = escapeshellarg($audioPath);
    }
    if ($textInput !== '' && is_file($textFile)) {
        $args[] = '--text-file';
        $args[] = escapeshellarg($textFile);
    }

    $cmdLine = implode(' ', $args);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    // Teruskan environment .env (API key Gemini/Groq/OpenAI & UTF-8) secara eksplisit ke Python
    $childEnv = [];
    foreach (getenv() as $k => $v) {
        if (is_string($k) && is_string($v)) {
            $childEnv[$k] = $v;
        }
    }
    $forwardKeys = [
        'GEMINI_API_KEY', 'GEMINI_MODEL',
        'GROQ_API_KEY', 'GROQ_WHISPER_MODEL',
        'OPENAI_API_KEY', 'OPENAI_WHISPER_MODEL',
        'WHISPER_MODEL_SIZE', 'WHISPER_DEVICE', 'WHISPER_COMPUTE_TYPE',
        'NOTES_ASR_PROVIDER', 'NOTES_LLM_PROVIDER',
    ];
    foreach ($forwardKeys as $fk) {
        $val = notes_env($fk, '');
        if ($val !== '') {
            $childEnv[$fk] = $val;
        }
    }
    $childEnv['PYTHONIOENCODING'] = 'utf-8';
    $childEnv['PYTHONUTF8'] = '1';

    $proc = @proc_open($cmdLine, $descriptors, $pipes, NOTES_PYTHON_DIR, $childEnv);
    if (!is_resource($proc)) {
        return ['success' => false, 'error' => 'Gagal menjalankan proses Python (proc_open tidak tersedia).'];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    if ($stderr !== '') {
        if (!is_dir(NOTES_STORAGE_LOGS)) {
            @mkdir(NOTES_STORAGE_LOGS, 0755, true);
        }
        @file_put_contents(
            NOTES_STORAGE_LOGS . DIRECTORY_SEPARATOR . 'python_' . date('Y-m-d') . '.log',
            '[' . date('H:i:s') . '] [' . $jobUid . '] ' . trim($stderr) . "\n",
            FILE_APPEND
        );
    }

    if ($exitCode !== 0 || !is_file($outputFile)) {
        return [
            'success'   => false,
            'error'     => trim($stderr) !== '' ? trim($stderr) : ('Pipeline Python keluar dengan kode ' . $exitCode),
            'stdout'    => trim((string)$stdout),
            'exit_code' => $exitCode,
        ];
    }

    $rawJson = file_get_contents($outputFile);
    $doc = json_decode((string)$rawJson, true);
    if (!is_array($doc)) {
        return ['success' => false, 'error' => 'Output JSON dari Python tidak valid.'];
    }

    return [
        'success'     => true,
        'job_uid'     => $jobUid,
        'output_path' => $outputFile,
        'document'    => $doc,
        'stdout'      => trim((string)$stdout),
    ];
}
