<?php

/* ==========================================================
   NECROBOT AUTO-UPDATER
   ----------------------------------------------------------
   - checks remote version
   - downloads update
   - verifies integrity (optional)
   - applies update safely
   - restarts bot
========================================================== */


/* =========================
   CHECK FOR UPDATE
========================= */

function checkUpdate($config) {

    $localFile = __DIR__ . '/../version.txt';

    if (!file_exists($localFile)) {
        logLine("UPDATE: local version.txt missing");
        return;
    }

    $localVersion = trim(file_get_contents($localFile));

    $remote = @file_get_contents($config['update_url']);
    if (!$remote) {
        logLine("UPDATE: failed to fetch remote version");
        return;
    }

    $json = json_decode($remote, true);
    if (!$json || empty($json['version']) || empty($json['url'])) {
        logLine("UPDATE: invalid remote JSON");
        return;
    }

    if (version_compare($json['version'], $localVersion, '>')) {

        logLine("UPDATE FOUND: " . $json['version']);

        downloadUpdate($json);
    }
}


/* =========================
   DOWNLOAD + APPLY UPDATE
========================= */

function downloadUpdate($json) {

    $url  = $json['url'];
    $hash = $json['hash'] ?? null;

    // basic safety: allow only trusted domain
    if (!str_contains($url, "vxd.mobi")) {
        logLine("UPDATE BLOCKED: invalid source");
        return;
    }

    $zipFile = __DIR__ . '/../update.zip';

    logLine("UPDATE: downloading package");

    $data = @file_get_contents($url);
    if (!$data) {
        logLine("UPDATE: download failed");
        return;
    }

    file_put_contents($zipFile, $data);

    // optional integrity check
    if ($hash) {
        if (md5_file($zipFile) !== $hash) {
            logLine("UPDATE: hash mismatch");
            unlink($zipFile);
            return;
        }
    }

    applyUpdate($zipFile, $json['version']);
}


/* =========================
   APPLY UPDATE
========================= */

function applyUpdate($zipFile, $newVersion) {

    $root = realpath(__DIR__ . '/../');

    $zip = new ZipArchive;

    if ($zip->open($zipFile) !== TRUE) {
        logLine("UPDATE: cannot open zip");
        unlink($zipFile);
        return;
    }

    logLine("UPDATE: extracting...");

    // backup important files
    backupFile($root . '/necrobot.php');
    backupFile($root . '/config.php');

    // extract
    if (!$zip->extractTo($root)) {
        logLine("UPDATE: extraction failed");
        $zip->close();
        unlink($zipFile);
        return;
    }

    $zip->close();
    unlink($zipFile);

    // update version file
    file_put_contents($root . '/version.txt', $newVersion);

    logLine("UPDATE APPLIED: " . $newVersion);

    restartBot($root);
}


/* =========================
   BACKUP FILE
========================= */

function backupFile($file) {

    if (!file_exists($file)) return;

    $backup = $file . '.bak';

    @copy($file, $backup);

    logLine("BACKUP: " . basename($file));
}


/* =========================
   RESTART BOT
========================= */

function restartBot($root) {

    logLine("RESTARTING BOT");

    $script = escapeshellarg($root . '/necrobot.php');

    // Linux-style background restart
    exec("php $script > /dev/null 2>&1 &");

    exit;
}