<?php

function logLine($text) {

    $line = "[".date("Y-m-d H:i:s")."] ".$text;

    file_put_contents(__DIR__."/../data/log.txt", $line, FILE_APPEND);
}