<?php

namespace NomiMCP\Chat;

if (!defined('ABSPATH')) {
    exit;
}

use NomiMCP\Admin\RestApi;
use NomiMCP\Knowledge\KnowledgeTools;
use NomiMCP\Mcp\Connection;
use NomiMCP\Mcp\Policy;
use NomiMCP\Mcp\Settings;
use NomiMCP\Mcp\ToolRegistry;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WP_Error;
use WP_REST_Request;

/**
 * Chat with an AI assistant inside the dashboard.
 *
 * It uses the AI provider configured in WordPress (7.0+) and the same tools, policy, activity log
 * and undo as AI apps connected over MCP. Conversations are saved per user (the last 30), without
 * the contents of attached files; a model can be chosen from the configured providers.
 */
final class Chat
{
    private const MAX_STEPS = 12;

    private const MAX_HISTORY = 40;

    private const SESSIONS_META = 'nomimcp_chats';

    private const MAX_SESSIONS = 30;

    private const MAX_FILES = 4;

    private const MAX_FILE_BYTES = 4 * MB_IN_BYTES;

    /** Kinds of file the chat accepts; the provider decides what it can read. */
    private const FILE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf', 'text/plain', 'text/markdown', 'text/csv'];

    /**
     * Pages shown in the chat's preview pane have no admin bar, so they look as visitors see them.
     */
    public static function boot(): void
    {
        add_filter('show_admin_bar', static fn ($show) => isset($_GET['nomimcp_preview']) ? false : $show); // phpcs:ignore WordPress.Security.NonceVerification -- Display only.
    }

    public static function routes(): void
    {
        $id     = '/chat/sessions/(?P<id>[a-z0-9-]{6,40})';
        $routes = [['/chat', 'POST', 'send'], ['/chat/status', 'GET', 'status'], ['/chat/models', 'GET', 'models'], ['/chat/sessions', 'GET', 'sessions'], [$id, 'GET', 'session'], [$id, 'DELETE', 'deleteSession']];

        foreach ($routes as [$route, $method, $callback]) {
            register_rest_route(RestApi::REST_NAMESPACE, $route, [
                'methods'             => $method,
                'callback'            => [self::class, $callback],
                'permission_callback' => static fn () => current_user_can('manage_options'),
            ]);
        }
    }

    public static function status(): array
    {
        if (!\function_exists('wp_ai_client_prompt')) {
            return ['available' => false, 'reason' => __('The dashboard chat needs WordPress 7.0 or newer.', 'nomimcp')];
        }

        if (\function_exists('wp_supports_ai') && !wp_supports_ai()) {
            return ['available' => false, 'reason' => __('AI features are switched off in WordPress.', 'nomimcp')];
        }

        try {
            $supported = wp_ai_client_prompt('Hello')->is_supported_for_text_generation();
        } catch (\Throwable $e) {
            $supported = false;
        }

        return $supported
            ? ['available' => true, 'reason' => '', 'tools' => \count(self::abilities())]
            : ['available' => false, 'reason' => __('No AI provider is connected. Add one under Settings → Connectors, then come back.', 'nomimcp'), 'settings_url' => admin_url('options-connectors.php')];
    }

