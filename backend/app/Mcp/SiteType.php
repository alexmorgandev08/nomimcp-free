<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether this looks like a live site, from the WordPress environment type and the domain.
 *
 * wp_get_environment_type() returns "production" whenever it is not set, which is most sites,
 * including many local and staging copies. The domain often tells them apart.
 */
final class SiteType
{
    /** Endings reserved for, or only used by, local and test setups. ".dev" is a real public ending, so it is not here. */
    private const LOCAL_ENDINGS = ['.local', '.localhost', '.test', '.example', '.invalid', '.internal', '.lan', '.home.arpa', '.lndo.site', '.ddev.site'];

    /** Temporary and staging domains that hosting companies and tunnels hand out. */
    private const STAGING_HOSTS = [
        'wpengine.com', 'wpenginepowered.com', 'kinsta.cloud', 'pantheonsite.io', 'wpcomstaging.com',
        'flywheelsites.com', 'flywheelstaging.com', 'myftpupload.com', 'cloudwaysapps.com', 'instawp.xyz',
        'instawp.co', 'instawp.link', 'tastewp.com', 'tastewp.dev', 'ngrok.io', 'ngrok-free.app', 'ngrok-free.dev',
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Host names to compare the site address with; nothing is loaded from them.
        'ngrok.app', 'trycloudflare.com', 'loca.lt', 'localwp.com', 'wpsandbox.pro', 'wp-staging.net',
    ];

    /** First labels that mark a staging or development copy, such as staging.example.com. */
    private const STAGING_LABELS = ['staging', 'stage', 'stg', 'dev', 'develop', 'development', 'test', 'testing', 'qa', 'uat', 'preview', 'sandbox'];

    /**
     * @param null|string $url         Site address to judge; the home URL by default.
     * @param null|string $environment Environment type to assume; the site's own by default.
     *
     * @return array{live:bool,environment:string,environment_set:bool,host:string,reasons:string[]}
     */
    public static function detect(?string $url = null, ?string $environment = null): array
    {
        $environment = $environment ?? wp_get_environment_type();
        $explicit    = \defined('WP_ENVIRONMENT_TYPE') || getenv('WP_ENVIRONMENT_TYPE') !== false;
        $host        = strtolower((string) wp_parse_url($url ?? home_url(), PHP_URL_HOST));
        $domain      = self::domainHint($host);
        $reasons     = [];

        if ($environment !== 'production') {
            /* translators: %s: environment type */
            $reasons[] = sprintf(__('The WordPress environment type is "%s".', 'nomimcp'), $environment);
            $live      = false;
        } elseif ($domain !== null) {
            $reasons[] = $domain;
            $live      = false;
        } else {
            $reasons[] = $explicit
                ? __('The WordPress environment type is "production".', 'nomimcp')
                : __('No environment type is set, so WordPress treats the site as production.', 'nomimcp');
            /* translators: %s: domain */
            $reasons[] = sprintf(__('%s looks like a public domain.', 'nomimcp'), $host);
            $live      = true;
        }

        /**
         * Correct the verdict for a site that is detected wrongly.
         *
         * @param array $result live, environment, environment_set, host, reasons
         */
        return apply_filters('nomimcp_site_type', ['live' => $live, 'environment' => $environment, 'environment_set' => $explicit, 'host' => $host, 'reasons' => $reasons]);
    }

    /**
     * Why the domain looks like a local or staging copy, or null when it looks public.
     */
    private static function domainHint(string $host): ?string
    {
        if ($host === '' || $host === 'localhost') {
            return __('The site address is localhost.', 'nomimcp');
        }

        $ip = trim($host, '[]');

        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                ? null
                /* translators: %s: IP address */
                : sprintf(__('%s is a private network address.', 'nomimcp'), $host);
        }

        foreach (self::LOCAL_ENDINGS as $ending) {
            if (substr($host, -\strlen($ending)) === $ending) {
                /* translators: 1: domain, 2: domain ending */
                return sprintf(__('%1$s ends in %2$s, which is used for local sites.', 'nomimcp'), $host, $ending);
            }
        }

        foreach (self::STAGING_HOSTS as $staging) {
            if ($host === $staging || substr($host, -\strlen($staging) - 1) === '.' . $staging) {
                /* translators: %s: domain */
                return sprintf(__('%s is a temporary or staging address from a hosting company or tunnel.', 'nomimcp'), $host);
            }
        }

        $labels = explode('.', $host);

        if (\count($labels) > 2) {
            $first = $labels[0];

            foreach (self::STAGING_LABELS as $label) {
                if ($first === $label || strpos($first, $label . '-') === 0 || substr($first, -\strlen($label) - 1) === '-' . $label) {
                    /* translators: %s: domain */
                    return sprintf(__('%s looks like a staging or development copy.', 'nomimcp'), $host);
                }
            }
        }

        return null;
    }
}
