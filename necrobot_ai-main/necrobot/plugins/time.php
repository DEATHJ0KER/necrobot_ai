<?php

registerCommand("time", function($fp, $user, $chan) {

    sendMsg($fp, $chan, "[time] " . date("H:i:s"));
});