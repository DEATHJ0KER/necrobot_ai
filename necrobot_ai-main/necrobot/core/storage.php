<?php

function loadJSON($file) {
    return file_exists($file) ? json_decode(file_get_contents($file), true) : [];
}

function saveJSON($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}