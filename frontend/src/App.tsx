import { Alert, App as AntApp, ConfigProvider, Flex, Skeleton, Switch, Tag, Typography } from 'antd'
import {
  BookOpen,
  History,
  LayoutDashboard,
  MessageSquare,
  Network as NetworkIcon,
  Plug,
  Puzzle,
  Settings as SettingsIcon,
  ShieldCheck,
  Undo2,
  Wrench
} from 'lucide-react'
import { lazy, Suspense, useCallback, useEffect, useMemo, useState, useSyncExternalStore } from 'react'

import addon from './addon'
import { api, type State } from './api'
import { NOMI_BRAND, nomiTheme } from './brand'
import { CodenomiProvider, CodenomiShell, type CodenomiThemeMode, Icon, useCodenomiThemeMode } from './codenomi-ui'
import logoUrl from './resource/img/logo.svg'

const Abilities = lazy(() => import('./pages/Abilities'))
const Activity = lazy(() => import('./pages/Activity'))
const ChatPage = lazy(() => import('./pages/Chat'))
const Connect = lazy(() => import('./pages/Connect'))
const Integrations = lazy(() => import('./pages/Integrations'))
const KnowledgePage = lazy(() => import('./pages/Knowledge'))
const Network = lazy(() => import('./pages/Network'))
const Overview = lazy(() => import('./pages/Overview'))
const Permissions = lazy(() => import('./pages/Permissions'))
const SettingsPage = lazy(() => import('./pages/Settings'))
const Snapshots = lazy(() => import('./pages/Snapshots'))

const PLUGIN_SLUG = 'nomimcp'

/** Keys are the hash routes. The WordPress submenu in backend/app/src/Menu.php lists the same items in the same order. */
const menuItems = [
  { icon: <Icon icon={LayoutDashboard} />, key: '/', label: 'Overview' },
  { icon: <Icon icon={Plug} />, key: '/connect', label: 'Connect' },
  { icon: <Icon icon={MessageSquare} />, key: '/chat', label: 'Chat' },
  { icon: <Icon icon={Wrench} />, key: '/abilities', label: 'Abilities' },
  { icon: <Icon icon={Puzzle} />, key: '/integrations', label: 'Integrations' },
  { icon: <Icon icon={ShieldCheck} />, key: '/permissions', label: 'Permissions' },
  { icon: <Icon icon={History} />, key: '/activity', label: 'Activity' },
  { icon: <Icon icon={Undo2} />, key: '/snapshots', label: 'Snapshots' },
  { icon: <Icon icon={BookOpen} />, key: '/knowledge', label: 'Knowledge' }
]

/** After a divider, as the last item. */
const settingsItem = { icon: <Icon icon={SettingsIcon} />, key: '/settings', label: 'Settings' }

/** Multisite only, for network administrators; the last item before Settings. */
const networkItem = { icon: <Icon icon={NetworkIcon} />, key: '/network', label: 'Network' }
const addonPages = addon.pages ?? []
const routes = new Set([...menuItems.map(item => item.key), ...addonPages.map(page => page.key), networkItem.key, settingsItem.key])

const onHashChange = (listener: () => void) => {
  window.addEventListener('hashchange', listener)
  return () => window.removeEventListener('hashchange', listener)
}

