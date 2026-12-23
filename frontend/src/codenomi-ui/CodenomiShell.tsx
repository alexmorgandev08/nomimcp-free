import { useEffect, useState, type ReactNode } from 'react'
import { Button, Drawer, Flex, Grid, Layout, Menu, Segmented, Tooltip, Typography, theme } from 'antd'
import type { MenuProps } from 'antd'
import { Menu as MenuIcon, Moon, PanelLeftClose, PanelLeftOpen, Sun } from 'lucide-react'
import type { CodenomiThemeMode } from './CodenomiProvider'
import { Icon } from './Icon'

type MenuItem = Required<MenuProps>['items'][number]

type Props = {
  pluginSlug: string
  pluginName: string
  logo: ReactNode
  showBrand?: boolean
  menuItems: MenuItem[]
  bottomMenuItems?: MenuItem[]
  activeKey: string
  onNavigate: (key: string) => void
  title: ReactNode
  actions?: ReactNode
  dark?: boolean
  onToggleDark?: () => void
  themeMode?: CodenomiThemeMode
  onThemeModeChange?: (mode: CodenomiThemeMode) => void
  companyUrl?: string
  showCompany?: boolean
  /** Collapse the sidebar on this page (e.g. a wide editor). The user can open it until they leave the page. */
  autoCollapse?: boolean
  children: ReactNode
}

const SIDER_WIDTH = 240
const SIDER_COLLAPSED_WIDTH = 72
const HEADER_HEIGHT = 64
const WP_ADMIN_BAR = 32
const WP_ADMIN_BAR_MOBILE = 46

function readCollapsed(key: string): boolean {
  try {
    return window.localStorage.getItem(key) === '1'
  } catch {
    return false
  }
}

function writeCollapsed(key: string, value: boolean) {
  try {
    window.localStorage.setItem(key, value ? '1' : '0')
  } catch {
    /* storage unavailable: keep the state in memory only */
  }
}

