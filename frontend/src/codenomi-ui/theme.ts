import type { ThemeConfig } from 'antd'
import { theme } from 'antd'

const FONT = "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif"
/** Codenomi brand blue: logo and accents without text. */
export const BRAND_BLUE = '#048BFE'
/** Codenomi brand navy: headings and dark brand areas. */
export const BRAND_NAVY = '#17335F'
/** Darker shade of the brand blue, so white text on it stays readable (about 5:1). */
const PRIMARY = '#0070D0'
const PRIMARY_TINT = 'rgba(0, 112, 208, 0.10)'
const DARK_ACCENT = '#48A9FE'
const DARK_ACCENT_TINT = 'rgba(72, 169, 254, 0.16)'

export const codenomiTokens: ThemeConfig['token'] = {
  colorPrimary: PRIMARY,
  colorInfo: PRIMARY,
  colorLink: PRIMARY,
  colorSuccess: '#16A34A',
  colorWarning: '#D97706',
  colorError: '#DC2626',

  colorText: 'rgba(15, 23, 42, 0.88)',
  colorTextHeading: BRAND_NAVY,
  colorTextSecondary: 'rgba(15, 23, 42, 0.60)',
  colorBorder: '#E2E8F0',
  colorBorderSecondary: '#EEF2F6',
  colorBgLayout: '#F8FAFC',
  colorBgContainer: '#FFFFFF',

  fontFamily: FONT,
  fontSize: 14,
  fontSizeHeading1: 30,
  fontSizeHeading2: 24,
  fontSizeHeading3: 20,
  fontSizeHeading4: 16,
  fontWeightStrong: 600,

  controlHeightSM: 28,
  controlHeight: 36,
  controlHeightLG: 44,

  borderRadiusSM: 6,
  borderRadius: 8,
  borderRadiusLG: 12,

  padding: 16,
  paddingLG: 24,
  margin: 16,
  marginLG: 24,

  boxShadow: 'none',
  boxShadowSecondary: '0 8px 24px rgba(15, 23, 42, 0.08)',
  wireframe: false,
}

export const codenomiComponents: ThemeConfig['components'] = {
  Button: { fontWeight: 500, paddingInline: 16, paddingInlineSM: 12, paddingInlineLG: 20, primaryShadow: 'none', defaultShadow: 'none', dangerShadow: 'none' },
  Input: { paddingInline: 12 },
  Select: { optionSelectedFontWeight: 500 },
  Table: { headerBg: '#F8FAFC', headerColor: 'rgba(15, 23, 42, 0.88)', cellPaddingBlock: 12, cellPaddingInline: 16, headerBorderRadius: 12 },
  Card: { paddingLG: 24, headerFontSize: 16 },
  Switch: { trackHeight: 22, trackMinWidth: 44, handleSize: 18 },
  Modal: { titleFontSize: 18 },
  Tabs: { horizontalItemPadding: '12px 0', titleFontSize: 14 },
  Layout: { bodyBg: '#F8FAFC', siderBg: '#FFFFFF', headerBg: '#FFFFFF', headerHeight: 64, headerPadding: '0 24px' },
  Menu: { itemHeight: 40, itemBorderRadius: 8, itemMarginInline: 8, itemSelectedBg: PRIMARY_TINT, itemSelectedColor: PRIMARY, iconSize: 18 },
  Pagination: { itemSize: 32 },
}

export const codenomiLightTheme: ThemeConfig = {
  algorithm: theme.defaultAlgorithm,
  token: codenomiTokens,
  components: codenomiComponents,
}

export const codenomiDarkTheme: ThemeConfig = {
  algorithm: theme.darkAlgorithm,
  token: {
    ...codenomiTokens,
    colorLink: DARK_ACCENT,
    colorBgLayout: '#0B0F17',
    colorBgContainer: '#141A24',
    colorText: 'rgba(255, 255, 255, 0.88)',
    colorTextHeading: 'rgba(255, 255, 255, 0.88)',
    colorTextSecondary: 'rgba(255, 255, 255, 0.60)',
    colorBorder: '#273041',
    colorBorderSecondary: '#1E2633',
  },
  components: {
    ...codenomiComponents,
    Table: { ...codenomiComponents.Table, headerBg: '#1A2130', headerColor: 'rgba(255, 255, 255, 0.88)' },
    Layout: { ...codenomiComponents.Layout, bodyBg: '#0B0F17', siderBg: '#141A24', headerBg: '#141A24' },
    Menu: { ...codenomiComponents.Menu, itemSelectedBg: DARK_ACCENT_TINT, itemSelectedColor: DARK_ACCENT },
    Tabs: { ...codenomiComponents.Tabs, itemSelectedColor: DARK_ACCENT, inkBarColor: DARK_ACCENT },
  },
}

/** A plugin's own primary color (optional). Everything else in the theme stays shared. */
export type CodenomiBrand = {
  /** Buttons, links and selected states. White text on it must have a contrast of at least 4.5:1. */
  primary: string
  /** A lighter shade for links and selected items in dark mode (at least 4.5:1 on the dark surface). */
  darkAccent: string
}

function tint(hex: string, alpha: number): string {
  const value = Number.parseInt(hex.slice(1), 16)
  return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`
}

/** The color mixed with white: weight 0.1 gives a tint that is 10% color. */
function mixWithWhite(hex: string, weight: number): string {
  const value = Number.parseInt(hex.slice(1), 16)
  const channel = (shift: number) => Math.round(255 - weight * (255 - ((value >> shift) & 255)))
  return `#${[16, 8, 0].map((shift) => channel(shift).toString(16).padStart(2, '0')).join('')}`
}

/**
 * Light-mode tints of a plugin's own primary, for info alerts, selected options and tinted badges.
 * Ant Design derives them from the primary itself, and for a dark primary they come out grey.
 * Dark mode keeps Ant Design's own tints.
 */
function lightTints(primary: string) {
  const background = mixWithWhite(primary, 0.1)
  const border = mixWithWhite(primary, 0.3)
  return {
    colorPrimaryBg: background,
    colorPrimaryBgHover: mixWithWhite(primary, 0.16),
    colorPrimaryBorder: border,
    colorPrimaryBorderHover: mixWithWhite(primary, 0.45),
    colorInfoBg: background,
    colorInfoBorder: border,
  }
}

/** The Codenomi theme, with the plugin's own primary color when it has one. */
export function codenomiTheme(dark: boolean, brand?: CodenomiBrand): ThemeConfig {
  const base = dark ? codenomiDarkTheme : codenomiLightTheme
  if (!brand) return base

  const accent = dark ? brand.darkAccent : brand.primary
  const selected = { itemSelectedBg: tint(accent, dark ? 0.16 : 0.1), itemSelectedColor: accent }

  return {
    ...base,
    token: {
      ...base.token,
      colorPrimary: brand.primary,
      colorInfo: brand.primary,
      colorLink: accent,
      ...(dark ? {} : lightTints(brand.primary)),
    },
    components: {
      ...base.components,
      Menu: { ...base.components?.Menu, ...selected },
      ...(dark ? { Tabs: { ...base.components?.Tabs, itemSelectedColor: accent, inkBarColor: accent } } : {}),
    },
  }
}
