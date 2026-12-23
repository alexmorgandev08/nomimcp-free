import { Badge, Button, Card, Col, Empty, Flex, Grid, Input, Row, Select, Switch, theme, Tooltip, Typography } from 'antd'
import { ArrowUp, Plus, Search } from 'lucide-react'
import { useMemo, useState } from 'react'

import { api, type Integration, type State } from '../api'
import { Icon } from '../codenomi-ui'

const { Paragraph, Text, Title } = Typography

type StatusFilter = 'all' | Integration['state']
type Sort = 'active' | 'name' | 'tools'

const stateText: Record<Integration['state'], string> = {
  active: 'Active',
  missing: 'Not installed',
  off: 'Off',
  outdated: 'Needs update'
}

const stateRank: Record<Integration['state'], number> = { active: 0, missing: 3, off: 1, outdated: 2 }

/** Categories shown in this order; any other category follows in the order it first appears. */
const categoryOrder = ['WordPress', 'Page builders', 'SEO', 'eCommerce', 'Forms', 'Custom fields', 'Themes', 'Blocks', 'Builder add-ons', 'Translation', 'Directory', 'Learning', 'CRM and booking', 'Automation', 'Development']

/** Rows of cards shown per category before "Show all". */
const PREVIEW_ROWS = 2

const adminUrl = SERVER_VARIABLES.ajaxURL.replace(/admin-ajax\.php$/, '')

/** Where to get a missing integration: theme search for themes, plugin search for the rest. */
function installUrl(item: Integration) {
  const isTheme = /theme/i.test(item.reason) || item.category === 'Themes' || item.category === 'Directory'
  const query = encodeURIComponent(item.label.replace(/\s*\(.*\)$/, ''))
  return isTheme ? `${adminUrl}theme-install.php?search=${query}` : `${adminUrl}plugin-install.php?s=${query}&tab=search&type=term`
}

const statusBadge: Record<Integration['state'], 'default' | 'success' | 'warning'> = {
  active: 'success',
  missing: 'default',
  off: 'default',
  outdated: 'warning'
}

/** The short line under the name: status, then tool count and version when they mean something. */
function statusLine(item: Integration) {
  const tools = item.tools === null ? '' : `${item.tools} ${item.tools === 1 ? 'tool' : 'tools'}`
  if (item.state === 'active') return [stateText[item.state], tools, item.version && `v${item.version}`].filter(Boolean).join(' · ')
  if (item.state === 'off') return [stateText[item.state], tools && `${tools} hidden`].filter(Boolean).join(' · ')
  return stateText[item.state]
}

function IntegrationCard({ item, onToggle }: { item: Integration; onToggle: (on: boolean) => void }) {
  const { token } = theme.useToken()
  const on = item.state === 'active'

  let action = <Switch aria-label={`Use ${item.label}`} checked={on} onChange={onToggle} size="small" />

  if (item.state === 'missing') {
    action = (
      <Tooltip title={item.reason}>
        <Button href={installUrl(item)} icon={<Icon icon={Plus} />} size="small" target="_blank">
          Install
        </Button>
      </Tooltip>
    )
  } else if (item.state === 'outdated') {
    action = (
      <Tooltip title={item.reason}>
        <Button href={`${adminUrl}update-core.php`} icon={<Icon icon={ArrowUp} />} size="small" target="_blank">
          Update
        </Button>
      </Tooltip>
    )
  }

  return (
    <Card style={{ height: '100%' }} styles={{ body: { padding: token.padding } }}>
      <Flex align="center" gap={12}>
        <Flex
          align="center"
          aria-hidden
          justify="center"
          style={{
            background: on ? token.colorPrimaryBg : token.colorFillTertiary,
            borderRadius: token.borderRadius,
            color: on ? token.colorLink : token.colorTextSecondary,
            flexShrink: 0,
            fontSize: token.fontSizeLG,
            fontWeight: 600,
            height: 40,
            width: 40
          }}
        >
          {item.label.charAt(0).toUpperCase()}
        </Flex>
        <Flex flex={1} style={{ minWidth: 0 }} vertical>
          <Text ellipsis={{ tooltip: item.label }} strong>
            {item.label}
          </Text>
          <Flex align="center" gap={6} style={{ minWidth: 0 }}>
            <Badge status={statusBadge[item.state]} />
            <Text ellipsis style={{ fontSize: token.fontSizeSM }} type="secondary">
              {statusLine(item)}
            </Text>
          </Flex>
        </Flex>
        <div style={{ flexShrink: 0 }}>{action}</div>
      </Flex>

      <Paragraph
        ellipsis={{ rows: 2, tooltip: item.description || item.reason }}
        style={{ marginBottom: 0, marginTop: token.marginSM }}
        type="secondary"
      >
        {item.description || item.reason}
      </Paragraph>
    </Card>
  )
}

