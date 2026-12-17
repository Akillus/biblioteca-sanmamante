<?php
/**
 * Sincronizzazione controllata della Biblioteca SanMamante.
 * Da eseguire esclusivamente tramite cron PHP, non via HTTP.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
const MAX_BYTES = 2097152;
const SOURCE_URL = 'https://raw.githubusercontent.com/Akillus/biblioteca-sanmamante/main/site/index.html';

function failSync($message) {
    fwrite(STDERR, 'ERRORE: ' . $message . PHP_EOL);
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
