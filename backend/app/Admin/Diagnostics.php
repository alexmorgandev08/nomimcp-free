<?php

namespace NomiMCP\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Server;
use NomiMCP\OAuth\BearerAuth;
use NomiMCP\OAuth\Endpoints;

/**
 * Checks for the things that most often stop AI apps from connecting to a WordPress site.
 */
final class Diagnostics
{
    public const ECHO_ROUTE = '/diagnostics/echo';

    /**
     * @return array<int,array{id:string,label:string,status:string,detail:string,fix:string}>
     */
    public static function run(): array
    {
        $checks = [];

        $https    = wp_parse_url(home_url(), PHP_URL_SCHEME) === 'https';
        $checks[] = self::result(
            'https',
            __('Site address uses HTTPS', 'nomimcp'),
            $https ? 'pass' : (wp_get_environment_type() === 'local' ? 'warn' : 'fail'),
            $https ? '' : __('Claude.ai and ChatGPT only connect to HTTPS sites. Desktop apps on the same computer can use HTTP.', 'nomimcp'),
            $https ? '' : __('Install an SSL certificate, then change both addresses in Settings → General to https://.', 'nomimcp')
        );

        $port = wp_parse_url(home_url(), PHP_URL_PORT);

        if ($https && $port && (int) $port !== 443) {
            $checks[] = self::result(
                'port',
                __('Site uses the standard HTTPS port', 'nomimcp'),
                'fail',
                /* translators: %d: port number */
                sprintf(__('The site address uses port %d. Claude.ai only connects to servers on the standard port 443.', 'nomimcp'), (int) $port),
                __('Serve the site on the standard HTTPS port, without a port number in the address.', 'nomimcp')
            );
        }

        $pretty   = (bool) get_option('permalink_structure');
        $checks[] = self::result(
            'permalinks',
            __('Pretty permalinks are on', 'nomimcp'),
            $pretty ? 'pass' : 'fail',
            $pretty ? '' : __('With "Plain" permalinks the discovery addresses under /.well-known/ do not reach WordPress.', 'nomimcp'),
            $pretty ? '' : __('Choose any structure other than "Plain" in Settings → Permalinks.', 'nomimcp')
        );

        $echo     = self::loopback(rest_url('nomimcp/v1' . self::ECHO_ROUTE), ['Authorization' => 'Bearer nomimcp-diagnostic']);
        $body     = json_decode((string) $echo['body'], true);
        $restOk   = $echo['code'] === 200 && \is_array($body);
        $checks[] = self::result(
            'rest',
            __('REST API answers', 'nomimcp'),
            $restOk ? 'pass' : 'fail',
            $restOk ? '' : sprintf(/* translators: %s: error or HTTP status */ __('The site could not reach its own REST API (%s).', 'nomimcp'), $echo['error'] ?: 'HTTP ' . $echo['code']),
            $restOk ? '' : __('A security plugin or firewall may block /wp-json/. Allow it for the nomimcp routes.', 'nomimcp')
        );

        if ($restOk) {
            $kept     = !empty($body['authorization']);
            $checks[] = self::result(
                'auth_header',
                __('Server passes the Authorization header', 'nomimcp'),
                $kept ? 'pass' : 'fail',
                $kept ? '' : __('The web server removes the Authorization header before PHP sees it, so no AI app can sign in.', 'nomimcp'),
                $kept ? '' : __('Add this line to .htaccess above the WordPress block: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1 — or ask your host to pass the Authorization header to PHP.', 'nomimcp')
            );
        }

        foreach (['oauth-protected-resource', 'oauth-authorization-server'] as $document) {
            $response = self::loopback(home_url('/.well-known/' . $document));
            $ok       = $response['code'] === 200 && \is_array(json_decode((string) $response['body'], true));
            $checks[] = self::result(
                'wellknown_' . $document,
                /* translators: %s: document name */
                sprintf(__('Discovery document %s is reachable', 'nomimcp'), $document),
                $ok ? 'pass' : 'fail',
                $ok ? '' : sprintf(/* translators: %s: error or HTTP status */ __('Request failed (%s). Claude.ai and ChatGPT need this address to start signing in.', 'nomimcp'), $response['error'] ?: 'HTTP ' . $response['code']),
                $ok ? '' : __('The web server answers /.well-known/ itself. Add a rule that sends /.well-known/oauth-* to index.php.', 'nomimcp')
            );
        }

        $appPasswords = wp_is_application_passwords_available();
        $checks[]     = self::result(
            'app_passwords',
            __('Application Passwords are available', 'nomimcp'),
            $appPasswords ? 'pass' : 'warn',
            $appPasswords ? '' : __('Claude Desktop and Cursor connect with an Application Password, which is switched off on this site.', 'nomimcp'),
            $appPasswords ? '' : __('They need HTTPS, or a local environment. A security plugin may also have switched them off.', 'nomimcp')
        );

        foreach (\NomiMCP\Mcp\Hosting::detect() as $host) {
            $checks[] = self::result(
                'hosting_' . $host['id'],
                /* translators: %s: host, network or plugin name */
                sprintf(__('%s may block AI apps', 'nomimcp'), $host['name']),
                'warn',
                /* translators: %s: host, network or plugin name */
                sprintf(__('%s is known to stop AI apps from signing in or calling the MCP server on some sites.', 'nomimcp'), $host['name']),
                $host['advice']
            );
        }

        $caches = \NomiMCP\Mcp\CachePurge::present();

        if ($caches) {
            $checks[] = self::result(
                'page_cache',
                __('Page cache keeps no old sign-in documents', 'nomimcp'),
                'warn',
                /* translators: %s: cache names */
                sprintf(__('This site uses %s. A cached copy of /.well-known/ can send AI apps to the wrong place after AI access changes. Nomi MCP clears it when you switch AI access; clear it now if apps fail to connect.', 'nomimcp'), implode(', ', $caches)),
                __('Exclude /.well-known/oauth-* and /wp-json/nomimcp/ from the page cache.', 'nomimcp')
            );
        }

        $ready    = \NomiMCP\Mcp\Server::adapterReady();
        $official = \defined('WP_MCP_DIR') && is_plugin_active(plugin_basename(WP_MCP_DIR . 'mcp-adapter.php'));
        $checks[] = self::result(
            'adapter',
            __('MCP Adapter', 'nomimcp'),
            $ready ? 'pass' : 'fail',
            $ready
                ? sprintf(
                    /* translators: 1: version, 2: source */
                    __('Version %1$s, from %2$s.', 'nomimcp'),
                    (string) \NomiMCP\Mcp\Server::adapterVersion(),
                    $official ? __('the MCP Adapter plugin', 'nomimcp') : __('the copy that comes with Nomi MCP', 'nomimcp')
                )
                : \NomiMCP\Mcp\Server::adapterProblem(),
            $ready ? '' : __('Update or deactivate the plugin that loads the old copy, or install the MCP Adapter plugin.', 'nomimcp')
        );

        return $checks;
    }

    /**
     * Target of the loopback test: reports whether the Authorization header arrived.
     */
    public static function echo(): array
    {
        return ['authorization' => BearerAuth::authorizationHeader() === 'Bearer nomimcp-diagnostic'];
    }

    private static function loopback(string $url, array $headers = []): array
    {
        $response = wp_remote_get($url, [
            'timeout'   => 10,
            'headers'   => $headers,
            'sslverify' => apply_filters('https_local_ssl_verify', false),
        ]);

        if (is_wp_error($response)) {
            return ['code' => 0, 'body' => '', 'error' => $response->get_error_message()];
        }

        return ['code' => (int) wp_remote_retrieve_response_code($response), 'body' => wp_remote_retrieve_body($response), 'error' => ''];
    }

    private static function result(string $id, string $label, string $status, string $detail, string $fix): array
    {
        $fixable = $status !== 'pass' && Fixer::fixable($id);

        return compact('id', 'label', 'status', 'detail', 'fix', 'fixable');
    }
}
