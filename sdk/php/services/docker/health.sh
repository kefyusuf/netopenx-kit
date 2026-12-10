#!/usr/bin/env bash
set -euo pipefail

php -r '
    [$edge, $port, $path] = array_slice($argv, 1);
    $handle = curl_init("http://127.0.0.1:".$edge.$path);
    curl_setopt_array($handle, [
        CURLOPT_HTTPHEADER => ["Host: 127.0.0.1:".$port, "Authorization: Bearer demo-a"],
        CURLOPT_PROXY => "",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT_MS => 1000,
    ]);
    $body = curl_exec($handle);
    exit(is_string($body) && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200 ? 0 : 1);
' -- "$@"
