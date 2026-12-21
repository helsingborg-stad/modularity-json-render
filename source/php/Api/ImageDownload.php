<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

/** Only contact an explicitly trusted HTTPS origin, at a pinned public address. */
final class ImageDownload
{
    public const MAX_BYTES = 8388608;

    public static function allowed(string $url, array $hosts): bool
    {
        if (strlen($url) > 2048 || str_contains($url, '\\') || str_contains($url, '#')) return false;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== '' && in_array($host, $hosts, true)
            && !filter_var($host, FILTER_VALIDATE_IP)
            && ImageCsp::origin($url) === 'https://' . $host;
    }

    public static function fetch(string $url, array $hosts, string $file): bool
    {
        // Each hop gets a new connection, fresh host validation and a pinned IP.
        for ($hop = 0; $hop <= 2; $hop++) {
            $result = self::request($url, $hosts, $file);
            if (is_bool($result)) return $result;
            $url = $result;
        }
        return false;
    }

    private static function request(string $url, array $hosts, string $file): bool|string
    {
        if (!self::allowed($url, $hosts) || !function_exists('curl_init') || !defined('FILTER_FLAG_GLOBAL_RANGE')) return false;
        if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL && (new \WP_Http())->block_request($url)) return false;
        $host = strtolower(parse_url($url, PHP_URL_HOST));
        $addresses = gethostbynamel($host);
        if (!$addresses) return false;
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) return false;
        }
        $out = fopen($file, 'wb');
        if (!$out) return false;
        try {
            // WP HTTP transports cannot all bind the connection to the validated IP.
            $curl = curl_init($url);
            $bytes = 0;
            if (!$curl || !curl_setopt_array($curl, [
                CURLOPT_RESOLVE => ["$host:443:" . $addresses[0]],
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_PROXY => '',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($out, &$bytes): int {
                    $bytes += strlen($chunk);
                    return $bytes > self::MAX_BYTES ? 0 : (int) fwrite($out, $chunk);
                },
            ])) return false;
            if (curl_exec($curl) !== true) return false;
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $destination = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
                return is_string($destination) && self::allowed($destination, $hosts) ? $destination : false;
            }
            return $status === 200 && $bytes > 0;
        } finally {
            fclose($out);
        }
    }
}
