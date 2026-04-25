<?php

registerCommand("weather", function($fp, $user, $chan, $args) {

    if (!$args) {
        sendMsg($fp, $chan, "usage: !weather city");
        return;
    }

    $city = urlencode($args);

    $json = @file_get_contents("https://wttr.in/$city?format=j1");

    if (!$json) {
        sendMsg($fp, $chan, "weather unavailable");
        return;
    }

    $data = json_decode($json, true);

    if (!isset($data['current_condition'][0])) {
        sendMsg($fp, $chan, "weather error");
        return;
    }

    $temp = $data['current_condition'][0]['temp_C'];
    $desc = $data['current_condition'][0]['weatherDesc'][0]['value'];

    sendMsg($fp, $chan, "[weather] $args: $temp°C $desc");
});