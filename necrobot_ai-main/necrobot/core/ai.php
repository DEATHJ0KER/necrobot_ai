<?php

/* ==========================================================
   NECROBOT AI CORE
   ----------------------------------------------------------
   Minimal AI handler using Groq.
   Reads provider config from config.php:

   $config['providers']['groq']['key']
   $config['providers']['groq']['model']
========================================================== */

function askAI($user, $prompt, $config) {

    // Basic validation
    if (empty($prompt)) {
        return "no input";
    }

    if (
        empty($config['providers']['groq']['key']) ||
        empty($config['providers']['groq']['model'])
    ) {
        return "groq config missing";
    }

    $prov = $config['providers']['groq'];

    $data = [
        "model" => $prov['model'],
        "messages" => [
            [
                "role" => "system",
                "content" => "You are NECROBOT, a concise IRC AI assistant."
            ],
            [
                "role" => "user",
                "content" => $prompt
            ]
        ]
    ];

    $ch = curl_init("https://api.groq.com/openai/v1/chat/completions");

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer " . $prov['key'],
            "Content-Type: application/json"
        ],
        CURLOPT_POSTFIELDS => json_encode($data)
    ]);

    $res = curl_exec($ch);

    if ($res === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return "curl error: " . $err;
    }

    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        return "api error: http " . $code;
    }

    $json = json_decode($res, true);

    if (!is_array($json)) {
        return "invalid json response";
    }

    return $json['choices'][0]['message']['content'] ?? "no response";
}