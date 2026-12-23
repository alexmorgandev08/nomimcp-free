import { Alert, Button, Card, Col, Empty, Flex, List, Row, Skeleton, Tag, theme, Typography } from 'antd'
import { Plug, Undo2, Wrench, Zap } from 'lucide-react'
import { type ReactNode, useEffect, useState } from 'react'

import addon from '../addon'
import { type ActivityItem, api, type State } from '../api'
import { Icon } from '../codenomi-ui'
import { formatTime } from '../format'
import { presetLabel, riskLabel, statusLabel } from '../labels'

const { Text } = Typography

const go = (route: string) => {
  window.location.hash = route
}

type StatProps = { hint: string; icon: ReactNode; label: string; onClick?: () => void; value: number }

export function Stat({ hint, icon, label, onClick, value }: StatProps) {
  const { token } = theme.useToken()

  return (
    <Card hoverable={!!onClick} onClick={onClick} style={{ height: '100%' }}>
      <Flex align="center" gap={token.marginSM}>
        <Flex
          align="center"
          justify="center"
          style={{
            background: token.colorPrimaryBg,
            borderRadius: token.borderRadius,
            color: token.colorLink,
            flex: 'none',
            fontSize: 18,
            height: 36,
            width: 36
          }}
        >
          {icon}
        </Flex>
        <Text type="secondary">{label}</Text>
      </Flex>
      <div style={{ fontSize: token.fontSizeHeading2, fontWeight: 600, lineHeight: 1.2, marginTop: token.marginSM }}>
        {value.toLocaleString()}
      </div>
      <Text style={{ fontSize: token.fontSizeSM }} type="secondary">
        {hint}
      </Text>
    </Card>
  )
}

/** One number of the weekly summary, in its own small box. */
function Tally({ label, value }: { label: string; value: number }) {
  const { token } = theme.useToken()

  return (
    <Flex
      gap={2}
      style={{
        background: token.colorFillQuaternary,
        borderRadius: token.borderRadiusLG,
        flex: 1,
        padding: token.padding
      }}
      vertical
    >
      <div style={{ fontSize: token.fontSizeHeading3, fontWeight: 600, lineHeight: 1.3 }}>{value.toLocaleString()}</div>
      <Text type="secondary">{label}</Text>
    </Flex>
  )
}

/**
 * Start page: how many apps are connected, what AI did this week, what waits for you, and anything that needs attention.
 */
