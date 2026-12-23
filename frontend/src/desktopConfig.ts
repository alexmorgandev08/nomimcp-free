export const DESKTOP_APPS = ['Claude Desktop', 'Claude Code', 'Cursor', 'VS Code', 'Gemini CLI', 'Other app'] as const

export type DesktopApp = (typeof DESKTOP_APPS)[number]

/** The settings file of each code editor that reads its MCP servers from a file. */
export const CONFIG_FILE: Partial<Record<DesktopApp, string>> = {
  Cursor: '~/.cursor/mcp.json (all projects) or .cursor/mcp.json (one project)',
  'Gemini CLI': '~/.gemini/settings.json',
  'VS Code': '.vscode/mcp.json in your project'
}

/**
 * The entry of this site in an editor's MCP settings file. Each editor has its own format.
 * Without headers, the editor signs in through this site's OAuth page.
 */
export function editorConfig(app: DesktopApp, url: string, headers?: Record<string, string>): string {
  const auth = headers ? { headers } : {}

  if (app === 'VS Code') {
    return JSON.stringify({ servers: { wordpress: { type: 'http', url, ...auth } } }, undefined, 2)
  }

  // Gemini CLI names the address of a streamable HTTP server "httpUrl"; Cursor names it "url".
  const server = app === 'Gemini CLI' ? { httpUrl: url, ...auth } : { url, ...auth }

  return JSON.stringify({ mcpServers: { wordpress: server } }, undefined, 2)
}

/**
 * Ready-to-paste setup for apps that sign in with an Application Password.
 * Claude Desktop reaches remote servers through the mcp-remote bridge; Claude Code speaks HTTP directly.
 * Cursor, VS Code and Gemini CLI read the server and its header from their settings file.
 * Any other app gets the address and the header to send, for its own settings screen.
 */
export function desktopConfig(app: DesktopApp, url: string, login: string, password: string): string {
  // Encode as UTF-8 first: btoa only accepts Latin-1, and logins can contain other characters.
  const basic = btoa(String.fromCodePoint(...new TextEncoder().encode(`${login}:${password}`)))
  const header = `Authorization: Basic ${basic}`

  if (app === 'Other app') {
    return `URL: ${url}\n${header}`
  }

  if (app === 'Claude Code') {
    return `claude mcp add --transport http wordpress ${url} --header "${header}"`
  }

  if (app in CONFIG_FILE) {
    return editorConfig(app, url, { Authorization: `Basic ${basic}` })
  }

  const server = {
    args: ['-y', 'mcp-remote', url, '--header', header],
    command: 'npx'
  }

  return JSON.stringify({ mcpServers: { wordpress: server } }, undefined, 2)
}

/** Opens Claude's "Add custom connector" dialog with the name and URL filled in. */
export function claudeAiLink(name: string, url: string): string {
  return `https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=${encodeURIComponent(name)}&connectorUrl=${encodeURIComponent(url)}`
}

export const CHATGPT_CONNECTORS = 'https://chatgpt.com/plugins#settings/Connectors?create-connector=true'