export function CodenomiShell({
  pluginSlug,
  pluginName,
  logo,
  showBrand = true,
  menuItems,
  bottomMenuItems = [],
  activeKey,
  onNavigate,
  title,
  actions,
  dark = false,
  onToggleDark,
  themeMode = 'light',
  onThemeModeChange,
  companyUrl,
  showCompany = true,
  autoCollapse = false,
  children,
}: Props) {
  const { token } = theme.useToken()
  const screens = Grid.useBreakpoint()
  const isMobile = screens.md === false
  const storageKey = `codenomi-${pluginSlug}-sider-collapsed`
  // The user's own choice, saved. An autoCollapse page ignores it and starts collapsed.
  const [collapsed, setCollapsed] = useState(() => readCollapsed(storageKey))
  // The autoCollapse page on which the user opened the sidebar; it closes again on the next visit.
  const [openedOn, setOpenedOn] = useState<string | null>(null)
  const [shownKey, setShownKey] = useState(activeKey)
  if (shownKey !== activeKey) {
    // A new page: forget the sidebar opened on the previous one (state adjusted during render, no effect).
    setShownKey(activeKey)
    setOpenedOn(null)
  }
  const [drawerOpen, setDrawerOpen] = useState(false)

  useEffect(() => writeCollapsed(storageKey, collapsed), [storageKey, collapsed])

  const openHere = openedOn === activeKey
  const isCollapsed = autoCollapse ? !openHere : collapsed
  const toggleCollapsed = () => (autoCollapse ? setOpenedOn(openHere ? null : activeKey) : setCollapsed((c) => !c))
  const showLabels = isMobile || !isCollapsed
  const adminBar = isMobile ? WP_ADMIN_BAR_MOBILE : WP_ADMIN_BAR

  const navigate: MenuProps['onClick'] = ({ key }) => {
    onNavigate(key)
    setDrawerOpen(false)
  }

  const brand = (
    <Flex align="center" gap={12} style={{ height: HEADER_HEIGHT, padding: '0 20px', flexShrink: 0 }}>
      <span style={{ width: 32, height: 32, display: 'inline-flex', flexShrink: 0 }}>{logo}</span>
      {showLabels && (
        <Typography.Text strong style={{ fontSize: 16 }} ellipsis>
          {pluginName}
        </Typography.Text>
      )}
    </Flex>
  )

  const menuProps: MenuProps = {
    mode: 'inline',
    selectedKeys: [activeKey],
    onClick: navigate,
    style: { borderInlineEnd: 'none' },
    inlineCollapsed: !showLabels,
  }

  const themeOptions: { value: CodenomiThemeMode; label: string; icon: ReactNode }[] = [
    { value: 'light', label: 'Light', icon: <Icon icon={Sun} /> },
    { value: 'dark', label: 'Dark', icon: <Icon icon={Moon} /> },
  ]
  const currentTheme = themeOptions.find((option) => option.value === themeMode) ?? themeOptions[0]
  const nextTheme = themeOptions[(themeOptions.indexOf(currentTheme) + 1) % themeOptions.length]

  // Light / Dark. Only the chosen option shows its name; a collapsed sidebar gets one button that switches.
  const themeSwitch =
    onThemeModeChange &&
    (showLabels ? (
      <Segmented
        block
        size="small"
        aria-label="Colour theme"
        value={currentTheme.value}
        onChange={(value) => onThemeModeChange(value as CodenomiThemeMode)}
        options={themeOptions.map((option) => ({
          value: option.value,
          icon: option.icon,
          title: option.label,
          label: option.value === currentTheme.value ? option.label : undefined,
        }))}
      />
    ) : (
      <Tooltip title={`Theme: ${currentTheme.label}`} placement="right">
        <Button
          type="text"
          icon={currentTheme.icon}
          onClick={() => onThemeModeChange(nextTheme.value)}
          aria-label={`Switch to ${nextTheme.label.toLowerCase()} theme`}
        />
      </Tooltip>
    ))

  const footer = (
    <Flex vertical gap={8} style={{ padding: '12px 16px 16px', flexShrink: 0 }}>
      {themeSwitch}
      {!onThemeModeChange && onToggleDark && (
        <Tooltip title={dark ? 'Switch to light mode' : 'Switch to dark mode'} placement="right">
          <Button
            type="text"
            icon={<Icon icon={dark ? Sun : Moon} />}
            onClick={onToggleDark}
            aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
            block={showLabels}
          >
            {showLabels ? (dark ? 'Light mode' : 'Dark mode') : null}
          </Button>
        </Tooltip>
      )}
      {showLabels && showCompany && (
        <Typography.Text type="secondary" style={{ fontSize: 12, textAlign: 'center' }}>
          Product by{' '}
          {companyUrl ? (
            <Typography.Link href={companyUrl} target="_blank" style={{ fontSize: 12 }}>
              Codenomi
            </Typography.Link>
          ) : (
            'Codenomi'
          )}
        </Typography.Text>
      )}
    </Flex>
  )

  const siderBody = (
    <Flex vertical style={{ height: '100%' }}>
      {showBrand && brand}
      <div style={{ flex: 1, overflowY: 'auto', paddingTop: showBrand ? 0 : 12 }}>
        <Menu {...menuProps} items={menuItems} />
      </div>
      {bottomMenuItems.length > 0 && <Menu {...menuProps} items={bottomMenuItems} />}
      {footer}
    </Flex>
  )

  return (
    // Fills the window under the admin bar. Only the content area scrolls; the sidebar and header stay in place.
    <Layout style={{ height: `calc(100vh - ${adminBar}px)`, overflow: 'hidden' }}>
      {isMobile ? (
        <Drawer
          placement="left"
          open={drawerOpen}
          onClose={() => setDrawerOpen(false)}
          size={SIDER_WIDTH}
          closable={false}
          styles={{ body: { padding: 0 } }}
        >
          {siderBody}
        </Drawer>
      ) : (
        <Layout.Sider
          width={SIDER_WIDTH}
          collapsedWidth={SIDER_COLLAPSED_WIDTH}
          collapsed={isCollapsed}
          trigger={null}
          style={{
            borderInlineEnd: `1px solid ${token.colorBorderSecondary}`,
            height: '100%',
          }}
        >
          {siderBody}
        </Layout.Sider>
      )}

      <Layout style={{ minWidth: 0 }}>
        <Layout.Header
          style={{
            display: 'flex',
            alignItems: 'center',
            gap: 12,
            borderBottom: `1px solid ${token.colorBorderSecondary}`,
          }}
        >
          <Button
            type="text"
            icon={<Icon icon={isMobile ? MenuIcon : isCollapsed ? PanelLeftOpen : PanelLeftClose} />}
            onClick={() => (isMobile ? setDrawerOpen(true) : toggleCollapsed())}
            aria-label={isMobile ? 'Open menu' : isCollapsed ? 'Expand menu' : 'Collapse menu'}
          />
          <Typography.Title level={2} style={{ margin: 0, fontSize: 24, flex: 1, minWidth: 0 }} ellipsis>
            {title}
          </Typography.Title>
          {actions && (
            <Flex align="center" gap={8}>
              {actions}
            </Flex>
          )}
        </Layout.Header>

        <Layout.Content style={{ padding: 24, overflowY: 'auto', minHeight: 0 }}>
          {children}
        </Layout.Content>
      </Layout>
    </Layout>
  )
}
