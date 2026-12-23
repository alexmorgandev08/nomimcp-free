import {
  Alert,
  App,
  Button,
  Card,
  Col,
  Drawer,
  Empty,
  Flex,
  Input,
  List,
  Radio,
  Row,
  Segmented,
  Table,
  Tag,
  theme,
  Typography
} from 'antd'
import { CircleAlert, CircleCheck, CircleX, ExternalLink, Globe, Plug, SquareTerminal } from 'lucide-react'
import { type Dispatch, type ReactNode, type SetStateAction, useEffect, useState } from 'react'

import { api, type Check, type Connection, type Preset, type State } from '../api'
import { Icon } from '../codenomi-ui'
import {
  CHATGPT_CONNECTORS,
  claudeAiLink,
  CONFIG_FILE,
  DESKTOP_APPS,
  type DesktopApp,
  desktopConfig,
  editorConfig
} from '../desktopConfig'
import { formatTime } from '../format'
import { presetDescription, presetLabel, presetOrder } from '../labels'

const { Paragraph, Text } = Typography

const STATUS_ICON_SIZE = 18

interface Client {
  /** One-click button: opens the app with this site filled in, or its "add connector" screen. */
  action?: { href: string; label: string; note: string }
  icon: ReactNode
  key: string
  label: string
  /** One line for the app's card. */
  summary: string
  note?: string
  steps: ReactNode[]
}

/** Every client signs in through this site's OAuth page, so nobody copies a password or key. */
function signInClients(url: string, siteName: string): Client[] {
  const web = <Icon icon={Globe} />
  const internet = 'Your site must be available on the internet through HTTPS.'

  return [
    {
      action: {
        href: claudeAiLink(siteName, url),
        label: 'Connect to Claude',
        note: 'Claude opens with the name and URL already filled in. Click Add. When this site asks you to sign in, approve access.'
      },
      icon: web,
      key: 'claude-ai',
      summary: 'Opens Claude with this site already filled in.',
      label: 'Claude.ai',
      note: `${internet} Connectors that you add on claude.ai also work in the Claude desktop and mobile apps.`,
      steps: [
        'Open claude.ai → Customize → Connectors → Add custom connector.',
        'Paste the server URL below and add it.',
        'Claude opens a sign-in page on this site. Log in as an administrator and approve access.'
      ]
    },
    {
      action: {
        href: CHATGPT_CONNECTORS,
        label: 'Open ChatGPT connectors',
        note: 'ChatGPT opens its "add connector" screen. Paste the server URL there.'
      },
      icon: web,
      key: 'chatgpt',
      summary: 'Opens the screen where ChatGPT adds a connector.',
      label: 'ChatGPT',
      note: `${internet} Business, Enterprise and Edu workspaces can add their own servers. On the Pro plan, custom servers can only read.`,
      steps: [
        'In ChatGPT open Plugins → + → Add custom MCP server.',
        'Type a name. Paste the server URL below. Select OAuth.',
        'Approve access on the sign-in page of this site.'
      ]
    },
    ...(['Cursor', 'VS Code', 'Gemini CLI'] as const).map(app => ({
      icon: <Icon icon={SquareTerminal} />,
      key: app,
      label: app,
      note: 'For a site that is not on HTTPS, for example a local site, use an Application password instead.',
      steps: [
        <>
          Open this file. If it does not exist, create it: <Text code>{CONFIG_FILE[app]}</Text>
        </>,
        <>
          Add this site to the file:
          <div style={{ margin: '8px 0' }}>
            <CodeBlock code={editorConfig(app, url)} />
          </div>
        </>,
        `${app} opens a sign-in page on this site. Log in as an administrator and approve access.`
      ],
      summary: `Add this site to the MCP settings file of ${app}.`
    })),
    {
      icon: <Icon icon={Plug} />,
      key: 'other',
      summary: 'Any app that connects to remote MCP servers.',
      label: 'Other',
      note: 'For an app that cannot sign in with OAuth, use an Application password instead.',
      steps: [
        'In your app, add a remote MCP server. Some apps call it an HTTP or streamable HTTP server.',
        'Paste the server URL below.',
        'When the app asks, approve access on the sign-in page of this site.'
      ]
    }
  ]
}

