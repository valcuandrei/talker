<?php

namespace App\Services;

class AiProviderUrlResolver
{
    /**
     * Rewrite provider URLs that point at the host machine when the app runs inside Sail.
     */
    public static function resolveOllamaUrl(string $url, bool $runningInSail): string
    {
        if (! $runningInSail) {
            return $url;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return $url;
        }

        if (! in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '::1'], true)) {
            return $url;
        }

        $parts['host'] = 'host.docker.internal';

        return self::buildUrl($parts);
    }

    /**
     * @param  array{scheme?: string, user?: string, pass?: string, host?: string, port?: int, path?: string, query?: string, fragment?: string}  $parts
     */
    private static function buildUrl(array $parts): string
    {
        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $credentials = isset($parts['user'])
            ? $parts['user'].(isset($parts['pass']) ? ':'.$parts['pass'] : '').'@'
            : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $scheme.$credentials.$host.$port.$path.$query.$fragment;
    }
}
