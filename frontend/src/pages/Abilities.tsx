import { Button, Card, Collapse, Empty, Flex, Input, Select, Switch, Tag, theme, Tooltip, Typography } from 'antd'
import { Search } from 'lucide-react'
import { useMemo, useState } from 'react'

import addon from '../addon'
import { api, type State, type Tool } from '../api'
import { Icon } from '../codenomi-ui'
import { riskLabel } from '../labels'

const { Paragraph, Text } = Typography

type Filter = 'all' | 'available' | 'off' | 'blocked'

/**
 * Every tool AI apps can be given, grouped, with a switch each. A tool is available only when it is switched on,
 * allowed by the preset, and not blocked by Read Mode.
 */
export default function Abilities({
  run,
  state
}: {
  run: (request: Promise<State>) => Promise<boolean>
  state: State
}) {
  const { token } = theme.useToken()
  const { presetRisks, settings, tools } = state
  const [search, setSearch] = useState('')
  const [risk, setRisk] = useState('all')
  const [filter, setFilter] = useState<Filter>('all')

  // Abilities of other plugins reach AI apps only while "Tools from other plugins" is on.
  const otherPluginOff = (tool: Tool) => tool.source !== 'nomimcp' && !settings.expose_discovered

  const allowed = (tool: Tool) => {
    if (otherPluginOff(tool)) return false
    const fromAddon = addon.toolAvailability?.(tool, state)
    if (fromAddon) return fromAddon.allowed
    if (settings.read_mode && tool.risk !== 'read') return false
    return presetRisks[settings.preset].includes(tool.risk)
  }

  const why = (tool: Tool) => {
    if (otherPluginOff(tool)) return 'Tools from other plugins are off'
    const fromAddon = addon.toolAvailability?.(tool, state)
    if (fromAddon) return fromAddon.why
    if (settings.read_mode && tool.risk !== 'read') return 'Blocked by Read Mode'
    return 'Not in this preset'
  }

  const toggleTool = (name: string, enabled: boolean) => {
    const disabled = new Set(settings.disabled_tools)
    if (enabled) disabled.delete(name)
    else disabled.add(name)
    return run(api.saveSettings({ disabled_tools: [...disabled] }))
  }

  const groups = useMemo(() => {
    const query = search.trim().toLowerCase()
    const map = new Map<string, Tool[]>()

    for (const tool of tools) {
      if (query && !`${tool.name} ${tool.label} ${tool.description} ${tool.group}`.toLowerCase().includes(query)) continue
      if (risk !== 'all' && tool.risk !== risk) continue
      if (filter === 'available' && !(tool.enabled && allowed(tool))) continue
      if (filter === 'off' && tool.enabled) continue
      if (filter === 'blocked' && (allowed(tool) || !tool.enabled)) continue
      map.set(tool.group, [...(map.get(tool.group) ?? []), tool])
    }

    return [...map.entries()]
    // allowed() only reads state, which tools and settings already cover.
  }, [tools, search, risk, filter, settings]) // eslint-disable-line react-hooks/exhaustive-deps

  const available = tools.filter(tool => tool.enabled && allowed(tool)).length
  const filtering = search.trim() !== '' || risk !== 'all' || filter !== 'all'

  return (
    <Flex gap={token.marginLG} vertical>
      <Card>
        <Paragraph type="secondary">
          {available} of {tools.length} abilities are available to AI apps now. To hide an ability from all apps, turn it
          off. The preset on the Permissions page also limits what apps can do.
        </Paragraph>
        <Flex gap={token.marginSM} wrap>
          <Input
            allowClear
            aria-label="Search abilities"
            onChange={event => setSearch(event.target.value)}
            placeholder="Search abilities"
            prefix={<Icon icon={Search} />}
            style={{ flex: '1 1 280px' }}
            value={search}
          />
          <Select
            aria-label="Filter by risk"
            onChange={setRisk}
            options={[{ label: 'Any risk', value: 'all' }, ...Object.entries(riskLabel).map(([value, label]) => ({ label: label.text, value }))]}
            style={{ width: 170 }}
            value={risk}
          />
          <Select
            aria-label="Filter by state"
            onChange={setFilter}
            options={[
              { label: 'All abilities', value: 'all' },
              { label: 'Available now', value: 'available' },
              { label: 'Switched off', value: 'off' },
              { label: 'Blocked by settings', value: 'blocked' }
            ]}
            style={{ width: 190 }}
            value={filter}
          />
          <Flex align="center" gap={8}>
            <Switch
              aria-label="Include tools from other plugins"
              checked={settings.expose_discovered}
              onChange={checked => run(api.saveSettings({ expose_discovered: checked }))}
              size="small"
            />
            <Text type="secondary">Tools from other plugins</Text>
          </Flex>
        </Flex>
      </Card>

      <Card styles={{ body: { padding: groups.length ? 0 : undefined } }}>
        {groups.length === 0 ? (
          <Empty description="No ability matches these filters." image={Empty.PRESENTED_IMAGE_SIMPLE}>
            <Button
              onClick={() => {
                setSearch('')
                setRisk('all')
                setFilter('all')
              }}
            >
              Clear filters
            </Button>
          </Empty>
        ) : (
          <Collapse
            activeKey={filtering ? groups.map(([group]) => group) : undefined}
            defaultActiveKey={groups.slice(0, 1).map(([group]) => group)}
            ghost
            items={groups.map(([group, groupTools]) => ({
              children: groupTools.map(tool => {
                const ok = allowed(tool)
                return (
                  <Flex align="center" gap={12} justify="space-between" key={tool.name} style={{ padding: '8px 0' }}>
                    <div style={{ minWidth: 0, opacity: ok ? 1 : 0.6 }}>
                      <Flex align="center" gap={6} wrap>
                        <Text strong>{tool.label}</Text>
                        <Text code>{tool.name}</Text>
                        <Tag color={riskLabel[tool.risk]?.color}>{riskLabel[tool.risk]?.text}</Tag>
                        {!ok && <Tag>{why(tool)}</Tag>}
                        {tool.note && <Tag color="warning">{tool.note}</Tag>}
                        {tool.source !== 'nomimcp' && <Tag>From {tool.source}</Tag>}
                      </Flex>
                      <Text type="secondary">{tool.description}</Text>
                    </div>
                    {/* A blocked ability keeps its switch: it is the admin's own choice, used once settings allow the tool. */}
                    <Tooltip title={ok ? undefined : `${why(tool)}. The switch keeps your choice for when it is allowed.`}>
                      <Switch
                        aria-label={`Allow ${tool.name}`}
                        checked={tool.enabled}
                        onChange={checked => toggleTool(tool.name, checked)}
                        style={{ flex: 'none', opacity: ok ? 1 : 0.6 }}
                      />
                    </Tooltip>
                  </Flex>
                )
              }),
              extra: (
                <Text type="secondary">
                  {groupTools.filter(tool => tool.enabled && allowed(tool)).length} of {groupTools.length} available
                </Text>
              ),
              key: group,
              label: <Text strong>{group}</Text>
            }))}
          />
        )}
      </Card>
    </Flex>
  )
}