    public static function send(WP_REST_Request $request)
    {
        $status = self::status();

        if (!$status['available']) {
            return new WP_Error('nomimcp_chat_unavailable', $status['reason'], ['status' => 400]);
        }

        if (!Settings::get('enabled')) {
            return new WP_Error('nomimcp_disabled', __('AI access is switched off for this site.', 'nomimcp'), ['status' => 400]);
        }

        $messages = \array_slice(array_values(array_filter((array) $request->get_param('messages'), static fn ($m) => \is_array($m) && isset($m['role'], $m['text']) && trim((string) $m['text']) !== '')), -self::MAX_HISTORY);

        if (!$messages || end($messages)['role'] !== 'user') {
            return new WP_Error('nomimcp_chat_empty', __('Write a message first.', 'nomimcp'), ['status' => 400]);
        }

        $files = self::files((array) (end($messages)['files'] ?? []));

        if (is_wp_error($files)) {
            return $files;
        }

        // Earlier messages go back as text; their files were sent once and are only named now.
        $history = array_map(static function ($m) {
            $names = array_filter(array_map(static fn ($f) => (string) ($f['name'] ?? ''), (array) ($m['files'] ?? [])));
            $text  = (string) $m['text'] . ($names ? "\n[Attached: " . implode(', ', $names) . ']' : '');

            return $m['role'] === 'user' ? new UserMessage([new MessagePart($text)]) : new ModelMessage([new MessagePart($text)]);
        }, $messages);
        array_pop($history);
        $last = new UserMessage(array_merge([new MessagePart((string) end($messages)['text'])], array_map(static fn ($file) => new MessagePart($file), $files)));

        $model   = self::model((string) $request->get_param('model'));
        $page    = self::page((string) $request->get_param('page'));
        $session = sanitize_key((string) $request->get_param('session'));

        Connection::actAs(__('Dashboard chat', 'nomimcp'));
        @set_time_limit(180); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions

        $abilities = self::abilities();
        $resolver  = new \WP_AI_Client_Ability_Function_Resolver(...$abilities);
        $actions   = [];
        $logStart  = self::lastActivityId();

        try {
            $history[] = $last;

            for ($step = 0; $step < self::MAX_STEPS; $step++) {
                $prompt = wp_ai_client_prompt()
                    ->with_history(...$history)
                    ->using_system_instruction(self::instructions($page))
                    ->using_abilities(...$abilities);

                if ($model) {
                    $prompt = $prompt->using_model_preference($model);
                }

                $result = $prompt->generate_text_result();

                if (is_wp_error($result)) {
                    $result->add_data(['status' => 502]);

                    return $result;
                }

                $message   = $result->toMessage();
                $history[] = $message;

                if (!$resolver->has_ability_calls($message)) {
                    return self::reply($session, $messages, self::text($message), self::actionsSince($logStart));
                }

                $history[] = $resolver->execute_abilities($message);
            }
        } catch (\Throwable $e) {
            return new WP_Error('nomimcp_chat_failed', $e->getMessage(), ['status' => 502]);
        }

        return self::reply($session, $messages, __('I stopped after many steps without finishing. Tell me how to continue.', 'nomimcp'), self::actionsSince($logStart));
    }

    /**
     * The reply for the browser, after saving the conversation when it has a session ID.
     */
    private static function reply(string $session, array $messages, string $text, array $actions): array
    {
        if ($session !== '') {
            $messages[] = ['role' => 'assistant', 'text' => $text, 'actions' => $actions];
            self::saveSession($session, $messages);
        }

        return ['reply' => $text, 'actions' => $actions, 'session' => $session];
    }

    /**
     * Attached files as data URLs, checked for type and size.
     *
     * @return \WordPress\AiClient\Files\DTO\File[]|WP_Error
     */
    private static function files(array $files)
    {
        $out = [];

        foreach (\array_slice($files, 0, self::MAX_FILES) as $file) {
            $data = (string) ($file['data'] ?? '');

            if (!preg_match('#^data:([a-z]+/[a-z0-9.+-]+);base64,#i', $data, $m)) {
                continue;
            }

            $type = strtolower($m[1]);

            if (!\in_array($type, self::FILE_TYPES, true)) {
                /* translators: %s: file name */
                return new WP_Error('nomimcp_chat_file', sprintf(__('%s is not a kind of file the chat can send. Use an image, a PDF or a text file.', 'nomimcp'), (string) ($file['name'] ?? '')), ['status' => 400]);
            }

            if ((\strlen($data) - \strlen($m[0])) * 3 / 4 > self::MAX_FILE_BYTES) {
                /* translators: %s: file name */
                return new WP_Error('nomimcp_chat_file', sprintf(__('%s is larger than 4 MB.', 'nomimcp'), (string) ($file['name'] ?? '')), ['status' => 400]);
            }

            $out[] = new \WordPress\AiClient\Files\DTO\File($data, $type);
        }

        return $out;
    }

