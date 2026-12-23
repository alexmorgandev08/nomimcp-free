import { restUrl } from './restUrl'

export type Preset = 'admin' | 'content_editor' | 'read_only'

export interface Tool {
  description: string
  enabled: boolean
  group: string
  label: string
  name: string
  note: string
  risk: string
  source: string
}

export interface Integration {
  category: string
  description: string
  id: string
  label: string
  reason: string
  state: 'active' | 'missing' | 'off' | 'outdated'
  tools: null | number
  version: string
}

export interface ChatAction {
  can_undo: boolean
  id: number
  link: string
  risk: string
  status: string
  summary: string
  tool: string
}

export interface ChatFile {
  /** Data URL; only sent with the message it belongs to, never stored. */
  data?: string
  name: string
  type: string
}

export interface ChatMessage {
  actions?: ChatAction[]
  files?: ChatFile[]
  role: 'assistant' | 'user'
  text: string
}

export interface ChatModel {
  id: string
  name: string
  provider: string
}

export interface ChatSession {
  count: number
  id: string
  title: string
  updated: string
}

export interface SnapshotItem {
  client: string
  id: number
  objects: string[]
  summary: string
  time: string
  tool: string
  undone: boolean
  user: string
}

export interface Skill {
  content: string
  custom: boolean
  description: string
  enabled: boolean
  name: string
  source: string
  title: string
}

export interface Memory {
  content: string
  id: number
  saved_by: string
  scope: string
  title: string
  type: string
  updated: string
}

export interface DesignToken {
  name?: string
  slug: string
  use?: string
  value: string
}

export interface Design {
  active: boolean
  buttons: { background?: string; radius?: string; text?: string }
  colors: DesignToken[]
  font_sizes: DesignToken[]
  fonts: { body?: string; heading?: string }
  id: number
  name: string
  problems: { level: string; message: string }[]
  radius: string
  rules: string
  spacing: DesignToken[]
}

export interface Knowledge {
  designs: Design[]
  instructions: string
  memories: Memory[]
  skills: Skill[]
}

export interface Connection {
  client: string
  connected_at: string
  grant_id: string
  last_used_at: null | string
  preset: Preset
  type: 'app_password' | 'oauth'
  user: string
}

export type DesignOwnerChoice = 'auto' | 'builder' | 'design_system' | 'theme'

export interface State {
  connections: Connection[]
  presetRisks: Record<Preset, string[]>
  integrations: Integration[]
  settings: {
    disabled_integrations: string[]
    disabled_tools: string[]
    enabled: boolean
    expose_discovered: boolean
    design_owner: DesignOwnerChoice
    preset: Preset
    rate_calls: number
    rate_changes: number
    read_mode: boolean
    redact_secrets: boolean
  }
  designOwner: { chosen_by: string; label: string; owner: string; rules: string; source: string }
  /** The plugin's name and logo; an add-on can change them. */
  brand: { hideCompany: boolean; logo: string; name: string }
  /** On a multisite network, for a network administrator. */
  network: boolean
  scheduler: 'action_scheduler' | 'wp_cron'
  stats: { actions: number; changes: number; denied: number; undoable: number }
  site: {
    appPasswords: boolean
    environment: string
    hosting: { advice: string; id: string; kind: string; name: string }[]
    mcpUrl: string
    pageCaches: string[]
    name: string
    retentionDays: number
    type: { environment: string; environment_set: boolean; host: string; live: boolean; reasons: string[] }
    userLogin: string
  }
  tools: Tool[]
}

export interface ActivityItem {
  can_undo: boolean
  client: string
  id: number
  input: unknown
  /** The tool's readable name. */
  label: string
  risk: string
  status: string
  summary: string
  time: string
  tool: string
  undone: null | { by: string; time: string }
  user: string
}

export interface Check {
  detail: string
  fix: string
  fixable: boolean
  id: string
  label: string
  status: 'fail' | 'pass' | 'warn'
}

export class ApiError extends Error {
  constructor(
    message: string,
    public code: string,
    public data: Record<string, unknown>
  ) {
    super(message)
  }
}

