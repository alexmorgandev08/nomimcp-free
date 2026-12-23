import { type Preset } from './api'

/** Tag colours follow the Codenomi status mapping: the more a tool can change, the stronger the colour. */
export const riskLabel: Record<string, { color: string; text: string }> = {
  admin: { color: 'warning', text: 'Site settings' },
  publish: { color: 'warning', text: 'Goes live' },
  read: { color: 'default', text: 'Read' },
  write: { color: 'default', text: 'Write' }
}

/** Activity results, following the Codenomi status colours. */
export const statusLabel: Record<string, { color: string; text: string }> = {
  denied: { color: 'error', text: 'Blocked' },
  error: { color: 'error', text: 'Failed' },
  failed: { color: 'error', text: 'Failed' },
  running: { color: 'warning', text: 'Did not finish' },
  success: { color: 'success', text: 'Done' },
  undone: { color: 'default', text: 'Undone' }
}

/** From the least to the most an AI app may do. */
export const presetOrder: Preset[] = ['read_only', 'content_editor', 'admin']

export const presetDescription: Record<Preset, string> = {
  admin: 'Also change menus, templates, site styles and redirects, and clear the cache.',
  content_editor: 'Write and publish posts, pages, media and comments.',
  read_only: 'Look at content and settings. Change nothing.'
}

export const presetLabel: Record<Preset, string> = {
  admin: 'Content and design',
  content_editor: 'Content editor',
  read_only: 'Read only'
}
