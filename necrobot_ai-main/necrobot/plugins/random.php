<?php

registerCommand("rand", function($fp, $user, $chan, $args) {

    $n = is_numeric($args) ? (int)$args : 100;

    sendMsg($fp, $chan, "[rand] " . rand(1, $n));
});