function CodeBlock({ code }: { code: string }) {
  const { token } = theme.useToken()

  return (
    <div
      style={{
        background: token.colorFillTertiary,
        borderRadius: token.borderRadius,
        padding: `${token.paddingXS}px ${token.paddingXL}px ${token.paddingXS}px ${token.paddingSM}px`,
        position: 'relative'
      }}
    >
      <pre
        style={{
          fontFamily: token.fontFamilyCode,
          fontSize: token.fontSizeSM,
          margin: 0,
          whiteSpace: 'pre-wrap',
          wordBreak: 'break-all'
        }}
      >
        {code}
      </pre>
      <Text
        copyable={{ text: code }}
        style={{
          position: 'absolute',
          right: token.paddingSM,
          top: token.paddingXS
        }}
      />
    </div>
  )
}

function ServerUrl({ url }: { url: string }) {
  return (
    <div>
      <div>
        <Text strong>Server URL</Text>
      </div>
      <Input
        aria-label="Server URL"
        readOnly
        style={{ marginTop: 6, maxWidth: 640 }}
        suffix={<Text copyable={{ text: url }} />}
        value={url}
      />
    </div>
  )
}

function AppCard({ client, onSetUp }: { client: Client; onSetUp: () => void }) {
  const { token } = theme.useToken()
  const how = client.action ? 'One click' : client.key in CONFIG_FILE ? 'Settings file' : 'Server URL'

  return (
    <Card
      style={{ height: '100%' }}
      styles={{ body: { display: 'flex', flexDirection: 'column', height: '100%', padding: token.padding } }}
    >
      <Flex align="center" gap={12}>
        <Flex
          align="center"
          aria-hidden
          justify="center"
          style={{
            background: token.colorFillTertiary,
            borderRadius: token.borderRadius,
            color: token.colorTextSecondary,
            flexShrink: 0,
            fontSize: token.fontSizeHeading4,
            height: 40,
            width: 40
          }}
        >
          {client.icon}
        </Flex>
        <Flex style={{ minWidth: 0 }} vertical>
          <Text ellipsis strong>
            {client.label}
          </Text>
          <Text style={{ fontSize: token.fontSizeSM }} type="secondary">
            {how}
          </Text>
        </Flex>
      </Flex>
      <Paragraph style={{ flex: 1, margin: `${token.marginSM}px 0` }} type="secondary">
        {client.summary}
      </Paragraph>
      <Flex gap={8} justify="flex-end">
        {client.action ? (
          <>
            <Button onClick={onSetUp} type="text">
              Steps
            </Button>
            <Button href={client.action.href} icon={<Icon icon={ExternalLink} />} iconPlacement="end" target="_blank">
              Connect
            </Button>
          </>
        ) : (
          <Button onClick={onSetUp}>Set up</Button>
        )}
      </Flex>
    </Card>
  )
}

function ClientSetup({ client, url }: { client: Client; url: string }) {
  const { token } = theme.useToken()

  return (
    <Flex gap={token.margin} vertical>
      {client.action && <Text type="secondary">{client.action.note}</Text>}
      <div>
        <Text strong>{client.action ? 'Or set it up by hand' : 'Steps'}</Text>
        <ol style={{ margin: `${token.marginXS}px 0 0`, paddingInlineStart: 20 }}>
          {client.steps.map((step, index) => (
            <li key={index} style={{ marginBottom: 4 }}>
              {step}
            </li>
          ))}
        </ol>
      </div>
      <ServerUrl url={url} />
      {client.note && <Text type="secondary">{client.note}</Text>}
    </Flex>
  )
}

