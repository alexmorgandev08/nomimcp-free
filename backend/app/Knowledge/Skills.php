<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Integrations\Registry;

/**
 * Skills: written instructions that tell an AI app how to do a kind of job well on WordPress.
 *
 * Built-in skills are Markdown files shipped with the plugin or an add-on. Integrations bring their
 * own, which are offered only while the integration is active. Site owners can add custom skills
 * and switch built-in ones off.
 *
 * A skill file starts with:
 *   ---
 *   name: short-kebab-name
 *   title: Human title
 *   description: When to use this skill, in one sentence.
 *   ---
 */
final class Skills
{
    /**
     * @return array<string,array{name:string,title:string,description:string,source:string,file?:string,id?:int,enabled:bool}>
     */
    public static function all(bool $includeDisabled = false): array
    {
        $disabled = (array) get_option('nomimcp_disabled_skills', []);
        $skills   = [];

        foreach (self::files() as $source => $files) {
            foreach ($files as $file) {
                $head = self::parse((string) file_get_contents($file))[0]; // phpcs:ignore WordPress.WP.AlternativeFunctions
                $name = sanitize_title($head['name'] ?? basename($file, '.md'));

                $skills[$name] = [
                    'name'        => $name,
                    'title'       => $head['title'] ?? $name,
                    'description' => $head['description'] ?? '',
                    'source'      => $source,
                    'file'        => $file,
                    'enabled'     => !\in_array($name, $disabled, true),
                ];
            }
        }

        // A custom skill with the same name replaces a built-in one.
        foreach (Store::all(Store::SKILL) as $post) {
            $skills[$post->post_name] = [
                'name'        => $post->post_name,
                'title'       => $post->post_title,
                'description' => $post->post_excerpt,
                'source'      => 'custom',
                'id'          => $post->ID,
                'enabled'     => !\in_array($post->post_name, $disabled, true),
            ];
        }

        ksort($skills);

        return $includeDisabled ? $skills : array_filter($skills, static fn ($skill) => $skill['enabled']);
    }

    public static function content(array $skill): string
    {
        if (isset($skill['id'])) {
            return (string) get_post_field('post_content', $skill['id']);
        }

        return self::parse((string) file_get_contents($skill['file']))[1]; // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    public static function setEnabled(string $name, bool $enabled): void
    {
        $disabled = array_diff((array) get_option('nomimcp_disabled_skills', []), [$name]);

        if (!$enabled) {
            $disabled[] = $name;
        }

        update_option('nomimcp_disabled_skills', array_values($disabled), false);
    }

    /**
     * @return array<string,string[]> Source label => Markdown files.
     */
    private static function files(): array
    {
        $files = ['built-in' => glob(\dirname(__DIR__, 2) . '/skills/*.md') ?: []];

        foreach (Registry::all() as $integration) {
            if (!empty($integration['skills']) && Registry::status($integration)['state'] === 'active') {
                $files[$integration['label']] = array_filter((array) $integration['skills'], 'is_readable');
            }
        }

        /**
         * Add skill files. Keys are source labels, values are lists of Markdown file paths.
         */
        return (array) apply_filters('nomimcp_skill_files', $files);
    }

    /**
     * @return array{0:array<string,string>,1:string} Front matter and body.
     */
    private static function parse(string $text): array
    {
        if (!preg_match('/^---\s*\n(.*?)\n---\s*\n?(.*)$/s', $text, $m)) {
            return [[], trim($text)];
        }

        $head = [];

        foreach (explode("\n", $m[1]) as $line) {
            if (strpos($line, ':') !== false) {
                [$key, $value]    = explode(':', $line, 2);
                $head[trim($key)] = trim($value);
            }
        }

        return [$head, trim($m[2])];
    }
}
