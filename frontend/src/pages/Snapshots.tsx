import { App, Button, Card, Empty, Flex, Switch, Table, Tag, theme, Typography } from 'antd'
import { useCallback, useEffect, useState } from 'react'

import { api, ApiError, type SnapshotItem } from '../api'
import { formatTime } from '../format'

const { Paragraph, Text } = Typography

/**
 * What can still be undone: every AI change that saved the previous state, and exactly what undo would put back.
 */
export default function Snapshots() {
  const { message, modal } = App.useApp()
  const { token } = theme.useToken()
  const [items, setItems] = useState<SnapshotItem[]>([])
  const [total, setTotal] = useState(0)
  const [retention, setRetention] = useState(0)
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(20)
  const [showUndone, setShowUndone] = useState(false)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(0)

  const load = useCallback(() => {
    setLoading(true)
    api
      .snapshots(page, perPage, showUndone)
      .then(result => {
        setItems(result.items)
        setTotal(result.total)
        setRetention(result.retentionDays)
      })
      .catch((error: Error) => message.error(error.message))
      .finally(() => setLoading(false))
  }, [page, perPage, showUndone, message])

  useEffect(load, [load])

  const undo = async (item: SnapshotItem, force = false) => {
    setBusy(item.id)
    try {
      await api.undo(item.id, force)
      message.success('Undone')
      load()
    } catch (error) {
      // Someone changed the same thing afterwards: ask before overwriting their work.
      if (error instanceof ApiError && error.data?.conflict) {
        modal.confirm({
          content: error.message,
          okButtonProps: { danger: true },
          okText: 'Undo anyway',
          onOk: () => undo(item, true),
          title: 'This was changed again later',
          width: 480
        })
      } else {
        message.error((error as Error).message)
      }
    } finally {
      setBusy(0)
    }
  }

  return (
    <Card
      extra={
        <Flex align="center" gap={8}>
          <Text type="secondary">Show undone</Text>
          <Switch aria-label="Show undone" checked={showUndone} onChange={value => (setShowUndone(value), setPage(1))} size="small" />
        </Flex>
      }
      styles={{ body: { padding: 0 } }}
      title="Snapshots"
    >
      <Paragraph style={{ margin: 0, padding: `${token.padding}px ${token.paddingLG}px` }} type="secondary">
        Before an AI app changes something, Nomi MCP saves the previous version. This list shows the changes that you can
        still undo, and what undo puts back. Nomi MCP keeps snapshots for {retention || '…'} days. You cannot undo sent
        emails, payments or other actions outside this site.
      </Paragraph>
      <Table
        columns={[
          {
            dataIndex: 'time',
            render: (time: string) => <Text type="secondary">{formatTime(time)}</Text>,
            title: 'When',
            width: 180
          },
          {
            render: (_, item) => (
              <>
                <Text strong>{item.summary || item.tool}</Text>{' '}
                {item.undone && <Tag>Undone</Tag>}
                <div>
                  <Text type="secondary">
                    {item.client} as {item.user}
                  </Text>
                </div>
              </>
            ),
            title: 'Change'
          },
          {
            dataIndex: 'objects',
            render: (objects: string[]) => (
              <Flex gap={4} wrap>
                {objects.slice(0, 6).map(object => (
                  <Tag key={object}>{object}</Tag>
                ))}
                {objects.length > 6 && <Text type="secondary">and {objects.length - 6} more</Text>}
              </Flex>
            ),
            title: 'Undo puts back'
          },
          {
            align: 'right',
            render: (_, item) =>
              !item.undone && (
                <Button loading={busy === item.id} onClick={() => undo(item)}>
                  Undo
                </Button>
              ),
            width: 110
          }
        ]}
        dataSource={items}
        loading={loading}
        locale={{ emptyText: <Empty description="Nothing to undo. Changes AI apps make appear here." image={Empty.PRESENTED_IMAGE_SIMPLE} /> }}
        pagination={{
          current: page,
          onChange: (next, size) => {
            setPage(next)
            setPerPage(size)
          },
          pageSize: perPage,
          showSizeChanger: true,
          total
        }}
        rowKey="id"
        // On a narrow screen the table scrolls sideways instead of squeezing the columns.
        scroll={{ x: 760 }}
      />
    </Card>
  )
}
