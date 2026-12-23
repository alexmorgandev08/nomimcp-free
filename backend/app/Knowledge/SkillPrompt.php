<?php

namespace NomiMCP\Knowledge;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Mcp\Settings;
use WP\MCP\Domain\Prompts\Contracts\McpPromptBuilderInterface;

/**
 * One skill offered as an MCP prompt, so AI apps that show prompts (such as Claude's "/" menu) list every skill
 * and can load it with one pick. Choosing it returns the skill's full instructions.
 */
final class SkillPrompt implements McpPromptBuilderInterface
{
    private array $skill;

    public function __construct(array $skill)
    {
        $this->skill = $skill;
    }

    /**
     * Prompts for every enabled skill, or none when the MCP Adapter in use has no prompt support.
     *
     * @return self[]
     */
    public static function all(): array
    {
        if (!interface_exists(McpPromptBuilderInterface::class)) {
            return [];
        }

        return array_values(array_map(static fn ($skill) => new self($skill), Skills::all()));
    }

    public function build(): array
    {
        return array_filter([
            'name'        => $this->get_name(),
            'title'       => $this->get_title(),
            'description' => $this->get_description(),
        ]);
    }

    public function get_name(): string
    {
        return 'skill-' . $this->skill['name'];
    }

    public function get_title(): ?string
    {
        return (string) $this->skill['title'];
    }

    public function get_description(): ?string
    {
        return (string) ($this->skill['description'] ?: $this->skill['title']);
    }

    public function get_arguments(): array
    {
        return [];
    }

    public function handle(array $arguments): array
    {
        return [
            'description' => $this->get_description(),
            'messages'    => [[
                'role'    => 'user',
                'content' => ['type' => 'text', 'text' => sprintf("Follow this skill from the site \"%s\" for the work that follows.\n\n%s", get_bloginfo('name'), $this->body())],
            ]],
        ];
    }

    /**
     * The skill text, with its title as a heading unless the text already starts with one.
     */
    private function body(): string
    {
        $content = trim(Skills::content($this->skill));

        return strpos($content, '# ') === 0 ? $content : '# ' . $this->skill['title'] . "\n\n" . $content;
    }

    public function has_permission(array $arguments): bool
    {
        return is_user_logged_in() && (bool) Settings::get('enabled') && current_user_can('read');
    }
}
