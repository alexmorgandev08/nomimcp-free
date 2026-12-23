import type { ThemeConfig } from 'antd'

import type { CodenomiBrand } from './codenomi-ui'

/**
 * Nomi MCP's own primary color: teal from the Coolors trending palettes. It sets Nomi apart from the
 * WordPress admin blue, and white text on it reaches 4.5:1. The dark-mode accent comes from the same palette.
 */
export const NOMI_BRAND: CodenomiBrand = {
  primary: '#218380',
  darkAccent: '#73D2DE',
}

/**
 * Nomi's additions to the shared Codenomi theme. The shared border color is right for input boxes but too faint
 * for the small circle of a radio button or the box of a checkbox: these borders reach 3:1 on the surface.
 */
export function nomiTheme(dark: boolean): ThemeConfig {
  const control = { colorBorder: dark ? '#64748B' : '#7F8CA0' }
  return { components: { Checkbox: control, Radio: control } }
}
