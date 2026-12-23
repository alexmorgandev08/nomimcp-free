<?php

namespace NomiMCP\Mcp;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps secrets out of what AI apps receive and out of the activity log.
 *
 * Three layers, all deterministic:
 *  1. Values of the secret constants in wp-config.php are removed wherever they appear.
 *  2. Fields whose name says they hold a secret (password, token, api_key, …) are blanked.
 *  3. Text that has the shape of a credential (private keys, password hashes, well-known API key
 *     formats) is blanked.
 *
 * This lowers the chance of a leak; it cannot recognise every secret a plugin stores.
 */
final class Redactor
{
    public const MARK = '[redacted]';

    private const CONFIG_CONSTANTS = [
        'DB_PASSWORD', 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
        'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
    ];

    /** A name segment (between _ - . or spaces) that marks a secret. */
    private const SECRET_WORDS = 'pass|passwd|password|pwd|secret|secrets|token|tokens|apikey|credential|credentials|salt|signature|privatekey';

    /** Longer names that mark a secret wherever they appear in a field name. */
    private const SECRET_PHRASES = ['password', 'secret', 'api_key', 'apikey', 'api-key', 'private_key', 'access_key', 'auth_key', 'license_key', 'activation_key', 'session_tokens', 'client_secret', 'webhook_key'];

    /** Field names that look secret but are part of how tools work. */
    private const ALLOWED_KEYS = ['confirm_token', 'password_protected', 'has_password', 'token_endpoint', 'token_type'];

    private const PATTERNS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s',
        '/\$P\$[.\/0-9A-Za-z]{31}/',                                  // WordPress portable password hash
        '/\$wp\$2[aby]\$\d{2}\$[.\/0-9A-Za-z]{53}/',                  // WordPress 6.8+ password hash
        '/\$2[aby]\$\d{2}\$[.\/0-9A-Za-z]{53}/',                      // bcrypt
        '/\$argon2(?:id|i|d)\$[^\s"\'<]{20,}/',
        '/\b(?:sk|rk)_(?:live|test)_[0-9A-Za-z]{16,}\b/',             // Stripe secret and restricted keys
        '/\bsk-(?:ant-|proj-)?[0-9A-Za-z_\-]{20,}\b/',                // OpenAI, Anthropic
        '/\bgh[pousr]_[0-9A-Za-z]{30,}\b/',                           // GitHub
        '/\bxox[abprs]-[0-9A-Za-z\-]{10,}\b/',                        // Slack
        '/\bAKIA[0-9A-Z]{16}\b/',                                     // AWS access key ID
        '/\bAIza[0-9A-Za-z_\-]{35}\b/',                               // Google API key
        '/\beyJ[0-9A-Za-z_\-]{8,}\.eyJ[0-9A-Za-z_\-]{8,}\.[0-9A-Za-z_\-]{8,}\b/', // JWT
    ];

    /** Pairs of "name" and "value" fields in database rows, e.g. wp_options and the meta tables. */
    private const NAME_VALUE_PAIRS = [['option_name', 'option_value'], ['meta_key', 'meta_value'], ['name', 'value'], ['key', 'value']];

    private static ?array $known = null;

    public static function enabled(): bool
    {
        return (bool) Settings::get('redact_secrets');
    }

    /**
     * Redact a tool result before it goes to the AI app.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    public static function output($value)
    {
        return self::enabled() ? self::walk($value) : $value;
    }

    /**
     * Redact tool input before it is written to the activity log: secret-named fields only,
     * so the log still shows exactly what was asked.
     */
    public static function logInput(array $input): array
    {
        return self::enabled() ? (array) self::walk($input, true) : $input;
    }

    public static function isSecretName(string $name): bool
    {
        $name = strtolower($name);

        if ($name === '' || \in_array($name, self::ALLOWED_KEYS, true)) {
            return false;
        }

        foreach (self::SECRET_PHRASES as $phrase) {
            if (strpos($name, $phrase) !== false) {
                return true;
            }
        }

        return (bool) preg_match('/(?:^|[_\-.\s])(?:' . self::SECRET_WORDS . ')(?:$|[_\-.\s\d])/', $name);
    }

    public static function text(string $text): string
    {
        foreach (self::knownSecrets() as $name => $secret) {
            if (strpos($text, $secret) !== false) {
                $text = str_replace($secret, '[redacted ' . $name . ']', $text);
            }
        }

        // define('DB_PASSWORD', '…') style lines, for any constant that is named like a secret.
        $text = (string) preg_replace_callback(
            '/(define\s*\(\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*,\s*)([\'"])((?:\\\\.|(?!\3).)*)\3/s',
            static fn ($m) => self::isSecretName($m[2]) ? $m[1] . $m[3] . self::MARK . $m[3] : $m[0],
            $text
        );

        return (string) preg_replace(self::PATTERNS, self::MARK, $text);
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private static function walk($value, bool $namesOnly = false)
    {
        if (\is_string($value)) {
            return $namesOnly ? $value : self::text($value);
        }

        // Plain data objects are walked; anything else (errors, objects with behaviour) is left as it is.
        if ($value instanceof \stdClass) {
            return (object) self::walk(get_object_vars($value), $namesOnly);
        }

        if (!\is_array($value)) {
            return $value;
        }

        foreach (self::NAME_VALUE_PAIRS as [$nameField, $valueField]) {
            if (isset($value[$nameField], $value[$valueField]) && \is_string($value[$nameField]) && self::isSecretName($value[$nameField])) {
                $value[$valueField] = self::MARK;
            }
        }

        foreach ($value as $key => $item) {
            if (\is_string($key) && self::isSecretName($key) && $item !== null && $item !== '' && $item !== false && !\is_bool($item)) {
                $value[$key] = self::MARK;
            } else {
                $value[$key] = self::walk($item, $namesOnly);
            }
        }

        return $value;
    }

    /**
     * @return array<string,string> Constant name => value, for values long enough to match safely.
     */
    private static function knownSecrets(): array
    {
        if (self::$known === null) {
            self::$known = [];

            foreach (self::CONFIG_CONSTANTS as $constant) {
                $secret = \defined($constant) ? (string) \constant($constant) : '';

                if (\strlen($secret) >= 8) {
                    self::$known[$constant] = $secret;
                }
            }

            /**
             * Add exact values that must never reach an AI app.
             *
             * @param array<string,string> $secrets Label => value.
             */
            self::$known = array_filter((array) apply_filters('nomimcp_known_secrets', self::$known), static fn ($s) => \is_string($s) && \strlen($s) >= 8);
        }

        return self::$known;
    }
}
