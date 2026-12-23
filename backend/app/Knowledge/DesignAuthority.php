<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Integrations\Registry;
use NomiMCP\Mcp\Settings;

/**
 * Who decides the design for visual work on this site, so an AI app does not mix sources:
 * a saved design system, the page builder, the block theme's global styles, or the classic theme.
 *
 * The site owner can choose; on "automatic" the first that applies wins: an active design system,
 * then an active page builder, then a block theme, then the classic theme.
 */
final class DesignAuthority
{
    public const OWNERS = ['auto', 'design_system', 'builder', 'theme'];

    /**
     * @return array{owner:string,label:string,source:string,chosen_by:string,rules:string}
     */
    public static function resolve(): array
    {
        $chosen  = (string) (Settings::get('design_owner') ?: 'auto');
        $design  = Designs::activeId();
        $builder = self::activeBuilder();
        $owner   = $chosen;

        if ($owner === 'auto') {
            $owner = $design ? 'design_system' : ($builder ? 'builder' : 'theme');
        }

        if ($owner === 'design_system' && !$design) {
            $owner = $builder ? 'builder' : 'theme';
        }

        if ($owner === 'builder' && !$builder) {
            $owner = 'theme';
        }

        switch ($owner) {
            case 'design_system':
                $post   = get_post($design);
                $result = ['owner' => 'design_system', 'label' => __('The saved design system', 'nomimcp'), 'source' => $post ? $post->post_title : '', 'rules' => 'Use only the colours, fonts, spacing and rules of the active design (get_design). Map them onto the theme or page builder settings; do not invent new values. If something is missing from the design, ask before adding it.'];
                break;

            case 'builder':
                $result = ['owner' => 'builder', 'label' => __('The page builder', 'nomimcp'), 'source' => $builder, 'rules' => sprintf('Design with %s\'s own global colours, fonts, classes and variables (its get_design or site settings tool). Do not style pages with the block editor or theme settings, and do not add fixed values where a global exists.', $builder)];
                break;

            default:
                $result = wp_is_block_theme()
                    ? ['owner' => 'theme', 'label' => __('The theme\'s global styles', 'nomimcp'), 'source' => wp_get_theme()->get('Name'), 'rules' => 'Design with the theme\'s global styles (get_global_styles): its palette, font sizes and spacing presets. Change the global style instead of single blocks, and use preset slugs in blocks rather than fixed values.']
                    : ['owner' => 'theme', 'label' => __('The theme\'s settings', 'nomimcp'), 'source' => wp_get_theme()->get('Name'), 'rules' => 'Design with the theme\'s own settings (theme_get_settings and the theme\'s tools): its colours, fonts and layout. Use custom CSS only for what the theme cannot do.'];
        }

        $result['chosen_by'] = $chosen === 'auto' ? 'automatic' : 'site owner';

        /**
         * Correct who owns the design.
         *
         * @param array $result owner, label, source, chosen_by, rules
         */
        return (array) apply_filters('nomimcp_design_owner', $result);
    }

    /**
     * Label of the active page builder, or '' when none is active.
     */
    private static function activeBuilder(): string
    {
        foreach (Registry::all() as $integration) {
            if (($integration['category'] ?? '') === 'Page builders' && Registry::status($integration)['state'] === 'active') {
                return (string) $integration['label'];
            }
        }

        return '';
    }
}