export default function Integrations({
  run,
  state
}: {
  run: (request: Promise<State>) => Promise<boolean>
  state: State
}) {
  const { token } = theme.useToken()
  const screens = Grid.useBreakpoint()
  const { integrations, settings } = state
  // Two full rows: 4 cards a row on very wide screens, 3 on desktop, fewer below.
  const preview = PREVIEW_ROWS * (screens.xxl ? 4 : screens.lg ? 3 : screens.md ? 2 : 1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState<StatusFilter>('all')
  const [sort, setSort] = useState<Sort>('active')
  const [expanded, setExpanded] = useState<string[]>([])

  const toggle = (id: string, on: boolean) => {
    const disabled = new Set(settings.disabled_integrations)
    if (on) disabled.delete(id)
    else disabled.add(id)
    return run(api.saveSettings({ disabled_integrations: [...disabled] }))
  }

  const counts = useMemo(() => {
    const result: Record<StatusFilter, number> = { active: 0, all: integrations.length, missing: 0, off: 0, outdated: 0 }
    for (const item of integrations) result[item.state] += 1
    return result
  }, [integrations])

  const groups = useMemo(() => {
    const query = search.trim().toLowerCase()
    const matches = integrations.filter(
      item =>
        (status === 'all' || item.state === status) &&
        (!query || `${item.label} ${item.category} ${item.description}`.toLowerCase().includes(query))
    )

    const compare = (a: Integration, b: Integration) => {
      if (sort === 'tools') return (b.tools ?? -1) - (a.tools ?? -1) || a.label.localeCompare(b.label)
      if (sort === 'active') return stateRank[a.state] - stateRank[b.state] || a.label.localeCompare(b.label)
      return a.label.localeCompare(b.label)
    }

    const byCategory = new Map<string, Integration[]>()
    for (const item of matches) {
      const category = item.category || 'Other'
      byCategory.set(category, [...(byCategory.get(category) ?? []), item])
    }

    const rank = (category: string) => {
      const index = categoryOrder.indexOf(category)
      return index === -1 ? categoryOrder.length : index
    }

    return [...byCategory.entries()]
      .sort(([a], [b]) => rank(a) - rank(b))
      .map(([category, items]) => ({ category, items: items.sort(compare) }))
  }, [integrations, search, status, sort])

  const filtering = search.trim() !== '' || status !== 'all'

  const clear = () => {
    setSearch('')
    setStatus('all')
  }

  return (
    <Flex gap={token.marginLG} vertical>
      <Card>
        <Paragraph style={{ marginBottom: token.margin }} type="secondary">
          AI apps get the tools of an integration only when its plugin or theme is active. To hide the tools of an integration, turn it off.
        </Paragraph>
        <Flex gap={token.marginSM} wrap>
          <Input
            allowClear
            aria-label="Search integrations"
            onChange={event => setSearch(event.target.value)}
            placeholder={`Search ${counts.all} integrations`}
            prefix={<Icon icon={Search} />}
            style={{ flex: '1 1 280px' }}
            value={search}
          />
          <Select
            aria-label="Filter by status"
            onChange={setStatus}
            options={[
              { label: `Any status (${counts.all})`, value: 'all' },
              { label: `Active (${counts.active})`, value: 'active' },
              { label: `Off (${counts.off})`, value: 'off' },
              { label: `Needs update (${counts.outdated})`, value: 'outdated' },
              { label: `Not installed (${counts.missing})`, value: 'missing' }
            ]}
            style={{ width: 190 }}
            value={status}
          />
          <Select
            aria-label="Sort integrations"
            onChange={setSort}
            options={[
              { label: 'Active first', value: 'active' },
              { label: 'Name A–Z', value: 'name' },
              { label: 'Most tools', value: 'tools' }
            ]}
            style={{ width: 150 }}
            value={sort}
          />
        </Flex>
      </Card>

      {groups.length === 0 ? (
        <Card>
          <Empty description="No integration matches these filters." image={Empty.PRESENTED_IMAGE_SIMPLE}>
            <Button onClick={clear}>Clear filters</Button>
          </Empty>
        </Card>
      ) : (
        groups.map(({ category, items }) => {
          const open = filtering || expanded.includes(category)
          const shown = open ? items : items.slice(0, preview)

          return (
            <section aria-label={category} key={category}>
              <Flex align="center" justify="space-between" style={{ marginBottom: token.marginSM }}>
                <Flex align="baseline" gap={8}>
                  <Title level={5} style={{ fontSize: token.fontSizeLG, margin: 0 }}>
                    {category}
                  </Title>
                  <Text type="secondary">{items.length}</Text>
                </Flex>
                {!filtering && items.length > preview && (
                  <Button
                    onClick={() =>
                      setExpanded(current => (open ? current.filter(c => c !== category) : [...current, category]))
                    }
                    type="link"
                  >
                    {open ? 'Show less' : `Show all ${items.length}`}
                  </Button>
                )}
              </Flex>
              <Row gutter={[token.margin, token.margin]}>
                {shown.map(item => (
                  <Col key={item.id} lg={8} md={12} xs={24} xxl={6}>
                    <IntegrationCard item={item} onToggle={on => toggle(item.id, on)} />
                  </Col>
                ))}
              </Row>
            </section>
          )
        })
      )}
    </Flex>
  )
}
