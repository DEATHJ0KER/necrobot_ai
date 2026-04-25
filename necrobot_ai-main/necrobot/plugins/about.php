<?php

registerCommand("about", function($fp, $user, $chan) {

    sendMsg($fp, $chan,
        "www.vxd.mobi/mirc/ NECROBOT v1.0 by VxD aka DEATHJ0KER | multi-AI IRC bot 💀"
    );
});