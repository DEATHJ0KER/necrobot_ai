<?php

registerCommand("calc", function($fp, $user, $chan, $args) {

    if (!$args) {
        sendMsg($fp, $chan, "usage: !calc 2+2");
        return;
    }

    if (!preg_match('/^[0-9+\-*\/(). ]+$/', $args)) {
        sendMsg($fp, $chan, "invalid expression");
        return;
    }

    $result = @eval("return $args;");

    sendMsg($fp, $chan, "[calc] " . $result);
});