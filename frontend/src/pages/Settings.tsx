import { App, Button, Card, Flex, InputNumber, Tag, Typography } from 'antd'
import { useState } from 'react'

import addon from '../addon'
import { api, type State } from '../api'

const { Paragraph, Text } = Typography

function Limits({ run, state }: { run: (request: Promise<State>) => Promise<boolean>; state: State }) {
  const { message } = App.useApp()
  const [calls, setCalls] = useState<number>(state.settings.rate_calls)
  const [changes, setChanges] = useState<number>(state.settings.rate_changes)
  const [saving, setSaving] = useState(false)
  const dirty = calls !== state.settings.rate_calls || changes !== state.settings.rate_changes

  const save = async () => {
    setSaving(true)
    if (await run(api.saveSettings({ rate_calls: calls, rate_changes: changes }))) message.success('Limits saved')
    setSaving(false)
  }

  return (
    <Card title="Limits">
      <Paragraph type="secondary">
        This sets how many tool calls one connected app can make in one minute. The limit stops an AI app in a loop from overloading the site. The site refuses calls over the limit and records them in the activity log. 0 means no limit.
      </Paragraph>
      <Flex gap={24} wrap>
        <div>
          <Text>Tool calls a minute</Text>
          <div>
            <InputNumber aria-label="Tool calls a minute" max={10000} min={0} onChange={value => setCalls(Number(value ?? 0))} value={calls} />
          </div>
        </div>
        <div>
          <Text>Changes a minute</Text>
          <div>
            <InputNumber aria-label="Changes a minute" max={10000} min={0} onChange={value => setChanges(Number(value ?? 0))} value={changes} />
          </div>
        </div>
      </Flex>
      <Flex justify="flex-end">
        <Button disabled={!dirty} loading={saving} onClick={save} type="primary">
          Save limits
        </Button>
      </Flex>
    </Card>
  )
}

/**
 * Settings for how Nomi MCP behaves on this site.
 */
export default function SettingsPage({
  run,
  state
}: {
  run: (request: Promise<State>) => Promise<boolean>
  state: State
}) {
  return (
    <Flex gap={16} vertical>
      {addon.SettingsCards && <addon.SettingsCards run={run} state={state} />}

      <Limits run={run} state={state} />

      <Card title="Background tasks">
        <Flex align="center" gap={8} wrap>
          <Text>Daily cleanup and background jobs run with</Text>
          {state.scheduler === 'action_scheduler' ? <Tag color="success">Action Scheduler</Tag> : <Tag>WP-Cron</Tag>}
        </Flex>
        <Paragraph style={{ marginBottom: 0, marginTop: 8 }} type="secondary">
          {state.scheduler === 'action_scheduler'
            ? 'You can see the jobs in Tools → Scheduled Actions, group "nomimcp".'
            : 'WP-Cron runs only when someone visits the site. On a quiet site, jobs can start late. A plugin with Action Scheduler, for example WooCommerce, makes jobs reliable. Nomi MCP then uses it automatically.'}
        </Paragraph>
      </Card>
    </Flex>
  )
}
