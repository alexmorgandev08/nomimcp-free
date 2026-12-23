<?php

namespace NomiMCP\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Policy;
use NomiMCP\Mcp\Server;
use NomiMCP\Mcp\Settings;
use WP_REST_Request;
use WP_REST_Response;

/**
 * OAuth 2.1 authorization server for MCP clients: discovery, dynamic client registration,
 * authorization code with PKCE (S256), refresh tokens with rotation, and revocation.
 */
final class Endpoints
{
    public const REST_NAMESPACE = 'nomimcp/oauth';

    private const REGISTRATIONS_PER_HOUR = 20;

    private const DEVICE_TTL = 10 * MINUTE_IN_SECONDS;

    private const BLOCKED_SCHEMES = ['javascript', 'data', 'vbscript', 'file', 'blob', 'about'];

    public static function boot(): void
    {
        add_action('init', [self::class, 'serveWellKnown'], 0);
        add_action('init', [self::class, 'serveAuthorize'], 20);
        add_action('init', [self::class, 'serveDevice'], 20);
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function issuer(): string
    {
        return untrailingslashit(home_url());
    }

    public static function authorizeUrl(): string
    {
        return home_url('/?nomimcp_oauth=authorize');
    }

    public static function resourceMetadataUrl(): string
    {
        return home_url('/.well-known/oauth-protected-resource');
    }

    public static function connectCapability(): string
    {
        return (string) apply_filters('nomimcp_connect_capability', 'edit_posts');
    }

    /**
     * Answer every well-known variant clients try: with or without a path suffix, and the OpenID fallback.
     */
    public static function serveWellKnown(): void
    {
        $path = (string) wp_parse_url(isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '', PHP_URL_PATH);

        if (strpos($path, '/.well-known/') === false) {
            return;
        }

        \NomiMCP\Mcp\Network::switchToSiteOfWellKnown($path);

        if (strpos($path, '/.well-known/oauth-protected-resource') !== false) {
            self::sendJson([
                'resource'                 => Server::url(),
                'authorization_servers'    => [self::issuer()],
                'bearer_methods_supported' => ['header'],
                'scopes_supported'         => ['mcp', 'offline_access'],
                'resource_name'            => get_bloginfo('name'),
            ]);
        }

        if (strpos($path, '/.well-known/oauth-authorization-server') !== false || strpos($path, '/.well-known/openid-configuration') !== false) {
            self::sendJson([
                'issuer'                                => self::issuer(),
                'authorization_endpoint'                => self::authorizeUrl(),
                'token_endpoint'                        => rest_url(self::REST_NAMESPACE . '/token'),
                'registration_endpoint'                 => rest_url(self::REST_NAMESPACE . '/register'),
                'revocation_endpoint'                   => rest_url(self::REST_NAMESPACE . '/revoke'),
                'introspection_endpoint'                => rest_url(self::REST_NAMESPACE . '/introspect'),
                'device_authorization_endpoint'         => rest_url(self::REST_NAMESPACE . '/device'),
                'response_types_supported'              => ['code'],
                'response_modes_supported'              => ['query'],
                'grant_types_supported'                 => ['authorization_code', 'refresh_token', 'urn:ietf:params:oauth:grant-type:device_code'],
                'code_challenge_methods_supported'      => ['S256'],
                'token_endpoint_auth_methods_supported' => ['none'],
                'scopes_supported'                      => ['mcp', 'offline_access'],
                'client_id_metadata_document_supported' => true,
            ]);
        }
    }

    public static function routes(): void
    {
        foreach (['register' => 'register', 'token' => 'token', 'revoke' => 'revoke', 'introspect' => 'introspect', 'device' => 'device'] as $route => $method) {
            register_rest_route(self::REST_NAMESPACE, '/' . $route, [
                'methods'             => 'POST',
                'callback'            => [self::class, $method],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /**
     * Dynamic Client Registration (RFC 7591). Open by design, so it is rate limited and unused clients are pruned.
     */
    public static function register(WP_REST_Request $request): WP_REST_Response
    {
        $ip    = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $key   = 'nomimcp_dcr_' . md5($ip);
        $count = (int) get_transient($key);

        if ($count >= self::REGISTRATIONS_PER_HOUR) {
            return self::error('too_many_requests', 'Too many client registrations. Try again later.', 429);
        }

        set_transient($key, $count + 1, HOUR_IN_SECONDS);

        $uris = array_filter((array) $request->get_param('redirect_uris'), 'is_string');

        if (!$uris) {
            return self::error('invalid_redirect_uri', 'redirect_uris is required.');
        }

        foreach ($uris as $uri) {
            if (!self::isAllowedRedirect($uri)) {
                return self::error('invalid_redirect_uri', 'Redirect URIs must use https, a loopback http address, or an app scheme: ' . $uri);
            }
        }

        $name     = sanitize_text_field((string) ($request->get_param('client_name') ?: 'MCP client'));
        $clientId = Store::registerClient(mb_substr($name, 0, 100), array_values($uris));

        return self::json([
            'client_id'                  => $clientId,
            'client_id_issued_at'        => time(),
            'client_name'                => $name,
            'redirect_uris'              => array_values($uris),
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    public static function token(WP_REST_Request $request): WP_REST_Response
    {
        $grantType = (string) $request->get_param('grant_type');
        $clientId  = (string) $request->get_param('client_id');

        if ($grantType === 'authorization_code') {
            $code = Store::findToken('code', (string) $request->get_param('code'));

            if (!$code) {
                return self::error('invalid_grant', 'The authorization code is invalid or expired.');
            }

            // A code works once, whether or not the rest of the request is valid.
            Store::delete((int) $code->id);

            $challenge = rtrim(strtr(base64_encode(hash('sha256', (string) $request->get_param('code_verifier'), true)), '+/', '-_'), '='); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

            if ($code->client_id !== $clientId
                || !hash_equals((string) $code->redirect_uri, self::sanitizeUri($request->get_param('redirect_uri')))
                || !hash_equals($code->code_challenge, $challenge)) {
                return self::error('invalid_grant', 'Client, redirect URI or PKCE verifier does not match the authorization request.');
            }

            return self::issue($code->client_id, (int) $code->user_id, $code->preset, $code->grant_id);
        }

        if ($grantType === 'refresh_token') {
            $refresh = Store::findToken('refresh', (string) $request->get_param('refresh_token'));

            if (!$refresh || $refresh->client_id !== $clientId) {
                return self::error('invalid_grant', 'The refresh token is invalid or expired.');
            }

            // Rotation: the old refresh token and its access tokens stop working.
            Store::revokeGrant($refresh->grant_id);

            $issued = self::issue($refresh->client_id, (int) $refresh->user_id, $refresh->preset, $refresh->grant_id);
            // The new tokens start without a "last used" time; refreshing is the app using the connection.
            Store::touchGrant($refresh->grant_id);

            return $issued;
        }

        if ($grantType === 'urn:ietf:params:oauth:grant-type:device_code') {
            $key    = 'nomimcp_device_' . hash('sha256', (string) $request->get_param('device_code'));
            $device = get_transient($key);

            if (!\is_array($device) || $device['client_id'] !== $clientId) {
                return self::error('expired_token', 'The device code is invalid or expired.');
            }

            if ($device['status'] === 'denied') {
                delete_transient($key);

                return self::error('access_denied', 'The user denied the request.');
            }

            if ($device['status'] !== 'approved') {
                return self::error('authorization_pending', 'The user has not approved the request yet.');
            }

            delete_transient($key);

            return self::issue($clientId, (int) $device['user'], $device['preset'], wp_generate_password(32, false));
        }

        return self::error('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token, device_code.');
    }

    /**
     * Token introspection (RFC 7662). A client can ask about its own tokens only.
     */
    public static function introspect(WP_REST_Request $request): WP_REST_Response
    {
        $raw   = (string) $request->get_param('token');
        $token = Store::findToken('access', $raw) ?: Store::findToken('refresh', $raw);

        if (!$token || !hash_equals($token->client_id, (string) $request->get_param('client_id'))) {
            return self::json(['active' => false]);
        }

        $user = get_userdata((int) $token->user_id);

        return self::json([
            'active'     => true,
            'client_id'  => $token->client_id,
            'username'   => $user ? $user->user_login : '',
            'scope'      => 'mcp',
            'token_type' => $token->type === 'access' ? 'Bearer' : 'refresh_token',
            'exp'        => strtotime($token->expires_at . ' UTC'),
            'iat'        => strtotime($token->created_at . ' UTC'),
            'sub'        => (string) $token->user_id,
            'aud'        => Server::url(),
            'iss'        => self::issuer(),
            'preset'     => $token->preset,
        ]);
    }

    /**
     * Device authorization (RFC 8628), for apps that cannot open a browser on the same machine:
     * the app shows a short code, the user types it on this site and approves.
     */
    public static function device(WP_REST_Request $request): WP_REST_Response
    {
        $client = Store::client((string) $request->get_param('client_id'));

        if (!$client) {
            return self::error('invalid_client', 'Unknown client. Register first.');
        }

        $deviceCode = wp_generate_password(48, false);
        $userCode   = strtoupper(wp_generate_password(4, false, false)) . '-' . strtoupper(wp_generate_password(4, false, false));
        $record     = ['client_id' => $client->client_id, 'status' => 'pending', 'user' => 0, 'preset' => 'read_only', 'device' => hash('sha256', $deviceCode)];

        set_transient('nomimcp_device_' . $record['device'], $record, self::DEVICE_TTL);
        set_transient('nomimcp_usercode_' . hash('sha256', $userCode), $record['device'], self::DEVICE_TTL);

        return self::json([
            'device_code'               => $deviceCode,
            'user_code'                 => $userCode,
            'verification_uri'          => home_url('/?nomimcp_oauth=device'),
            'verification_uri_complete' => home_url('/?nomimcp_oauth=device&user_code=' . rawurlencode($userCode)),
            'expires_in'                => self::DEVICE_TTL,
            'interval'                  => 5,
        ]);
    }

    /**
     * The page where the user types the code an app shows them, and approves.
     */
    public static function serveDevice(): void
    {
        if (sanitize_key(wp_unslash($_GET['nomimcp_oauth'] ?? '')) !== 'device') { // phpcs:ignore WordPress.Security.NonceVerification -- Routing only; the form is nonce-checked.
            return;
        }

        nocache_headers();

        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/?nomimcp_oauth=device')));
            exit;
        }

        if (!current_user_can(self::connectCapability()) || !Settings::get('enabled')) {
            self::page(__('Your account cannot connect AI apps', 'nomimcp'), '<p>' . esc_html__('Ask a site administrator, or check that AI access is switched on.', 'nomimcp') . '</p>');
        }

        $userCode = strtoupper(sanitize_text_field(wp_unslash($_REQUEST['user_code'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification -- Only fills in the form, which is nonce-checked below.
        $allowed  = self::allowedPresets();

        if (self::isPost()) {
            check_admin_referer('nomimcp_device');

            $deviceHash = get_transient('nomimcp_usercode_' . hash('sha256', $userCode));
            $record     = $deviceHash ? get_transient('nomimcp_device_' . $deviceHash) : false;

            if (!\is_array($record) || $record['status'] !== 'pending') {
                self::page(__('That code is not valid', 'nomimcp'), '<p>' . esc_html__('It may have expired. Start again in your AI app to get a new code.', 'nomimcp') . '</p>');
            }

            $record['status'] = self::isApproved() ? 'approved' : 'denied';
            $record['user']   = get_current_user_id();
            $record['preset'] = self::chosenPreset($allowed);

            set_transient('nomimcp_device_' . $deviceHash, $record, self::DEVICE_TTL);
            delete_transient('nomimcp_usercode_' . hash('sha256', $userCode));

            self::page(
                $record['status'] === 'approved' ? __('Connected', 'nomimcp') : __('Cancelled', 'nomimcp'),
                '<p>' . esc_html($record['status'] === 'approved' ? __('You can close this page and go back to your AI app.', 'nomimcp') : __('Nothing was connected.', 'nomimcp')) . '</p>'
            );
        }

        $labels = self::presetLabels();
        $html   = '<form method="post"><p>' . esc_html__('Enter the code your AI app shows. Only do this if you started the connection yourself.', 'nomimcp') . '</p>';
        $html  .= '<p><input name="user_code" value="' . esc_attr($userCode) . '" placeholder="ABCD-EFGH" required autocomplete="off" style="font:inherit;padding:8px 12px;border:1px solid #c3c7cf;border-radius:8px;width:100%;box-sizing:border-box;letter-spacing:2px"></p>';
        $html  .= '<fieldset><legend>' . esc_html__('What may it do?', 'nomimcp') . '</legend>';

        foreach ($allowed as $preset) {
            $html .= sprintf('<label class="opt"><input type="radio" name="preset" value="%s"%s><span><strong>%s</strong></span></label>', esc_attr($preset), checked($preset, 'read_only', false), esc_html($labels[$preset][0]));
        }

        $html .= '</fieldset>' . wp_nonce_field('nomimcp_device', '_wpnonce', true, false);
        $html .= '<div class="actions"><button name="decision" value="deny" class="secondary">' . esc_html__('Cancel', 'nomimcp') . '</button><button name="decision" value="approve" class="primary">' . esc_html__('Connect', 'nomimcp') . '</button></div></form>';

        self::page(__('Connect an AI app with a code', 'nomimcp'), $html);
    }

    public static function revoke(WP_REST_Request $request): WP_REST_Response
    {
        $raw   = (string) $request->get_param('token');
        $token = Store::findToken('refresh', $raw) ?: Store::findToken('access', $raw);

        if ($token) {
            Store::revokeGrant($token->grant_id);
        }

        return self::json([]);
    }

    /**
     * The consent screen. Runs on the front end so it works when wp-login.php is renamed or hidden.
     */
    public static function serveAuthorize(): void
    {
        if (sanitize_key(wp_unslash($_GET['nomimcp_oauth'] ?? '')) !== 'authorize') { // phpcs:ignore WordPress.Security.NonceVerification -- Routing only; the form itself is nonce-checked.
            return;
        }

        nocache_headers();

        // phpcs:disable WordPress.Security.NonceVerification -- An app sends the user here, so there is no nonce yet; the consent form is nonce-checked below, before anything is approved.
        $params = [
            'client_id'             => sanitize_text_field(wp_unslash($_REQUEST['client_id'] ?? '')),
            'redirect_uri'          => self::sanitizeUri(wp_unslash($_REQUEST['redirect_uri'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() with the address's own scheme.
            'response_type'         => sanitize_key(wp_unslash($_REQUEST['response_type'] ?? '')),
            'code_challenge'        => sanitize_text_field(wp_unslash($_REQUEST['code_challenge'] ?? '')),
            'code_challenge_method' => sanitize_text_field(wp_unslash($_REQUEST['code_challenge_method'] ?? '')),
            'state'                 => self::sanitizeState(wp_unslash($_REQUEST['state'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keeps only the characters RFC 6749 allows.
            'scope'                 => sanitize_text_field(wp_unslash($_REQUEST['scope'] ?? '')),
            'resource'              => self::sanitizeUri(wp_unslash($_REQUEST['resource'] ?? '')), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw().
        ];
        // phpcs:enable

        $client      = Store::client($params['client_id']);
        $redirectUri = $params['redirect_uri'];

        if (!$client || !self::redirectMatches($redirectUri, $client->redirect_uris)) {
            self::page(__('This connection request is not valid', 'nomimcp'), '<p>' . esc_html__('This site does not recognise the app, or the address it wants to return to. In your AI app, remove the connection to this site, then add it again.', 'nomimcp') . '</p>');
        }

        $state = $params['state'];

        if ($params['response_type'] !== 'code' || $params['code_challenge'] === '' || $params['code_challenge_method'] !== 'S256') {
            self::redirectBack($redirectUri, ['error' => 'invalid_request', 'error_description' => 'response_type=code and PKCE with S256 are required.', 'state' => $state]);
        }

        if (!Settings::get('enabled')) {
            self::page(__('AI access is switched off', 'nomimcp'), '<p>' . esc_html__('The site owner has switched off AI access for this site.', 'nomimcp') . '</p>');
        }

        if (!is_user_logged_in()) {
            $self = add_query_arg(array_map('rawurlencode', array_filter($params, 'strlen')), self::authorizeUrl());
            wp_safe_redirect(wp_login_url($self));
            exit;
        }

        if (!current_user_can(self::connectCapability())) {
            self::page(__('Your account cannot connect AI apps', 'nomimcp'), '<p>' . esc_html__('Ask a site administrator for an account that can edit content.', 'nomimcp') . '</p>');
        }

        $allowed = self::allowedPresets();

        if (self::isPost()) {
            check_admin_referer('nomimcp_authorize_' . $client->client_id);

            if (!self::isApproved()) {
                self::redirectBack($redirectUri, ['error' => 'access_denied', 'state' => $state]);
            }

            if (!empty($client->metadata_url)) {
                Store::rememberClient($client);
            }

            $code = Store::createToken('code', $client->client_id, get_current_user_id(), self::chosenPreset($allowed), wp_generate_password(32, false), [
                'code_challenge' => $params['code_challenge'],
                'redirect_uri'   => $redirectUri,
            ]);

            self::redirectBack($redirectUri, ['code' => $code, 'state' => $state, 'iss' => self::issuer()]);
        }

        self::page(
            /* translators: %s: app name */
            sprintf(__('Connect %s to this site?', 'nomimcp'), $client->name),
            self::consentForm($client, $redirectUri, $allowed)
        );
    }

    private static function consentForm(object $client, string $redirectUri, array $allowed): string
    {
        $user   = wp_get_current_user();
        $labels = self::presetLabels();

        $verified = !empty($client->metadata_url)
            ? '<p class="note">' . sprintf(
                /* translators: %s: domain */
                esc_html__('Identified by %s.', 'nomimcp'),
                '<code>' . esc_html((string) wp_parse_url($client->client_id, PHP_URL_HOST)) . '</code>'
            ) . '</p>'
            : '';

        $html = $verified . '<p>' . sprintf(
            /* translators: 1: app name, 2: user name, 3: host the app returns to */
            esc_html__('%1$s will act as %2$s and can never do more than your WordPress role allows. It returns to %3$s.', 'nomimcp'),
            '<strong>' . esc_html($client->name) . '</strong>',
            '<strong>' . esc_html($user->display_name) . '</strong>',
            '<code>' . esc_html((string) (wp_parse_url($redirectUri, PHP_URL_HOST) ?: $redirectUri)) . '</code>'
        ) . '</p>';

        $html .= '<form method="post"><fieldset><legend>' . esc_html__('What may it do?', 'nomimcp') . '</legend>';

        foreach ($allowed as $preset) {
            $html .= sprintf(
                '<label class="opt"><input type="radio" name="preset" value="%s"%s><span><strong>%s</strong><small>%s</small></span></label>',
                esc_attr($preset),
                checked($preset, Settings::get('preset'), false),
                esc_html($labels[$preset][0]),
                esc_html($labels[$preset][1])
            );
        }

        $html .= '</fieldset><p class="note">' . esc_html(sprintf(/* translators: %s: plugin name */ __('Every change is logged, and you can undo it from %s → Activity.', 'nomimcp'), \NomiMCP\Mcp\Brand::name())) . '</p>';
        $html .= wp_nonce_field('nomimcp_authorize_' . $client->client_id, '_wpnonce', true, false);
        $html .= '<div class="actions"><button name="decision" value="deny" class="secondary">' . esc_html__('Cancel', 'nomimcp') . '</button>';
        $html .= '<button name="decision" value="approve" class="primary">' . esc_html__('Connect', 'nomimcp') . '</button></div></form>';

        return $html;
    }

    private static function issue(string $clientId, int $userId, string $preset, string $grantId): WP_REST_Response
    {
        Store::markAuthorized($clientId);

        return self::json([
            'access_token'  => Store::createToken('access', $clientId, $userId, $preset, $grantId),
            'token_type'    => 'Bearer',
            'expires_in'    => Store::ACCESS_TTL,
            'refresh_token' => Store::createToken('refresh', $clientId, $userId, $preset, $grantId),
            'scope'         => 'mcp',
        ]);
    }

    public static function isAllowedRedirect(string $uri): bool
    {
        $scheme = strtolower((string) wp_parse_url($uri, PHP_URL_SCHEME));
        $host   = strtolower((string) wp_parse_url($uri, PHP_URL_HOST));

        if ($scheme === '' || \in_array($scheme, self::BLOCKED_SCHEMES, true) || strpos($uri, '#') !== false) {
            return false;
        }

        if ($scheme === 'http') {
            return \in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        }

        return true;
    }

    /**
     * esc_url_raw() that keeps app schemes such as "cursor://", which desktop apps return to. Scripts and other
     * unsafe schemes give an empty string.
     *
     * @param mixed $uri
     */
    private static function sanitizeUri($uri): string
    {
        $uri    = \is_string($uri) ? trim($uri) : '';
        $scheme = strtolower((string) wp_parse_url($uri, PHP_URL_SCHEME));

        return $scheme === '' || \in_array($scheme, self::BLOCKED_SCHEMES, true) ? '' : esc_url_raw($uri, [$scheme]);
    }

    /**
     * The app's "state" must go back exactly as it came (RFC 6749, section 4.1.2), so only characters that the
     * standard does not allow are removed. sanitize_text_field() would also take out "%2F" and the like.
     *
     * @param mixed $state
     */
    private static function sanitizeState($state): string
    {
        return \is_string($state) ? (string) preg_replace('/[^\x20-\x7E]/', '', $state) : '';
    }

    /**
     * The site's preset and the ones below it: an app can never get more than the site allows.
     *
     * @return string[]
     */
    private static function allowedPresets(): array
    {
        return \array_slice(Settings::PRESETS, 0, array_search(Settings::get('preset'), Settings::PRESETS, true) + 1);
    }

    /**
     * @return array<string,array{0:string,1:string}> Preset => name and description.
     */
    private static function presetLabels(): array
    {
        return [
            'read_only'      => [__('Read only', 'nomimcp'), __('Can look at content and settings. Cannot change anything.', 'nomimcp')],
            'content_editor' => [__('Content editor', 'nomimcp'), __('Can write and publish posts, pages, media and comments.', 'nomimcp')],
            'admin'          => [__('Content and design', 'nomimcp'), __('Can also change menus, templates, site styles and redirects, and clear the cache.', 'nomimcp')],
        ];
    }

    /**
     * Whether the user pressed "Connect". Call after check_admin_referer().
     */
    private static function isApproved(): bool
    {
        return sanitize_key(wp_unslash($_POST['decision'] ?? '')) === 'approve'; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by the caller.
    }

    /**
     * The preset the user picked in the form. Call after check_admin_referer().
     *
     * @param string[] $allowed
     */
    private static function chosenPreset(array $allowed): string
    {
        $preset = sanitize_key(wp_unslash($_POST['preset'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by the caller.

        return \in_array($preset, $allowed, true) ? $preset : 'read_only';
    }

    private static function isPost(): bool
    {
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) === 'POST';
    }

    /**
     * Exact match, except that a loopback http address may use any port (RFC 8252, section 7.3):
     * desktop apps pick a free port each time but keep the client_id they registered with.
     */
    private static function redirectMatches(string $uri, array $registered): bool
    {
        if ($uri === '') {
            return false;
        }

        $registered = array_map([self::class, 'sanitizeUri'], $registered);

        if (\in_array($uri, $registered, true)) {
            return true;
        }

        $withoutPort = static fn (string $value): string => (string) preg_replace('#^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+(?=/|\?|$)#i', '$1', $value);
        $loopback    = $withoutPort($uri);

        if ($loopback === $uri) {
            return false;
        }

        foreach ($registered as $candidate) {
            if ($withoutPort($candidate) === $loopback) {
                return true;
            }
        }

        return false;
    }

    private static function redirectBack(string $redirectUri, array $query): void
    {
        // The address was checked against the client's registered list, and it may be an app scheme, so wp_safe_redirect does not fit.
        wp_redirect(add_query_arg(array_map('rawurlencode', array_filter($query, 'strlen')), $redirectUri)); // phpcs:ignore WordPress.Security.SafeRedirect
        exit;
    }

    private static function json(array $data, int $status = 200): WP_REST_Response
    {
        $response = new WP_REST_Response($data ?: new \stdClass(), $status);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    private static function error(string $code, string $description, int $status = 400): WP_REST_Response
    {
        return self::json(['error' => $code, 'error_description' => $description], $status);
    }

    private static function sendJson(array $data): void
    {
        status_header(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        // Never kept by page caches: a stale copy would send AI apps to the wrong place after AI access changes.
        header('Cache-Control: no-cache, must-revalidate, max-age=0');
        echo wp_json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function page(string $title, string $body): void
    {
        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");

        echo '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">';
        echo '<title>' . esc_html($title) . '</title><style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f5f7;color:#1d2327;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
main{width:min(440px,calc(100vw - 32px));background:#fff;border:1px solid #dcdfe4;border-radius:12px;padding:28px;box-sizing:border-box}
h1{font-size:20px;line-height:1.3;margin:0 0 4px}.site{color:#646970;margin:0 0 16px;font-size:13px}
fieldset{border:0;padding:0;margin:16px 0 0}legend{font-weight:600;padding:0;margin-bottom:8px}
.opt{display:flex;gap:10px;align-items:flex-start;border:1px solid #dcdfe4;border-radius:8px;padding:10px 12px;margin-bottom:8px;cursor:pointer}
.opt:has(input:checked){border-color:#2f5fe0;background:#f3f6fe}.opt input{margin-top:4px}.opt small{display:block;color:#646970}
.note{color:#646970;font-size:13px}code{font-size:13px;word-break:break-all}
.actions{display:flex;gap:8px;justify-content:flex-end;margin-top:20px}
button{font:inherit;border-radius:8px;padding:8px 18px;cursor:pointer;border:1px solid #c3c7cf;background:#fff;color:#1d2327}
button.primary{background:#2f5fe0;border-color:#2f5fe0;color:#fff;font-weight:600}
</style></head><body><main><h1>' . esc_html($title) . '</h1><p class="site">' . esc_html(get_bloginfo('name')) . ' · ' . esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)) . '</p>';
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- Built from escaped parts above.
        echo '</main></body></html>';
        exit;
    }
}
