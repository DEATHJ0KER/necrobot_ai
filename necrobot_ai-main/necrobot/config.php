<?php

return [

    "irc" => [
        "server"   => "YOUR_IRC_SERVER",
        "port"     => 6667,
        "nick"     => "YOUR_BOT_NICK",
        "user"     => "necrobot",
        "real"     => "Necrobot AI",
        "channels" => ["#YOUR_CHANNEL"]
    ],

    "admins" => ["VxD"],

    "providers" => [
        "groq" => [
            "key"   => "YOUR_GROQ_KEY",
            "model" => "llama3-8b-8192"
        ]
    ],

    "update_url" => "https://vxd.mobi/files/necrobot/version.json"
];