<?php

$pluginCommands = [];

/* =========================
   REGISTER COMMAND
========================= */

function registerCommand($name, $callback) {

    global $pluginCommands;

    $pluginCommands[strtolower($name)] = $callback;
}


/* =========================
   LOAD PLUGINS (UNA VOLTA)
========================= */

function loadPlugins() {

    $dir = __DIR__ . '/../plugins/';

    foreach (glob($dir . '*.php') as $file) {
        include $file;
    }
}


/* =========================
   EXECUTE
========================= */

function executePluginCommand($cmd, $fp, $user, $chan, $args, $config) {

    global $pluginCommands;

    if (!isset($pluginCommands[$cmd])) {
        return false;
    }

    call_user_func($pluginCommands[$cmd], $fp, $user, $chan, $args, $config);

    return true;
}