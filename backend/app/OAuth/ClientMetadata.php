<?php

namespace NomiMCP\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Client ID Metadata Documents: the client_id is an HTTPS URL that serves the client's own metadata.
 *
 * The document is fetched with WordPress's safe HTTP API (no private or local addresses), must name
 * itself as client_id, and is cached for an hour.
 */
final class ClientMetadata
{
    private const MAX_BYTES = 10 * KB_IN_BYTES;

    private const CACHE_TTL = HOUR_IN_SECONDS;

    public static function isMetadataUrl(string $clientId): bool
    {
        if (strpos($clientId, 'https://') !== 0 || \strlen($clientId) > 191) {
            return false;
        }

        $path = (string) wp_parse_url($clientId, PHP_URL_PATH);

        return $path !== '' && $path !== '/' && strpos($clientId, '#') === false;
    }

    public static function fetch(string $url): ?object
    {
        $cacheKey = 'nomimcp_cimd_' . md5($url);
        $cached   = get_transient($cacheKey);

        if (\is_array($cached)) {
            return $cached['ok'] ? (object) $cached['client'] : null;
        }

        $client = self::download($url);

        // Failures are cached briefly too, so a broken client cannot make the site fetch on every request.
        set_transient($cacheKey, ['ok' => $client !== null, 'client' => $client ? (array) $client : null], $client ? self::CACHE_TTL : 5 * MINUTE_IN_SECONDS);

        return $client;
    }

    private static function download(string $url): ?object
    {
        $response = wp_safe_remote_get($url, [
            'timeout'             => 5,
            'redirection'         => 0,
            'limit_response_size' => self::MAX_BYTES,
            'headers'             => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $doc = json_decode(wp_remote_retrieve_body($response), true);

        if (!\is_array($doc) || ($doc['client_id'] ?? '') !== $url) {
            return null;
        }

        $uris = array_values(array_filter((array) ($doc['redirect_uris'] ?? []), 'is_string'));

        // This server only offers "none" (a public client using PKCE). A client may prefer another method,
        // as ChatGPT does with private_key_jwt, as long as it also lists "none" as supported.
        $methods = array_merge([(string) ($doc['token_endpoint_auth_method'] ?? 'none')], (array) ($doc['token_endpoint_auth_methods_supported'] ?? []));

        if (!$uris || !\in_array('none', $methods, true)) {
            return null;
        }

        foreach ($uris as $uri) {
            if (!Endpoints::isAllowedRedirect($uri)) {
                return null;
            }
        }

        $name = sanitize_text_field((string) ($doc['client_name'] ?? ''));

        return (object) [
            'client_id'     => $url,
            'name'          => mb_substr($name !== '' ? $name : (string) wp_parse_url($url, PHP_URL_HOST), 0, 100),
            'redirect_uris' => $uris,
            'metadata_url'  => true,
        ];
    }
}
