<?php

registerCommand("help", function($fp, $user, $chan) {

    sendMsg($fp, $chan,
        "!ai !calc !weather !time !about !help"
    );
});