const readRoute = () => {
  const route = window.location.hash.replace(/^#/, '')
  return routes.has(route) ? route : '/'
}

function Root({ onThemeModeChange, themeMode }: { onThemeModeChange: (mode: CodenomiThemeMode) => void; themeMode: CodenomiThemeMode }) {
  const { message } = AntApp.useApp()
  const hashRoute = useSyncExternalStore(onHashChange, readRoute)
  const [state, setState] = useState<State>()
  const [error, setError] = useState('')

  const run = useCallback(
    async (request: Promise<State>) => {
      try {
        setState(await request)
        return true
      } catch (error_) {
        message.error((error_ as Error).message)
        return false
      }
    },
    [message]
  )

  useEffect(() => {
    api
      .state()
      .then(setState)
      .catch((error_: Error) => setError(error_.message))
  }, [])

  // Network is for multisite only: elsewhere, or for a user who does not manage the network, its address shows
  // the Overview, with that title and menu item.
  const route = state && hashRoute === networkItem.key && !state.network ? '/' : hashRoute
  const enabled = state?.settings.enabled
  // An add-on's pages go after the item they name, as in the WordPress submenu.
  const withPages = menuItems.flatMap(item => [
    item,
    ...addonPages
      .filter(page => page.after === item.key)
      .map(page => ({ icon: page.icon, key: page.key, label: state && page.menuLabel ? page.menuLabel(state) : page.label }))
  ])
  const items = [
    ...withPages,
    ...(state?.network ? [networkItem] : []),
    { type: 'divider' as const },
    settingsItem
  ]

  const page = () => {
    if (error) return <Alert description={error} title="Couldn't load Nomi MCP. Reload the page to try again." showIcon type="error" />
    if (!state) return <Skeleton active />
    if (route === '/connect') return <Connect setState={setState} state={state} />
    if (route === '/abilities') return <Abilities run={run} state={state} />
    if (route === '/snapshots') return <Snapshots />
    if (route === '/settings') return <SettingsPage run={run} state={state} />
    if (route === '/permissions') return <Permissions run={run} state={state} />
    if (route === '/integrations') return <Integrations run={run} state={state} />
    if (route === '/knowledge') return <KnowledgePage />
    if (route === '/chat') return <ChatPage />
    if (route === '/network') return <Network />
    if (route === '/activity') return <Activity retentionDays={state.site.retentionDays} />
    const addonPage = addonPages.find(page => page.key === route)
    if (addonPage) return <addonPage.Page run={run} setState={update => setState(previous => (previous ? update(previous) : previous))} state={state} />
    return <Overview state={state} />
  }

  return (
    <CodenomiShell
      actions={
        state && (
          <>
            {state.settings.read_mode && <Tag color="processing">Read Mode</Tag>}
            {addon.HeaderTags && <addon.HeaderTags state={state} />}
            <Typography.Text type="secondary">AI access</Typography.Text>
            <Switch
              aria-label="AI access"
              checked={enabled}
              onChange={checked => run(api.saveSettings({ enabled: checked }))}
            />
          </>
        )
      }
      activeKey={route}
      logo={<img alt="" height={32} src={state?.brand.logo || logoUrl} style={{ objectFit: 'contain' }} width={32} />}
      menuItems={items}
      onThemeModeChange={onThemeModeChange}
      onNavigate={key => {
        window.location.hash = key
      }}
      pluginName={state?.brand.name ?? 'Nomi MCP'}
      pluginSlug={PLUGIN_SLUG}
      showCompany={!state?.brand.hideCompany}
      themeMode={themeMode}
      title={[...menuItems, ...addonPages, networkItem, settingsItem].find(item => item.key === route)?.label}
    >
      <Flex gap={16} vertical>
        {enabled === false && <Alert title="AI access is off. Every AI app is blocked." showIcon type="warning" />}
        <Suspense fallback={<Skeleton active />}>{page()}</Suspense>
      </Flex>
    </CodenomiShell>
  )
}

export default function App() {
  const colour = useCodenomiThemeMode(PLUGIN_SLUG)
  const nomiExtras = useMemo(() => nomiTheme(colour.dark), [colour.dark])

  return (
    <CodenomiProvider brand={NOMI_BRAND} dark={colour.dark} pluginSlug={PLUGIN_SLUG}>
      <ConfigProvider theme={nomiExtras}>
        <Root onThemeModeChange={colour.setMode} themeMode={colour.mode} />
      </ConfigProvider>
    </CodenomiProvider>
  )
}
