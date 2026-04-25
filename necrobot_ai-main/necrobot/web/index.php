<?php

$log = file_get_contents(__DIR__.'/../data/log.txt');

echo "<h1>NECROBOT</h1>";
echo "<pre>".htmlspecialchars($log)."</pre>";