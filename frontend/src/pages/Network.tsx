import { App, Button, Card, Empty, Flex, Switch, Table, Tag, theme, Typography } from 'antd'
import { ExternalLink } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'

import { api, type NetworkSite } from '../api'
import { Icon } from '../codenomi-ui'

const { Paragraph, Text } = Typography

/**
 * Multisite only, for network administrators: every site of the network with its AI access.
 * Each site keeps its own connections, permissions and activity. This page only turns AI access on or off.
 */
export default function Network() {
  const { message } = App.useApp()
  const { token } = theme.useToken()
  const [items, setItems] = useState<NetworkSite[]>([])
  const [total, setTotal] = useState(0)
  const [perPage, setPerPage] = useState(20)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(0)

  const load = useCallback(() => {
    setLoading(true)
    api
      .networkSites(page)
      .then(result => {
        setItems(result.items)
        setTotal(result.total)
        setPerPage(result.perPage)
      })
      .catch((error: Error) => message.error(error.message))
      .finally(() => setLoading(false))
  }, [page, message])

  useEffect(load, [load])

  const setEnabled = (site: NetworkSite, enabled: boolean) => {
    setSaving(site.id)
    api
      .saveNetworkSite(site.id, enabled)
      .then(saved => setItems(previous => previous.map(item => (item.id === saved.id ? saved : item))))
      .catch((error: Error) => message.error(error.message))
      .finally(() => setSaving(0))
  }

  return (
    <Card styles={{ body: { padding: 0 } }}>
      <Paragraph style={{ margin: 0, padding: `${token.padding}px ${token.paddingLG}px` }} type="secondary">
        Each site of the network has its own connected apps, permissions and activity. Here you turn AI access on or off
        for a site. To change other settings, open the site.
      </Paragraph>
      <Table
        columns={[
          {
            render: (_, site) => (
              <Flex gap={2} vertical>
                <Flex align="center" gap={8}>
                  <Text style={{ fontWeight: 500 }}>{site.name || site.url}</Text>
                  {site.main && <Tag style={{ marginInlineEnd: 0 }}>Main site</Tag>}
                </Flex>
                <Text type="secondary">{site.url}</Text>
              </Flex>
            ),
            title: 'Site'
          },
          {
            render: (_, site) =>
              site.active ? (
                <Switch
                  aria-label={`AI access for ${site.name || site.url}`}
                  checked={site.enabled}
                  loading={saving === site.id}
                  onChange={checked => setEnabled(site, checked)}
                />
              ) : (
                <Tag>Plugin not active</Tag>
              ),
            title: 'AI access',
            width: 170
          },
          { dataIndex: 'connections', title: 'Connected apps', width: 150 },
          { dataIndex: 'actions', title: 'AI actions, 7 days', width: 160 },
          {
            align: 'right',
            render: (_, site) =>
              site.active && (
                <Button href={site.adminUrl} icon={<Icon icon={ExternalLink} />} iconPlacement="end" type="text">
                  Open
                </Button>
              ),
            width: 110
          }
        ]}
        dataSource={items}
        loading={loading}
        locale={{ emptyText: <Empty description="This network has no sites." image={Empty.PRESENTED_IMAGE_SIMPLE} /> }}
        pagination={{
          current: page,
          hideOnSinglePage: true,
          onChange: setPage,
          pageSize: perPage,
          showSizeChanger: false,
          style: { marginInline: token.paddingLG },
          total
        }}
        rowKey="id"
        // On a narrow screen the table scrolls sideways instead of squeezing the columns.
        scroll={{ x: 860 }}
      />
    </Card>
  )
}
