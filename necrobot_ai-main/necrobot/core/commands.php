<?php

/* ==========================================================
   NECROBOT COMMAND HANDLER
   ----------------------------------------------------------
   - parses IRC commands
   - handles built-in commands
   - dispatches plugins
   - enforces rate limit / mute / ban
========================================================== */


/* =========================
   RUNTIME STATE
========================= */

$userRate = []; // per-user rate limit


/* =========================
   MAIN PARSER
========================= */

function parseCommand($fp, $data, $config) {

    global $pluginCommands, $userRate;

    // Match: :nick!user PRIVMSG #chan :!command args
    if (!preg_match('/^:([^!]+)!.* PRIVMSG (#\S+) :!(\w+)\s*(.*)$/', $data, $m))
        return;

    $user = $m[1];
    $chan = $m[2];
    $cmd  = strtolower($m[3]);
    $args = trim($m[4]);

    /* =========================
       SECURITY CHECKS
    ========================= */

    if (isBanned($user)) return;
    if (isMuted($user)) return;

    /* =========================
       RATE LIMIT
    ========================= */

    if (!isset($userRate[$user])) $userRate[$user] = 0;

    if (time() - $userRate[$user] < 2) {
        sendMsg($fp, $chan, "slow down 😈");
        return;
    }

    $userRate[$user] = time();


    /* =========================
       PLUGIN DISPATCH
    ========================= */

if (executePluginCommand($cmd, $fp, $user, $chan, $args, $config)) {
    return;
}

    /* =========================
       BUILT-IN COMMANDS
    ========================= */

    switch ($cmd) {

        case "ai":

            if (!$args) {
                sendMsg($fp, $chan, "usage: !ai <text>");
                return;
            }

            $reply = askAI($user, $args, $config);
            sendMsg($fp, $chan, $reply);
            break;


        case "calc":

            if (!$args) {
                sendMsg($fp, $chan, "usage: !calc <expression>");
                return;
            }

            sendMsg($fp, $chan, calcSafe($args));
            break;


        case "mode":

            setUserMode($user, $args);
            sendMsg($fp, $chan, "mode set to ".$args);
            break;


        case "reset":

            resetMemory($user);
            sendMsg($fp, $chan, "memory cleared");
            break;


        case "help":

            sendMsg($fp, $chan,
                "!ai !calc !weather !mode !reset !help !mute !ban"
            );
            break;


        /* =========================
           ADMIN COMMANDS
        ========================= */

        case "mute":

            if (!isAdmin($user, $config)) return;

            muteUser($args);
            sendMsg($fp, $chan, "$args muted");
            break;


        case "unmute":

            if (!isAdmin($user, $config)) return;

            unmuteUser($args);
            sendMsg($fp, $chan, "$args unmuted");
            break;


        case "ban":

            if (!isAdmin($user, $config)) return;

            banUser($args);
            sendMsg($fp, $chan, "$args banned");
            break;


        case "unban":

            if (!isAdmin($user, $config)) return;

            unbanUser($args);
            sendMsg($fp, $chan, "$args unbanned");
            break;
    }
}


/* =========================
   SAFE CALCULATOR
========================= */

function calcSafe($expr) {

    // allow only math characters
    if (!preg_match('/^[0-9+\-*\/(). ]+$/', $expr)) {
        return "invalid expression";
    }

    try {
        $result = @eval("return $expr;");
        return "[calc] ".$result;
    } catch (Throwable $e) {
        return "calc error";
    }
}


/* =========================
   ADMIN HELPERS
========================= */

function isAdmin($user, $config) {
    return in_array($user, $config['admins']);
}


/* =========================
   STORAGE WRAPPERS
========================= */

function muteUser($user) {
    $file = __DIR__.'/../data/mutes.json';
    $data = loadJSON($file);
    $data[$user] = true;
    saveJSON($file, $data);
}

function unmuteUser($user) {
    $file = __DIR__.'/../data/mutes.json';
    $data = loadJSON($file);
    unset($data[$user]);
    saveJSON($file, $data);
}

function isMuted($user) {
    $file = __DIR__.'/../data/mutes.json';
    $data = loadJSON($file);
    return isset($data[$user]);
}

function banUser($user) {
    $file = __DIR__.'/../data/bans.json';
    $data = loadJSON($file);
    $data[$user] = true;
    saveJSON($file, $data);
}

function unbanUser($user) {
    $file = __DIR__.'/../data/bans.json';
    $data = loadJSON($file);
    unset($data[$user]);
    saveJSON($file, $data);
}

function isBanned($user) {
    $file = __DIR__.'/../data/bans.json';
    $data = loadJSON($file);
    return isset($data[$user]);
}