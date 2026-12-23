<?php

namespace NomiMCP\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Knowledge\Designs;
use NomiMCP\Knowledge\KnowledgeTools;
use NomiMCP\Knowledge\Skills;
use NomiMCP\Knowledge\Store;
use WP_REST_Request;

/**
 * REST API behind the Knowledge page: instructions, skills, memories and design systems.
 */
final class KnowledgeApi
{
    public static function routes(): void
    {
        $routes = [
            ['/knowledge', 'GET', 'all'],
            ['/knowledge/instructions', 'POST', 'saveInstructions'],
            ['/knowledge/skills', 'POST', 'saveSkill'],
            ['/knowledge/skills/toggle', 'POST', 'toggleSkill'],
            ['/knowledge/skills/(?P<name>[a-z0-9-]+)', 'DELETE', 'deleteSkill'],
            ['/knowledge/memories/(?P<id>\d+)', 'DELETE', 'deleteMemory'],
            ['/knowledge/designs', 'POST', 'saveDesign'],
            ['/knowledge/designs/(?P<id>\d+)/activate', 'POST', 'activateDesign'],
            ['/knowledge/designs/(?P<id>\d+)', 'DELETE', 'deleteDesign'],
        ];

        foreach ($routes as [$route, $method, $callback]) {
            register_rest_route(RestApi::REST_NAMESPACE, $route, [
                'methods'             => $method,
                'callback'            => [self::class, $callback],
                'permission_callback' => static fn () => current_user_can('manage_options'),
            ]);
        }
    }

    public static function all(): array
    {
        $skills = [];

        foreach (Skills::all(true) as $skill) {
            $skills[] = array_intersect_key($skill, array_flip(['name', 'title', 'description', 'source', 'enabled'])) + ['content' => Skills::content($skill), 'custom' => isset($skill['id'])];
        }

        return [
            'instructions' => (string) get_option('nomimcp_site_instructions', ''),
            'skills'       => $skills,
            'memories'     => array_map([KnowledgeTools::class, 'memory'], Store::all(Store::MEMORY, ['orderby' => 'modified', 'order' => 'DESC'])),
            'designs'      => array_map(static fn ($post) => Designs::read($post->ID) + ['problems' => Designs::check(Designs::read($post->ID))], Store::all(Store::DESIGN)),
        ];
    }

    public static function saveInstructions(WP_REST_Request $request): array
    {
        update_option('nomimcp_site_instructions', mb_substr(sanitize_textarea_field((string) $request->get_param('text')), 0, Store::MAX_CONTENT), false);

        return self::all();
    }

    public static function saveSkill(WP_REST_Request $request)
    {
        return self::done(KnowledgeTools::saveSkill((array) $request->get_json_params()));
    }

    public static function toggleSkill(WP_REST_Request $request): array
    {
        Skills::setEnabled(sanitize_title((string) $request->get_param('name')), (bool) $request->get_param('enabled'));

        return self::all();
    }

    public static function deleteSkill(WP_REST_Request $request)
    {
        return self::done(KnowledgeTools::deleteSkill(['name' => $request['name']]));
    }

    public static function deleteMemory(WP_REST_Request $request)
    {
        // An administrator can remove any memory, including another user's personal one.
        return self::done(Store::trash(Store::MEMORY, (int) $request['id']));
    }

    public static function saveDesign(WP_REST_Request $request)
    {
        return self::done(KnowledgeTools::saveDesign((array) $request->get_json_params()));
    }

    public static function activateDesign(WP_REST_Request $request)
    {
        return self::done(KnowledgeTools::activateDesign(['id' => (int) $request['id'], 'apply_to_theme' => (bool) $request->get_param('apply_to_theme')]));
    }

    public static function deleteDesign(WP_REST_Request $request)
    {
        return self::done(KnowledgeTools::deleteDesign(['id' => (int) $request['id']]));
    }

    /**
     * @param mixed $result
     */
    private static function done($result)
    {
        if (is_wp_error($result)) {
            $result->add_data(['status' => 400]);

            return $result;
        }

        return self::all();
    }
}