/** One site of a multisite network, as the Network page lists it. */
export interface NetworkSite {
  /** AI actions in the last 7 days. */
  actions: number
  /** Nomi MCP is active on the site. */
  active: boolean
  adminUrl: string
  connections: number
  /** AI access is on. */
  enabled: boolean
  id: number
  main: boolean
  name: string
  url: string
}

export async function call<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const response = await fetch(restUrl(SERVER_VARIABLES.restRoot, path), {
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': SERVER_VARIABLES.restNonce },
    method
  })
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  const data: any = await response.json().catch(() => ({}))

  if (!response.ok) {
    throw new ApiError(data?.message ?? `Request failed (${response.status})`, data?.code ?? '', data?.data ?? {})
  }

  return data as T
}

const base = 'nomimcp/v1'

export const api = {
  activity: (page: number, perPage: number, changesOnly: boolean) =>
    call<{ items: ActivityItem[]; total: number }>(
      `${base}/activity?page=${page}&per_page=${perPage}&changes_only=${changesOnly}`
    ),
  createAppPassword: (preset: Preset, app: string) =>
    call<{ connections: Connection[]; password: string }>(`${base}/app-passwords`, 'POST', { app, preset }),
  diagnostics: () => call<{ checks: Check[] }>(`${base}/diagnostics`),
  fix: (id: string) => call<{ checks: Check[]; fixed: boolean }>(`${base}/diagnostics/fix`, 'POST', { id }),
  disconnect: (grantId: string) => call<{ connections: Connection[] }>(`${base}/connections/${grantId}`, 'DELETE'),
  chat: (messages: ChatMessage[], options: { model?: string; page?: string; session?: string } = {}) =>
    call<{ actions: ChatAction[]; reply: string; session: string }>(`${base}/chat`, 'POST', { messages, ...options }),
  chatModels: () => call<{ models: ChatModel[] }>(`${base}/chat/models`),
  chatSession: (id: string) => call<{ id: string; messages: ChatMessage[]; title: string }>(`${base}/chat/sessions/${id}`),
  chatSessions: () => call<{ sessions: ChatSession[] }>(`${base}/chat/sessions`),
  deleteChatSession: (id: string) => call<{ sessions: ChatSession[] }>(`${base}/chat/sessions/${id}`, 'DELETE'),
  /** Pages and posts of this site by title, through the WordPress search endpoint. */
  searchContent: (search: string) =>
    call<{ id: number; title: string; type: string; subtype: string; url: string }[]>(
      `wp/v2/search?type=post&per_page=10&search=${encodeURIComponent(search)}`
    ),
  chatStatus: () => call<{ available: boolean; reason: string; settings_url?: string; tools?: number }>(`${base}/chat/status`),
  knowledge: () => call<Knowledge>(`${base}/knowledge`),
  knowledgeDelete: (path: string) => call<Knowledge>(`${base}/knowledge/${path}`, 'DELETE'),
  knowledgePost: (path: string, body: unknown) => call<Knowledge>(`${base}/knowledge/${path}`, 'POST', body),
  saveSettings: (changes: Partial<State['settings']>) => call<State>(`${base}/settings`, 'POST', changes),
  networkSites: (page: number) =>
    call<{ items: NetworkSite[]; perPage: number; total: number }>(`${base}/network/sites?page=${page}`),
  saveNetworkSite: (id: number, enabled: boolean) => call<NetworkSite>(`${base}/network/sites/${id}`, 'POST', { enabled }),
  state: () => call<State>(`${base}/state`),
  snapshots: (page: number, perPage: number, includeUndone: boolean) =>
    call<{ items: SnapshotItem[]; retentionDays: number; total: number }>(
      `${base}/snapshots?page=${page}&per_page=${perPage}${includeUndone ? '&include_undone=1' : ''}`
    ),
  undo: (id: number, force = false) => call<{ undone: number }>(`${base}/activity/${id}/undo`, 'POST', { force }),
  undoToday: () =>
    call<{ failed: Record<string, string>; undone: number[] }>(`${base}/activity/undo-today`, 'POST')
}
