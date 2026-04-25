<?php

registerCommand("ping", function($fp, $user, $chan) {

    sendMsg($fp, $chan, "pong");
});