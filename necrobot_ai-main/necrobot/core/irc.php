<?php

function startBot($config) {

    while (true) {

        $fp = @fsockopen(
            $config['irc']['server'],
            $config['irc']['port']
        );

        if (!$fp) {
            sleep(5);
            continue;
        }

        fwrite($fp, "NICK ".$config['irc']['nick']."\r\n");
        fwrite($fp, "USER ".$config['irc']['user']." 0 * :".$config['irc']['real']."\r\n");

        while (!feof($fp)) {

            $data = fgets($fp, 512);
            if (!$data) continue;

            logLine($data);

            if (strpos($data, "PING") === 0) {
                fwrite($fp, "PONG ".substr($data, 5));
                continue;
            }

            if (strpos($data, "001") !== false) {
                foreach ($config['irc']['channels'] as $chan) {
                    fwrite($fp, "JOIN $chan\r\n");
                }
                continue;
            }

            parseCommand($fp, $data, $config);
        }

        fclose($fp);
        sleep(3);
    }
}