import { type ComponentType, type ReactNode } from 'react'

import { type State, type Tool } from '../api'

/**
 * Places where an add-on adds to the admin app. The free plugin's build gets this empty object. An add-on that ships
 * its own build of the app (see Config::adminAssets) replaces this module with one that fills these places in.
 */
export type Run = (request: Promise<State>) => Promise<boolean>

export interface AddonPageProps {
  run: Run
  setState: (update: (state: State) => State) => void
  state: State
}

export interface AddonPage {
  /** Route of the menu item this page follows, such as "/activity". */
  after: string
  icon: ReactNode
  /** Hash route, such as "/approvals". */
  key: string
  label: string
  /** The menu label, for example with a count next to it. */
  menuLabel?: (state: State) => ReactNode
  Page: ComponentType<AddonPageProps>
}

export interface Notice {
  action: string
  message: string
  route: string
  type: 'info' | 'warning'
}

export interface Addon {
  /** Buttons above the activity list. */
  ActivityActions?: ComponentType
  /** Tags in the page header, next to "AI access". */
  HeaderTags?: ComponentType<{ state: State }>
  /** Replaces the fourth figure on the Overview. */
  OverviewStat?: ComponentType<{ go: (route: string) => void; state: State }>
  /** Cards on the Permissions page, after the presets. */
  PermissionsCards?: ComponentType<{ run: Run; state: State }>
  /** Cards at the top of the Settings page. */
  SettingsCards?: ComponentType<{ run: Run; state: State }>
  overviewNotices?: (state: State) => Notice[]
  pages?: AddonPage[]
  /** Whether a tool of a risk the presets do not cover (such as "power") is available, and why not. */
  toolAvailability?: (tool: Tool, state: State) => undefined | { allowed: boolean; why: string }
}

const addon: Addon = {}

export default addon
