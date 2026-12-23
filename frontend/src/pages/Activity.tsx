import { App, Button, Card, Empty, Flex, Switch, Table, Tag, theme, Tooltip, Typography } from 'antd'
import { useCallback, useEffect, useState } from 'react'

import addon from '../addon'
import { type ActivityItem, api, ApiError } from '../api'
import { formatTime } from '../format'
import { riskLabel, statusLabel as statusTag } from '../labels'

const { Text } = Typography

export default function Activity({ retentionDays }: { retentionDays: number }) {
  const { message, modal } = App.useApp()
  const { token } = theme.useToken()
  const [items, setItems] = useState<ActivityItem[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [changesOnly, setChangesOnly] = useState(true)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(0)

  const load = useCallback(() => {
    setLoading(true)
    api
      .activity(page, pageSize, changesOnly)
      .then(result => {
        setItems(result.items)
        setTotal(result.total)
      })
      .catch((error: Error) => message.error(error.message))
      .finally(() => setLoading(false))
  }, [page, pageSize, changesOnly, message])

  useEffect(load, [load])

  const undo = async (item: ActivityItem, force = false) => {
    setBusy(item.id)
    try {
      await api.undo(item.id, force)
      message.success('Undone')
      load()
    } catch (error) {
      if (error instanceof ApiError && error.data.conflict && !force) {
        modal.confirm({
          content: error.message.replace(' Pass force to undo anyway.', ''),
          okButtonProps: { danger: true },
          okText: 'Undo anyway',
          onOk: () => undo(item, true),
          title: 'This was edited afterwards',
          width: 480
        })
      } else {
        message.error((error as Error).message)
      }
    } finally {
      setBusy(0)
    }
  }

  const undoToday = async () => {
    setLoading(true)
    try {
      const result = await api.undoToday()
      const failed = Object.keys(result.failed).length
      if (failed) message.warning(`Undid ${result.undone.length} actions. ${failed} could not be undone.`)
      else message.success(result.undone.length ? `Undid ${result.undone.length} actions` : 'Nothing to undo today')
    } catch (error) {
      message.error((error as Error).message)
    }
    load()
  }

  // The list is newest first: when nothing on the first page is from the last 24 hours, nothing happened since
  // midnight, in any time zone. On other pages the button stays on.
  const nothingToday = page === 1 && !loading && !items.some(item => Date.now() - Date.parse(item.time) < 86_400_000)

  const confirmUndoToday = () =>
    modal.confirm({
      content: 'This undoes all changes that AI apps made since midnight, newest first. You cannot undo this action.',
      okButtonProps: { danger: true },
      okText: 'Undo all',
      onOk: undoToday,
      title: "Undo all of today's AI changes?",
      width: 480
    })

  return (
    <Card styles={{ body: { padding: 0 } }}>
      <Flex
        align="center"
        gap={16}
        justify="space-between"
        style={{ padding: `${token.padding}px ${token.paddingLG}px` }}
        wrap
      >
        <Flex align="center" gap={8}>
          <Switch
            aria-label="Changes only"
            checked={changesOnly}
            onChange={checked => {
              setPage(1)
              setChangesOnly(checked)
            }}
          />
          <Text>Changes only</Text>
          <Text type="secondary">Kept {retentionDays} days</Text>
        </Flex>
        <Flex gap={8}>
          {addon.ActivityActions && <addon.ActivityActions />}
          <Tooltip title={nothingToday ? 'AI apps changed nothing today.' : undefined}>
            <Button disabled={nothingToday} onClick={confirmUndoToday}>
              Undo all of today
            </Button>
          </Tooltip>
        </Flex>
      </Flex>
      <Table
        columns={[
          {
            dataIndex: 'time',
            render: (time: string) => (
              <Text style={{ whiteSpace: 'nowrap' }} type="secondary">
                {formatTime(time)}
              </Text>
            ),
            title: 'When',
            width: 200
          },
          {
            render: (_, item) => (
              // The risk tag always starts the second line, so it sits in the same place on every row.
              <Flex gap={4} vertical>
                <Text style={{ fontWeight: 500 }}>{item.label}</Text>
                <Flex align="flex-start" gap={8}>
                  <Tag color={riskLabel[item.risk]?.color} style={{ flex: 'none', marginInlineEnd: 0 }}>
                    {riskLabel[item.risk]?.text}
                  </Tag>
                  {item.summary && <Text type="secondary">{item.summary}</Text>}
                </Flex>
              </Flex>
            ),
            title: 'Action'
          },
          {
            render: (_, item) => (
              <>
                {item.client}
                <div>
                  <Text type="secondary">as {item.user || 'unknown user'}</Text>
                </div>
              </>
            ),
            title: 'App',
            width: 150
          },
          {
            dataIndex: 'status',
            render: (status: string, item) => (
              <Flex align="flex-start" gap={2} vertical>
                <Tag color={statusTag[status]?.color} style={{ marginInlineEnd: 0 }}>
                  {statusTag[status]?.text ?? status}
                </Tag>
                {item.undone && (
                  <Text style={{ fontSize: token.fontSizeSM }} type="secondary">
                    By {item.undone.by}, {formatTime(item.undone.time)}
                  </Text>
                )}
              </Flex>
            ),
            title: 'Result',
            width: 240
          },
          {
            align: 'right',
            render: (_, item) =>
              item.can_undo && (
                <Button loading={busy === item.id} onClick={() => undo(item)} type="text">
                  Undo
                </Button>
              ),
            width: 90
          }
        ]}
        dataSource={items}
        expandable={{
          expandedRowRender: item => (
            <Flex gap={8} vertical>
              <Text type="secondary">
                Tool: <Text code>{item.tool}</Text>
              </Text>
              <pre style={{ margin: 0, maxHeight: 240, overflow: 'auto', whiteSpace: 'pre-wrap' }}>
                {JSON.stringify(item.input, undefined, 2)}
              </pre>
            </Flex>
          )
        }}
        loading={loading}
        locale={{
          emptyText: (
            <Empty
              description="There are no actions yet. When an AI app uses a tool, the action shows here."
              image={Empty.PRESENTED_IMAGE_SIMPLE}
            />
          )
        }}
        pagination={{
          current: page,
          onChange: (nextPage, nextPageSize) => {
            setPage(nextPageSize === pageSize ? nextPage : 1)
            setPageSize(nextPageSize)
          },
          pageSize,
          showSizeChanger: true,
          style: { marginInline: token.paddingLG },
          total
        }}
        rowKey="id"
        // On a narrow screen the table scrolls sideways instead of squeezing the columns.
        scroll={{ x: 960 }}
      />
    </Card>
  )
}