    /**
     * A chosen model as [provider, model ID], when it belongs to a configured provider.
     */
    private static function model(string $choice): ?array
    {
        if (strpos($choice, '::') === false) {
            return null;
        }

        [$provider, $id] = explode('::', $choice, 2);

        foreach (self::modelList() as $model) {
            if ($model['provider'] === $provider && $model['id'] === $id) {
                return [$provider, $id];
            }
        }

        return null;
    }

    /**
     * The page the user is looking at in the live preview, so "this page" means something.
     */
    private static function page(string $url): ?array
    {
        if ($url === '' || strpos($url, home_url()) !== 0) {
            return null;
        }

        $id = url_to_postid(remove_query_arg('nomimcp_preview', $url));

        return ['url' => remove_query_arg('nomimcp_preview', $url), 'id' => $id, 'title' => $id ? get_the_title($id) : ''];
    }

    public static function models(): array
    {
        return ['models' => self::modelList()];
    }

    /**
     * Text models of every configured provider. Asking providers for their models can be slow, so the list is cached.
     *
     * @return array<int,array{provider:string,id:string,name:string}>
     */
    private static function modelList(): array
    {
        $cached = get_transient('nomimcp_chat_models');

        if (\is_array($cached)) {
            return $cached;
        }

        $models = [];

        try {
            $registry = \WordPress\AiClient\AiClient::defaultRegistry();

            foreach ($registry->getRegisteredProviderIds() as $provider) {
                if (!$registry->isProviderConfigured($provider)) {
                    continue;
                }

                $class = $registry->getProviderClassName($provider);

                foreach ($class::modelMetadataDirectory()->listModelMetadata() as $meta) {
                    $text = array_filter($meta->getSupportedCapabilities(), static fn ($c) => $c->isTextGeneration());

                    if ($text) {
                        $models[] = ['provider' => $provider, 'id' => $meta->getId(), 'name' => $meta->getName()];
                    }
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        set_transient('nomimcp_chat_models', $models, 6 * HOUR_IN_SECONDS);

        return $models;
    }

    public static function sessions(): array
    {
        $sessions = array_values(self::allSessions());
        usort($sessions, static fn ($a, $b) => $b['updated'] <=> $a['updated']);

        return ['sessions' => array_map(static fn ($s) => ['id' => $s['id'], 'title' => $s['title'], 'updated' => gmdate('c', $s['updated']), 'count' => \count($s['messages'])], $sessions)];
    }

    public static function session(WP_REST_Request $request)
    {
        $session = self::allSessions()[(string) $request['id']] ?? null;

        return $session ?: new WP_Error('nomimcp_chat_session', __('That conversation no longer exists.', 'nomimcp'), ['status' => 404]);
    }

    public static function deleteSession(WP_REST_Request $request): array
    {
        $sessions = self::allSessions();
        unset($sessions[(string) $request['id']]);
        update_user_meta(get_current_user_id(), self::SESSIONS_META, $sessions);

        return self::sessions();
    }

    private static function allSessions(): array
    {
        $sessions = get_user_meta(get_current_user_id(), self::SESSIONS_META, true);

        return \is_array($sessions) ? $sessions : [];
    }

    /**
     * Save a conversation for this user: text, attached file names and the actions, never the file contents.
     */
    private static function saveSession(string $id, array $messages): void
    {
        $sessions = self::allSessions();
        $clean    = array_map(static fn ($m) => array_filter([
            'role'    => $m['role'] === 'user' ? 'user' : 'assistant',
            'text'    => (string) $m['text'],
            'files'   => array_values(array_map(static fn ($f) => ['name' => sanitize_file_name((string) ($f['name'] ?? '')), 'type' => (string) ($f['type'] ?? '')], (array) ($m['files'] ?? []))),
            'actions' => (array) ($m['actions'] ?? []),
        ]), \array_slice($messages, -80));
        $first = (string) ($clean[0]['text'] ?? '');

        $sessions[$id] = [
            'id'       => $id,
            'title'    => $sessions[$id]['title'] ?? (mb_substr(trim(preg_replace('/\s+/', ' ', $first)), 0, 60) ?: __('Conversation', 'nomimcp')),
            'updated'  => time(),
            'messages' => $clean,
        ];

        // Keep the most recent conversations only.
        uasort($sessions, static fn ($a, $b) => $b['updated'] <=> $a['updated']);
        update_user_meta(get_current_user_id(), self::SESSIONS_META, \array_slice($sessions, 0, self::MAX_SESSIONS, true));
    }

    /**
     * The tools the signed-in administrator may use under the site's preset, as abilities.
     *
     * @return \WP_Ability[]
     */
    private static function abilities(): array
    {
        $abilities = [];

        foreach (ToolRegistry::all() as $tool) {
            if (!Policy::allows($tool)) {
                continue;
            }

            $ability = wp_get_ability(ToolRegistry::abilityName($tool['name']));

            if ($ability) {
                $abilities[] = $ability;
            }
        }

        return $abilities;
    }

    private static function instructions(?array $page = null): string
    {
        $context = KnowledgeTools::context();
        $skills  = implode("\n", array_map(static fn ($s) => '- ' . $s['name'] . ': ' . $s['description'], $context['skills']));
        $user    = wp_get_current_user();

        return "You are the assistant inside the WordPress dashboard of \"{$context['site']['name']}\" ({$context['site']['url']}), working for {$user->display_name}.\n"
            . "Use the tools to do what is asked on this site. Read before you change. New posts are drafts unless asked to publish. Every change is logged and can be undone with undo_action; mention that when you changed something.\n"
            . "Answer briefly, in the language the user writes in. Give links to what you created or changed.\n"
            . ($context['instructions'] !== '' ? "\nInstructions from the site owner:\n{$context['instructions']}\n" : '')
            . ($context['design'] ? "\nActive design system: \"{$context['design']['name']}\". Read it with get_design before building or restyling pages.\n" : '')
            . ($skills !== '' ? "\nSkills (read one with get_skill before doing that kind of work):\n{$skills}\n" : '')
            . ($page ? "\nThe user is looking at {$page['url']}" . ($page['id'] ? " (post ID {$page['id']}, \"{$page['title']}\")" : '') . " in the live preview. \"This page\" means that page.\n" : '');
    }

    private static function text($message): string
    {
        $text = '';

        foreach ($message->getParts() as $part) {
            if ($part->getType()->isText()) {
                $text .= $part->getText();
            }
        }

        return trim($text);
    }

    private static function lastActivityId(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM %i', \NomiMCP\Activity\Recorder::logTable())); // phpcs:ignore WordPress.DB
    }

    /**
     * What the assistant did during this reply, for the chat to show with undo buttons.
     */
    private static function actionsSince(int $id): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, tool, risk, status, summary, error, undoable FROM %i WHERE id > %d AND user_id = %d ORDER BY id ASC LIMIT 50', \NomiMCP\Activity\Recorder::logTable(), $id, get_current_user_id())); // phpcs:ignore WordPress.DB

        return array_map(static fn ($row) => [
            'id'       => (int) $row->id,
            'tool'     => $row->tool,
            'risk'     => $row->risk,
            'status'   => $row->status,
            'summary'  => (string) ($row->summary ?: $row->error),
            'can_undo' => (bool) $row->undoable && $row->status === 'success',
            'link'     => self::linkFor((int) $row->id),
        ], (array) $rows);
    }

    /**
     * Where to look at what an action changed: the post it touched, as a preview for drafts.
     */
    private static function linkFor(int $activityId): string
    {
        global $wpdb;

        $postId = (int) $wpdb->get_var($wpdb->prepare("SELECT object_id FROM %i WHERE activity_id = %d AND object_type IN ('post', 'postfull') ORDER BY id ASC LIMIT 1", \NomiMCP\Activity\Recorder::snapshotTable(), $activityId)); // phpcs:ignore WordPress.DB
        $post   = $postId ? get_post($postId) : null;

        if (!$post || !is_post_type_viewable($post->post_type) || $post->post_status === 'trash') {
            return '';
        }

        return (string) ($post->post_status === 'publish' ? get_permalink($post) : get_preview_post_link($post));
    }
}
