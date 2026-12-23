import { Button, Card, Flex, Radio, Switch, Typography } from 'antd'

import addon from '../addon'
import { api, type State } from '../api'
import { presetDescription, presetLabel, presetOrder } from '../labels'

const { Paragraph, Text } = Typography

export default function Permissions({
  run,
  state
}: {
  run: (request: Promise<State>) => Promise<boolean>
  state: State
}) {
  const { settings } = state

  return (
    <Flex gap={16} vertical>
      <Card title="What AI apps may do">
        <Radio.Group
          onChange={event => run(api.saveSettings({ preset: event.target.value }))}
          style={{ display: 'grid', gap: 10 }}
          value={settings.preset}
        >
          {presetOrder.map(preset => (
            <Radio key={preset} value={preset}>
              <Text strong>{presetLabel[preset]}</Text>
              <div>
                <Text type="secondary">{presetDescription[preset]}</Text>
              </div>
            </Radio>
          ))}
        </Radio.Group>
        <Paragraph style={{ marginBottom: 0, marginTop: 14 }} type="secondary">
          This is the highest level for all apps. An app cannot do more than the WordPress role of its user. When you connect an app, you can give it a lower level.
        </Paragraph>
      </Card>

      {addon.PermissionsCards && <addon.PermissionsCards run={run} state={state} />}

      <Card title="Read Mode">
        <Flex align="center" gap={12}>
          <Switch
            aria-label="Read Mode"
            checked={settings.read_mode}
            onChange={checked => run(api.saveSettings({ read_mode: checked }))}
          />
          <div>
            <Text>AI apps can look, but not change anything</Text>
            <div>
              <Text type="secondary">
                Read Mode refuses all tools that change the site. The preset does not change this. The AI apps of administrators can still read the database structure, options, posts, terms, users and comments. An AI app can turn on Read Mode. Only you can turn it off here.
              </Text>
            </div>
          </div>
        </Flex>
      </Card>

      <Card title="Secrets">
        <Flex align="center" gap={12}>
          <Switch
            aria-label="Hide secrets from AI apps"
            checked={settings.redact_secrets}
            onChange={checked => run(api.saveSettings({ redact_secrets: checked }))}
          />
          <div>
            <Text>Hide secrets from AI apps</Text>
            <div>
              <Text type="secondary">
                Nomi MCP replaces passwords, password hashes, API keys, tokens and the secret keys in wp-config.php with [redacted]. This applies to all tool results and to the activity log. It finds the usual formats and field names, but not every secret that a plugin keeps.
              </Text>
            </div>
          </div>
        </Flex>
      </Card>

      <Card title="Abilities">
        <Flex align="center" gap={12} justify="space-between" wrap>
          <Text type="secondary">
            On the Abilities page, you can turn single tools on or off. You can also see why a tool is not available.
          </Text>
          <Button onClick={() => (window.location.hash = '/abilities')}>Open Abilities</Button>
        </Flex>
      </Card>
    </Flex>
  )
}
