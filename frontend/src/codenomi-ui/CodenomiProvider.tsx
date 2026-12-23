import { useMemo, useState, type ReactNode } from 'react'
import { App, ConfigProvider } from 'antd'
import { StyleProvider } from '@ant-design/cssinjs'
import { codenomiTheme, type CodenomiBrand } from './theme'
import './fonts.css'

export type CodenomiThemeMode = 'light' | 'dark'

/**
 * The colour theme chosen in the sidebar, saved in this browser.
 */
export function useCodenomiThemeMode(pluginSlug: string) {
  const key = `codenomi-${pluginSlug}-theme`
  const [mode, setModeState] = useState<CodenomiThemeMode>(() => {
    try {
      const saved = window.localStorage.getItem(key)
      return saved === 'dark' ? 'dark' : 'light'
    } catch {
      return 'light'
    }
  })
  const setMode = (next: CodenomiThemeMode) => {
    setModeState(next)
    try {
      window.localStorage.setItem(key, next)
    } catch {
      /* storage unavailable: keep the choice for this page view only */
    }
  }

  return { mode, setMode, dark: mode === 'dark' }
}

type Props = {
  pluginSlug: string
  dark?: boolean
  /** The plugin's own primary color. Leave it out for the Codenomi blue. */
  brand?: CodenomiBrand
  children: ReactNode
}

export function CodenomiProvider({ pluginSlug, dark = false, brand, children }: Props) {
  const theme = useMemo(() => codenomiTheme(dark, brand), [dark, brand])

  return (
    <StyleProvider hashPriority="high" layer>
      <ConfigProvider
        prefixCls={`codenomi-${pluginSlug}`}
        iconPrefixCls={`codenomi-${pluginSlug}-icon`}
        theme={theme}
      >
        <App>{children}</App>
      </ConfigProvider>
    </StyleProvider>
  )
}
