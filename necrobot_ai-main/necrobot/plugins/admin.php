<?php

/* ==========================================================
   NECROBOT ADMIN PLUGIN
   ----------------------------------------------------------
   Commands:
   !mute user
   !unmute user
   !ban user
   !unban user
   !reload
========================================================== */


/* =========================
   MUTE
========================= */

registerCommand("mute", function($fp, $user, $chan, $args, $config) {

    if (!in_array($user, $config['admins'])) return;

    if (!$args) {
        sendMsg($fp, $chan, "usage: !mute nick");
        return;
    }

    $file = __DIR__.'/../data/mutes.json';
    $data = loadJSON($file);

    $data[$args] = true;
    saveJSON($file, $data);

    sendMsg($fp, $chan, "$args muted");
});


/* =========================
   UNMUTE
========================= */

registerCommand("unmute", function($fp, $user, $chan, $args, $config) {

    if (!in_array($user, $config['admins'])) return;

    if (!$args) {
        sendMsg($fp, $chan, "usage: !unmute nick");
        return;
    }

    $file = __DIR__.'/../data/mutes.json';
    $data = loadJSON($file);

    unset($data[$args]);
    saveJSON($file, $data);

    sendMsg($fp, $chan, "$args unmuted");
});


/* =========================
   BAN
========================= */

registerCommand("ban", function($fp, $user, $chan, $args, $config) {

    if (!in_array($user, $config['admins'])) return;

    if (!$args) {
        sendMsg($fp, $chan, "usage: !ban nick");
        return;
    }

    $file = __DIR__.'/../data/bans.json';
    $data = loadJSON($file);

    $data[$args] = true;
    saveJSON($file, $data);

    sendMsg($fp, $chan, "$args banned");
});


/* =========================
   UNBAN
========================= */

registerCommand("unban", function($fp, $user, $chan, $args, $config) {

    if (!in_array($user, $config['admins'])) return;

    if (!$args) {
        sendMsg($fp, $chan, "usage: !unban nick");
        return;
    }

    $file = __DIR__.'/../data/bans.json';
    $data = loadJSON($file);

    unset($data[$args]);
    saveJSON($file, $data);

    sendMsg($fp, $chan, "$args unbanned");
});


/* =========================
   RELOAD PLUGINS
========================= */

registerCommand("reload", function($fp, $user, $chan, $args, $config) {

    if (!in_array($user, $config['admins'])) return;

    if (function_exists('loadPlugins')) {
        loadPlugins();
        sendMsg($fp, $chan, "plugins reloaded 💀");
    } else {
        sendMsg($fp, $chan, "reload not available");
    }
});