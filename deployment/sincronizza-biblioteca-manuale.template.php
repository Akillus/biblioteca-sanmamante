<?php
/**
 * Sincronizzazione controllata della Biblioteca SanMamante.
 * Cron PHP (CLI) oppure avvio manuale HTTPS con chiave via POST.
 * La chiave non e contenuta nel file: e presente soltanto il suo hash.
 */
const MANUAL_KEY_SHA256 = '';
$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    ini_set('display_errors', '0');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');

    $https = isset($_SERVER['HTTPS']) && in_array(strtolower((string) $_SERVER['HTTPS']), ['on', '1'], true);
    if (!$https) {
        http_response_code(403);
        exit('HTTPS obbligatorio.');
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'GET') {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sincronizzazione Biblioteca SanMamante</title><h1>Sincronizzazione Biblioteca SanMamante</h1><p>Pubblica il contenuto aggiornato da GitHub.</p><form method="post" autocomplete="off"><label for="key">Chiave di sincronizzazione</label> <input type="password" id="key" name="key" required maxlength="64" autocomplete="off"><button type="submit">Sincronizza ora</button></form></html>';
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        http_response_code(405);
        exit('Metodo non consentito.');
    }
    $key = $_POST['key'] ?? null;
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key) ||
        strlen(MANUAL_KEY_SHA256) !== 64 || !hash_equals(MANUAL_KEY_SHA256, hash('sha256', $key))) {
        http_response_code(403);
        exit('Chiave non valida.');
    }
    unset($key, $_POST['key']);
}

// Evita due sincronizzazioni simultanee (cron e avvio manuale).
$lockHandle = fopen(__FILE__, 'r');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    $message = 'Sincronizzazione gia in corso o non disponibile.' . PHP_EOL;
    if ($isCli) { fwrite(STDERR, $message); }
    else { http_response_code(409); echo $message; }
    exit(1);
}
const MAX_BYTES = 2097152;
const SOURCE_URL = 'https://raw.githubusercontent.com/Akillus/biblioteca-sanmamante/main/site/index.html';

function failSync($message) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'ERRORE: ' . $message . PHP_EOL);
    } else {
        http_response_code(500);
        echo 'ERRORE: ' . $message . PHP_EOL;
    }
    exit(1);
}

$directory = realpath(__DIR__);
if ($directory === false || basename($directory) !== 'biblioteca' || !is_writable($directory)) {
    failSync('Cartella di destinazione non valida o non scrivibile.');
}
$destination = $directory . DIRECTORY_SEPARATOR . 'index.html';
if (is_link($destination) || (file_exists($destination) && !is_file($destination))) {
    failSync('Il file di destinazione non e un file regolare.');
}
if (!function_exists('curl_init')) {
    failSync('Estensione PHP cURL non disponibile.');
}

$body = '';
$curl = curl_init(SOURCE_URL);
if ($curl === false) {
    failSync('Impossibile inizializzare cURL.');
}
curl_setopt_array($curl, [
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_USERAGENT => 'SanMamante-Biblioteca-Sync/1.0',
    CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body) {
        if (strlen($body) + strlen($chunk) > MAX_BYTES) {
            return 0;
        }
        $body .= $chunk;
        return strlen($chunk);
    },
]);
$ok = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);
if ($ok === false || $status !== 200) {
    failSync('Download fallito (HTTP ' . $status . '). La pagina esistente rimane invariata.');
}

function isLibraryHtml($html) {
    return is_string($html)
        && preg_match('/^\s*<!doctype\s+html\s*>/i', $html)
        && preg_match('/<\/html>\s*$/i', $html)
        && stripos($html, 'SanMamante Biblioteca') !== false
        && strpos($html, '<?') === false;
}

if (!isLibraryHtml($body)) {
    failSync('Il contenuto remoto non e una pagina HTML valida della biblioteca.');
}
if (file_exists($destination)) {
    if (filesize($destination) > MAX_BYTES || !isLibraryHtml(file_get_contents($destination))) {
        failSync('Il file esistente non appartiene alla biblioteca: non verra sovrascritto.');
    }
    if (hash_file('sha256', $destination) === hash('sha256', $body)) {
        echo 'OK: pagina gia aggiornata.' . PHP_EOL;
        exit(0);
    }
}

$temp = tempnam($directory, '.biblioteca-sync-');
if ($temp === false || dirname($temp) !== $directory) {
    failSync('Impossibile creare un file temporaneo nella cartella.');
}
if (file_put_contents($temp, $body, LOCK_EX) !== strlen($body) || !chmod($temp, 0644)) {
    unlink($temp);
    failSync('Scrittura temporanea fallita.');
}
if (is_link($destination) || !rename($temp, $destination)) {
    unlink($temp);
    failSync('Sostituzione atomica fallita.');
}
echo 'OK: pagina pubblicata; SHA-256 ' . hash('sha256', $body) . PHP_EOL;