export default function Overview({ state }: { state: State }) {
  const { token } = theme.useToken()
  const [recent, setRecent] = useState<ActivityItem[]>()
  const { connections, settings, stats, tools } = state
  // Abilities of other plugins count only while "Tools from other plugins" is on: otherwise AI apps do not get them.
  const offered = tools.filter(tool => tool.source === 'nomimcp' || settings.expose_discovered)
  const activeTools = offered.filter(tool => tool.enabled).length

  useEffect(() => {
    api
      .activity(1, 8, true)
      .then(result => setRecent(result.items))
      .catch(() => setRecent([]))
  }, [])

  const notices = [
    !settings.enabled && { action: 'Open Permissions', message: 'AI access is off. Every AI app is blocked.', route: '/permissions', type: 'warning' as const },
    settings.read_mode && { action: 'Open Permissions', message: 'Read Mode is on. AI apps can read, but they cannot change anything.', route: '/permissions', type: 'info' as const },
    ...(addon.overviewNotices?.(state) ?? []),
    connections.length === 0 && { action: 'Connect an app', message: 'No AI app is connected yet.', route: '/connect', type: 'info' as const }
  ].filter(Boolean) as { action: string; message: string; route: string; type: 'info' | 'warning' }[]

  return (
    <Flex gap={token.marginLG} vertical>
      {notices.map(notice => (
        <Alert
          action={
            <Button onClick={() => go(notice.route)} size="small">
              {notice.action}
            </Button>
          }
          key={notice.message}
          title={notice.message}
          showIcon
          type={notice.type}
        />
      ))}

      <Row gutter={[token.margin, token.margin]}>
        <Col lg={6} sm={12} xs={24}>
          <Stat
            hint="AI apps with access to this site"
            icon={<Icon icon={Plug} />}
            label="Connected apps"
            onClick={() => go('/connect')}
            value={connections.length}
          />
        </Col>
        <Col lg={6} sm={12} xs={24}>
          <Stat
            hint={`Of ${offered.length.toLocaleString()} available`}
            icon={<Icon icon={Wrench} />}
            label="Active abilities"
            onClick={() => go('/abilities')}
            value={activeTools}
          />
        </Col>
        <Col lg={6} sm={12} xs={24}>
          <Stat
            hint="In the last 7 days"
            icon={<Icon icon={Zap} />}
            label="AI actions"
            onClick={() => go('/activity')}
            value={stats.actions}
          />
        </Col>
        <Col lg={6} sm={12} xs={24}>
          {addon.OverviewStat ? (
            <addon.OverviewStat go={go} state={state} />
          ) : (
            <Stat
              hint="From the last 7 days"
              icon={<Icon icon={Undo2} />}
              label="Undoable changes"
              onClick={() => go('/snapshots')}
              value={stats.undoable}
            />
          )}
        </Col>
      </Row>

      <Row gutter={[token.margin, token.margin]}>
        <Col lg={10} xs={24}>
          <Flex gap={token.margin} style={{ height: '100%' }} vertical>
            <Card
              extra={
                <Button onClick={() => go('/connect')} type="link">
                  Manage
                </Button>
              }
              style={{ flex: 1 }}
              title="Connected apps"
            >
              <List
                dataSource={connections}
                locale={{
                  emptyText: (
                    <Empty
                      description="Connect Claude, ChatGPT or another AI app."
                      image={Empty.PRESENTED_IMAGE_SIMPLE}
                    >
                      <Button onClick={() => go('/connect')} type="primary">
                        Connect an app
                      </Button>
                    </Empty>
                  )
                }}
                renderItem={connection => (
                  <List.Item extra={<Tag>{presetLabel[connection.preset] ?? connection.preset}</Tag>}>
                    <List.Item.Meta
                      description={
                        connection.last_used_at ? `Last used ${formatTime(connection.last_used_at)}` : 'Not used yet'
                      }
                      title={connection.client}
                    />
                  </List.Item>
                )}
              />
            </Card>
            <Card title="Last 7 days">
              <Flex gap={token.marginSM} wrap>
                <Tally label="Changes" value={stats.changes} />
                <Tally label="Refused" value={stats.denied} />
                <Tally label="Can undo" value={stats.undoable} />
              </Flex>
              <Text
                style={{ display: 'block', fontSize: token.fontSizeSM, marginTop: token.marginSM }}
                type="secondary"
              >
                Activity is kept {state.site.retentionDays} days.
              </Text>
            </Card>
          </Flex>
        </Col>
        <Col lg={14} xs={24}>
          <Card
            extra={
              <Button onClick={() => go('/activity')} type="link">
                All activity
              </Button>
            }
            style={{ height: '100%' }}
            title="Recent changes"
          >
            {!recent ? (
              <Skeleton active />
            ) : (
              <List
                dataSource={recent}
                locale={{
                  emptyText: (
                    <Empty description="Changes that AI apps make show here." image={Empty.PRESENTED_IMAGE_SIMPLE} />
                  )
                }}
                renderItem={item => (
                  <List.Item extra={<Text type="secondary">{formatTime(item.time)}</Text>}>
                    <List.Item.Meta
                      description={
                        <Flex gap={6} wrap>
                          <Text type="secondary">{item.client}</Text>
                          <Tag color={riskLabel[item.risk]?.color}>{riskLabel[item.risk]?.text}</Tag>
                          <Tag color={statusLabel[item.status]?.color}>
                            {statusLabel[item.status]?.text ?? item.status}
                          </Tag>
                        </Flex>
                      }
                      title={item.summary || item.label}
                    />
                  </List.Item>
                )}
              />
            )}
          </Card>
        </Col>
      </Row>
    </Flex>
  )
}
