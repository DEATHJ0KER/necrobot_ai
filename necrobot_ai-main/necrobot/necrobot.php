<?php

$config = require __DIR__.'/config.php';

require __DIR__.'/core/irc.php';
require __DIR__.'/core/commands.php';
require __DIR__.'/core/logger.php';
require __DIR__.'/core/storage.php';
require __DIR__.'/core/ai.php';
require __DIR__.'/core/plugins.php';

loadPlugins();

startBot($config);