export default function Connect({
  setState,
  state
}: {
  setState: Dispatch<SetStateAction<State | undefined>>
  state: State
}) {
  const { message, modal } = App.useApp()
  const { token } = theme.useToken()
  const { site } = state
  const [checks, setChecks] = useState<Check[]>()
  const [checking, setChecking] = useState(false)
  const [fixing, setFixing] = useState('')
  const [password, setPassword] = useState('')
  const [creating, setCreating] = useState(false)
  const [desktopApp, setDesktopApp] = useState<DesktopApp>('Claude Desktop')
  const [preset, setPreset] = useState<Preset>(state.settings.preset)
  const [openClient, setOpenClient] = useState('')
  const presets = presetOrder.slice(0, presetOrder.indexOf(state.settings.preset) + 1)

  const statusIcon = {
    fail: <Icon icon={CircleX} style={{ color: token.colorError, fontSize: STATUS_ICON_SIZE }} />,
    pass: <Icon icon={CircleCheck} style={{ color: token.colorSuccess, fontSize: STATUS_ICON_SIZE }} />,
    warn: <Icon icon={CircleAlert} style={{ color: token.colorWarning, fontSize: STATUS_ICON_SIZE }} />
  }

  const runChecks = () => {
    setChecking(true)
    api
      .diagnostics()
      .then(result => setChecks(result.checks))
      .catch((error: Error) => message.error(error.message))
      .finally(() => setChecking(false))
  }

  useEffect(runChecks, []) // eslint-disable-line react-hooks/exhaustive-deps

  const applyFix = (check: Check) => {
    setFixing(check.id)
    api
      .fix(check.id)
      .then(result => {
        setChecks(result.checks)
        if (result.fixed) message.success(`Fixed: ${check.label}`)
        else message.warning("The fix didn't solve it on this server. Follow the steps under the check instead.")
      })
      .catch((error: Error) => message.error(error.message))
      .finally(() => setFixing(''))
  }

  const confirmFix = (check: Check) => {
    if (check.id !== 'permalinks') {
      applyFix(check)
      return
    }

    modal.confirm({
      content:
        'The addresses of posts and pages change to the "Post name" format, for example /hello-world/. WordPress sends most old addresses to the new ones. Links on other sites can stop working.',
      okText: 'Change permalinks',
      onOk: () => applyFix(check),
      title: 'Change permalinks to "Post name"?',
      width: 480
    })
  }

  const createPassword = () => {
    setCreating(true)
    api
      .createAppPassword(preset, desktopApp)
      .then(result => {
        setPassword(result.password)
        setState(previous => previous && { ...previous, connections: result.connections })
      })
      .catch((error: Error) => message.error(error.message))
      .finally(() => setCreating(false))
  }

  const confirmDisconnect = (row: Connection) =>
    modal.confirm({
      content: `${row.client} loses access to this site right away. This cannot be undone. To use the app again, connect it again.`,
      okButtonProps: { danger: true },
      okText: 'Disconnect',
      onOk: () =>
        api
          .disconnect(row.grant_id)
          .then(result => setState(previous => previous && { ...previous, ...result }))
          .catch((error: Error) => message.error(error.message)),
      title: `Disconnect ${row.client}?`,
      width: 480
    })

  const problems = checks?.filter(check => check.status === 'fail').length ?? 0
  const warnings = checks?.filter(check => check.status === 'warn').length ?? 0
  const clients = signInClients(site.mcpUrl, site.name || 'WordPress')
  const openedClient = clients.find(client => client.key === openClient)

  return (
    <Flex gap={16} vertical>
      <Card title="Connect an AI app">
        <Paragraph type="secondary">
          Select your app. The app opens a sign-in page on this site, and you approve access one time. Then the app has the permissions of the administrator who approved it. You do not copy a password or a key.
        </Paragraph>
        <ServerUrl url={site.mcpUrl} />
        <Row gutter={[token.margin, token.margin]} style={{ marginTop: token.marginLG }}>
          {clients.map(client => (
            <Col key={client.key} lg={8} md={12} xs={24}>
              <AppCard client={client} onSetUp={() => setOpenClient(client.key)} />
            </Col>
          ))}
        </Row>
      </Card>

      <Drawer
        footer={
          openedClient && (
            <Flex gap={8} justify="flex-end">
              <Button onClick={() => setOpenClient('')}>Close</Button>
              {openedClient.action && (
                <Button
                  href={openedClient.action.href}
                  icon={<Icon icon={ExternalLink} />}
                  iconPlacement="end"
                  target="_blank"
                  type="primary"
                >
                  {openedClient.action.label}
                </Button>
              )}
            </Flex>
          )
        }
        onClose={() => setOpenClient('')}
        open={!!openedClient}
        title={openedClient && `Connect ${openedClient.label}`}
        size={560}
      >
        {openedClient && <ClientSetup client={openedClient} url={site.mcpUrl} />}
      </Drawer>

      <Card title="Apps that use a password">
        <Paragraph type="secondary">
          Use this for apps and platforms that cannot sign in with OAuth. The app gets its own password for your account. You can disconnect it at any time in Connected apps. Deactivating Nomi MCP revokes these passwords.
        </Paragraph>
        {!site.appPasswords && (
          <Alert
            title="Application Passwords are off on this site. These apps cannot connect until you turn them on."
            showIcon
            style={{ marginBottom: 12 }}
            type="warning"
          />
        )}
        <Segmented
          onChange={value => setDesktopApp(value)}
          options={[...DESKTOP_APPS]}
          value={desktopApp}
        />
        {password ? (
          <>
            <div style={{ margin: '12px 0 8px' }}>
              <CodeBlock code={desktopConfig(desktopApp, site.mcpUrl, site.userLogin, password)} />
            </div>
            <Text type="secondary">
              {desktopApp === 'Claude Code'
                ? 'Run this command in a terminal.'
                : desktopApp === 'Other app'
                  ? 'In your app, add a remote MCP server (HTTP) with this URL. Send this header with each request.'
                  : CONFIG_FILE[desktopApp]
                    ? `Add this to ${CONFIG_FILE[desktopApp]}.`
                    : `Add this to the MCP settings file of ${desktopApp}.`}{' '}
              You see the password only one time. You can disconnect it at any time in Connected apps.
            </Text>
            <div style={{ marginTop: token.margin }}>
              <Button onClick={() => setPassword('')}>Create another</Button>
            </div>
          </>
        ) : (
          <>
            <Paragraph style={{ marginTop: token.margin }}>
              {desktopApp === 'Other app' ? 'The app' : desktopApp} signs in as <Text strong>{site.userLogin}</Text> with its own Application Password. What may
              it do?
            </Paragraph>
            <Radio.Group
              onChange={event => setPreset(event.target.value)}
              style={{
                display: 'grid',
                gap: token.marginXS,
                marginBottom: token.margin
              }}
              value={preset}
            >
              {presets.map(value => (
                <Radio key={value} value={value}>
                  {presetLabel[value]} <Text type="secondary">— {presetDescription[value]}</Text>
                </Radio>
              ))}
            </Radio.Group>
            <Button disabled={!site.appPasswords} loading={creating} onClick={createPassword} type="primary">
              Create password and show configuration
            </Button>
          </>
        )}
      </Card>

      <Card
        extra={
          <Button loading={checking} onClick={runChecks}>
            Check again
          </Button>
        }
        title={
          checks
            ? problems
              ? `Connection check: ${problems} problem${problems > 1 ? 's' : ''} to fix`
              : warnings
                ? `Connection check: ready, ${warnings} warning${warnings > 1 ? 's' : ''}`
                : 'Connection check: ready'
            : 'Connection check'
        }
      >
        <List
          dataSource={checks}
          loading={!checks}
          renderItem={check => (
            <List.Item
              actions={
                check.fixable
                  ? [
                      <Button key="fix" loading={fixing === check.id} onClick={() => confirmFix(check)}>
                        Fix it
                      </Button>
                    ]
                  : undefined
              }
            >
              <List.Item.Meta
                avatar={statusIcon[check.status]}
                description={
                  (check.detail || check.fix) && (
                    <>
                      {check.detail}
                      {check.fix && (
                        <div>
                          <Text strong>How to fix: </Text>
                          {check.fix}
                        </div>
                      )}
                    </>
                  )
                }
                title={check.label}
              />
            </List.Item>
          )}
          size="small"
        />
      </Card>

      <Card styles={{ body: { padding: 0 } }} title="Connected apps">
        <Table
          columns={[
            {
              dataIndex: 'client',
              render: (client: string, row) => (
                <>
                  {client}
                  <div>
                    <Text type="secondary">
                      {row.type === 'oauth' ? 'Signed in with OAuth' : 'Application Password'}
                    </Text>
                  </div>
                </>
              ),
              title: 'App'
            },
            { dataIndex: 'user', title: 'Acts as' },
            {
              dataIndex: 'preset',
              render: (preset: Preset) => <Tag>{presetLabel[preset] ?? preset}</Tag>,
              title: 'May do'
            },
            {
              dataIndex: 'last_used_at',
              render: (time: null | string) => (time ? formatTime(time) : 'Not used yet'),
              title: 'Last used'
            },
            {
              align: 'right',
              render: (_, row) => (
                <Button danger onClick={() => confirmDisconnect(row)} type="text">
                  Disconnect
                </Button>
              )
            }
          ]}
          dataSource={state.connections}
          locale={{
            emptyText: (
              <Empty
                description="Connect your first AI app with the steps above."
                image={Empty.PRESENTED_IMAGE_SIMPLE}
              />
            )
          }}
          pagination={false}
          rowKey="grant_id"
        />
      </Card>
    </Flex>
  )
}
