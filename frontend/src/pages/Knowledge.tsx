import {
  Alert,
  App,
  Button,
  Card,
  ColorPicker,
  Drawer,
  Empty,
  Flex,
  Form,
  Input,
  Select,
  Skeleton,
  Switch,
  Table,
  Tabs,
  Tag,
  theme,
  Typography
} from 'antd'
import { Plus, Upload } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'

import { api, type Design, type DesignOwnerChoice, type Knowledge, type Skill, type State } from '../api'
import { Icon } from '../codenomi-ui'

const { Paragraph, Text } = Typography

type Run = (request: Promise<Knowledge>, done?: string) => Promise<boolean>

function Instructions({ data, run }: { data: Knowledge; run: Run }) {
  const [text, setText] = useState(data.instructions)

  return (
    <Card title="Instructions for AI apps">
      <Paragraph type="secondary">
        Each AI app reads these instructions at the start of a conversation. Describe the site and its audience. Give the tone of voice. Tell what an assistant must always do or must never do.
      </Paragraph>
      <Input.TextArea
        aria-label="Instructions for AI apps"
        autoSize={{ maxRows: 24, minRows: 8 }}
        onChange={event => setText(event.target.value)}
        placeholder="Example: This is the site of a family bakery in Lyon. Write in a warm, plain tone. Prices are always in euros. Never publish without asking."
        value={text}
      />
      <Flex justify="end" style={{ marginTop: 16 }}>
        <Button
          disabled={text === data.instructions}
          onClick={() => run(api.knowledgePost('instructions', { text }), 'Instructions saved')}
          type="primary"
        >
          Save changes
        </Button>
      </Flex>
    </Card>
  )
}

/** Read a skill file: front matter (name, title, description) and the Markdown below it. */
function parseSkillFile(text: string, fileName: string): Pick<Skill, 'content' | 'description' | 'name' | 'title'> {
  const match = /^---\s*\n([\s\S]*?)\n---\s*\n?([\s\S]*)$/.exec(text)
  const head: Record<string, string> = {}

  for (const line of match ? match[1].split('\n') : []) {
    const colon = line.indexOf(':')
    if (colon > 0) head[line.slice(0, colon).trim()] = line.slice(colon + 1).trim().replace(/^["']|["']$/g, '')
  }

  const name = (head.name || fileName.replace(/\.(md|markdown)$/i, ''))
    .toLowerCase()
    .replace(/[^a-z0-9-]+/g, '-')
    .replace(/^-+|-+$/g, '')

  return { content: (match ? match[2] : text).trim(), description: head.description ?? '', name, title: head.title || head.name || name }
}

function Skills({ data, run }: { data: Knowledge; run: Run }) {
  const { modal } = App.useApp()
  const [editing, setEditing] = useState<Partial<Skill>>()
  const [form] = Form.useForm<Skill>()

  const open = (skill?: Skill) => {
    setEditing(skill ?? {})
    form.setFieldsValue(skill ?? { content: '', description: '', name: '', title: '' })
  }

  const save = async () => {
    const values = await form.validateFields()
    if (await run(api.knowledgePost('skills', values), 'Skill saved')) setEditing(undefined)
  }

  const fileInput = useRef<HTMLInputElement>(null)

  // An uploaded file opens in the form first, so it can be checked before it is saved.
  const upload = async (file?: File) => {
    if (!file) return
    const values = parseSkillFile(await file.text(), file.name)
    setEditing({})
    form.setFieldsValue(values)
    if (fileInput.current) fileInput.current.value = ''
  }

  const confirmDelete = (skill: Skill) =>
    modal.confirm({
      content: 'AI apps cannot read this skill after you delete it. If it replaced a built-in skill, the built-in skill comes back.',
      okButtonProps: { danger: true },
      okText: 'Delete skill',
      onOk: () => run(api.knowledgeDelete(`skills/${skill.name}`)),
      title: `Delete "${skill.title}"?`,
      width: 480
    })

  return (
    <>
      <Card
        extra={
          <Flex gap={8}>
            <input
              accept=".md,.markdown,text/markdown"
              aria-label="Upload a skill file"
              hidden
              onChange={event => void upload(event.target.files?.[0])}
              ref={fileInput}
              type="file"
            />
            <Button icon={<Icon icon={Upload} />} onClick={() => fileInput.current?.click()}>
              Upload .md
            </Button>
            <Button icon={<Icon icon={Plus} />} onClick={() => open()} type="primary">
              New skill
            </Button>
          </Flex>
        }
        styles={{ body: { padding: 0 } }}
        title="Skills"
      >
        <Table
          columns={[
            {
              render: (_, skill) => (
                <>
                  <Text strong>{skill.title}</Text> {skill.custom && <Tag>Custom</Tag>}
                  <div>
                    <Text type="secondary">{skill.description}</Text>
                  </div>
                </>
              ),
              title: 'Skill'
            },
            { dataIndex: 'source', render: (source: string) => (source === 'custom' ? 'This site' : source), title: 'From', width: 150 },
            {
              align: 'right',
              render: (_, skill) => (
                <Flex align="center" gap={4} justify="end">
                  <Button onClick={() => open(skill)} type="text">
                    {skill.custom ? 'Edit' : 'View'}
                  </Button>
                  {skill.custom && (
                    <Button danger onClick={() => confirmDelete(skill)} type="text">
                      Delete
                    </Button>
                  )}
                  <Switch
                    aria-label={`Use ${skill.title}`}
                    checked={skill.enabled}
                    onChange={enabled => run(api.knowledgePost('skills/toggle', { enabled, name: skill.name }))}
                  />
                </Flex>
              ),
              width: 240
            }
          ]}
          dataSource={data.skills}
          pagination={false}
          rowKey="name"
        />
      </Card>

      <Drawer
        footer={
          <Flex gap={8} justify="end">
            <Button onClick={() => setEditing(undefined)}>Cancel</Button>
            <Button onClick={save} type="primary">
              {editing?.name && !editing.custom ? 'Save as custom skill' : 'Save skill'}
            </Button>
          </Flex>
        }
        onClose={() => setEditing(undefined)}
        open={!!editing}
        title={editing?.name ? editing.title : 'New skill'}
        size={720}
      >
        {editing?.name && !editing.custom && (
          <Alert
            title="This is a built-in skill. When you save it, you make a custom copy. The copy replaces the built-in skill on this site."
            showIcon
            style={{ marginBottom: 16 }}
            type="info"
          />
        )}
        <Form form={form} layout="vertical">
          <Form.Item
            extra="Lowercase letters, numbers and dashes."
            label="Name"
            name="name"
            rules={[{ message: 'Enter a name like weekly-newsletter', pattern: /^[a-z0-9-]+$/, required: true }]}
          >
            <Input disabled={!!editing?.name} />
          </Form.Item>
          <Form.Item label="Title" name="title" rules={[{ message: 'Enter a title', required: true }]}>
            <Input />
          </Form.Item>
          <Form.Item
            extra='Write one sentence that starts with "Use when". AI apps use it to decide if they read the skill.'
            label="When to use it"
            name="description"
            rules={[{ message: 'Describe when to use this skill', required: true }]}
          >
            <Input />
          </Form.Item>
          <Form.Item extra="Markdown." label="Instructions" name="content" rules={[{ message: 'Write the instructions', required: true }]}>
            <Input.TextArea autoSize={{ maxRows: 30, minRows: 14 }} />
          </Form.Item>
        </Form>
      </Drawer>
    </>
  )
}

function Memories({ data, run }: { data: Knowledge; run: Run }) {
  const { modal } = App.useApp()

  return (
    <Card styles={{ body: { padding: 0 } }} title="What AI apps remember">
      <Table
        columns={[
          {
            render: (_, memory) => (
              <>
                <Text strong>{memory.title}</Text>
              </>
            ),
            title: 'Memory'
          },
          { dataIndex: 'type', render: (type: string) => <Tag>{type}</Tag>, title: 'Kind', width: 120 },
          {
            render: (_, memory) => (memory.scope === 'user' ? `Only ${memory.saved_by}` : 'Everyone'),
            title: 'For',
            width: 160
          },
          { dataIndex: 'updated', render: (time: string) => <Text type="secondary">{time}</Text>, title: 'Updated', width: 170 },
          {
            align: 'right',
            render: (_, memory) => (
              <Button
                danger
                onClick={() =>
                  modal.confirm({
                    content: 'AI apps do not know this after you delete it.',
                    okButtonProps: { danger: true },
                    okText: 'Delete memory',
                    onOk: () => run(api.knowledgeDelete(`memories/${memory.id}`)),
                    title: `Delete "${memory.title}"?`,
                    width: 480
                  })
                }
                type="text"
              >
                Delete
              </Button>
            ),
            width: 100
          }
        ]}
        dataSource={data.memories}
        expandable={{ expandedRowRender: memory => <Paragraph style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{memory.content}</Paragraph> }}
        locale={{
          emptyText: (
            <Empty
              description="There is nothing here yet. When you work with AI apps, they keep preferences, decisions and project notes here."
              image={Empty.PRESENTED_IMAGE_SIMPLE}
            />
          )
        }}
        pagination={{ pageSize: 20, showSizeChanger: true }}
        rowKey="id"
      />
    </Card>
  )
}

const emptyDesign = { buttons: {}, colors: [], font_sizes: [], fonts: {}, name: '', radius: '', rules: '', spacing: [] }

function TokenList({ color, label, name }: { color?: boolean; label: string; name: string }) {
  return (
    <Form.Item label={label}>
      <Form.List name={name}>
        {(fields, { add, remove }) => (
          <Flex gap={8} vertical>
            {fields.map(field => (
              <Flex gap={8} key={field.key}>
                <Form.Item name={[field.name, 'name']} noStyle>
                  <Input aria-label="Name" placeholder="Name" />
                </Form.Item>
                <Form.Item name={[field.name, 'slug']} noStyle>
                  <Input aria-label="Slug" placeholder="slug" />
                </Form.Item>
                {color ? (
                  <Form.Item
                    getValueFromEvent={(_, hex: string) => hex}
                    name={[field.name, 'value']}
                    noStyle
                  >
                    <ColorPicker format="hex" showText />
                  </Form.Item>
                ) : (
                  <Form.Item name={[field.name, 'value']} noStyle>
                    <Input aria-label="Value" placeholder="1rem" />
                  </Form.Item>
                )}
                {color && (
                  <Form.Item name={[field.name, 'use']} noStyle>
                    <Input aria-label="Used for" placeholder="Used for" />
                  </Form.Item>
                )}
                <Button danger onClick={() => remove(field.name)} type="text">
                  Remove
                </Button>
              </Flex>
            ))}
            <div>
              <Button icon={<Icon icon={Plus} />} onClick={() => add(color ? { value: '#048BFE' } : {})}>
                Add
              </Button>
            </div>
          </Flex>
        )}
      </Form.List>
    </Form.Item>
  )
}

const ownerChoices: { label: string; value: DesignOwnerChoice }[] = [
  { label: 'Decide for me', value: 'auto' },
  { label: 'The active design system', value: 'design_system' },
  { label: 'The page builder', value: 'builder' },
  { label: 'The theme', value: 'theme' }
]

function DesignOwner() {
  const { message } = App.useApp()
  const [state, setState] = useState<State>()
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api
      .state()
      .then(setState)
      .catch((error: Error) => message.error(error.message))
  }, [message])

  const change = async (design_owner: DesignOwnerChoice) => {
    setSaving(true)
    try {
      setState(await api.saveSettings({ design_owner }))
      message.success('Saved')
    } catch (error) {
      message.error((error as Error).message)
    } finally {
      setSaving(false)
    }
  }

  if (!state) return <Skeleton active paragraph={{ rows: 2 }} />

  const owner = state.designOwner

  return (
    <Card style={{ marginBottom: 16 }} title="Who decides the design">
      <Paragraph type="secondary">
        AI apps keep colours, fonts and spacing in one place. This prevents two different sets of styles on the site.
      </Paragraph>
      <Flex align="center" gap={12} wrap>
        <Select
          loading={saving}
          onChange={change}
          options={ownerChoices}
          style={{ minWidth: 260 }}
          value={state.settings.design_owner ?? 'auto'}
        />
        <Text>
          Now: <Text strong>{owner.label}</Text>
          {owner.source ? <Text type="secondary"> ({owner.source})</Text> : null}
        </Text>
        {owner.chosen_by === 'automatic' ? <Tag>chosen automatically</Tag> : <Tag color="blue">your choice</Tag>}
      </Flex>
      {owner.rules ? (
        <Paragraph style={{ marginBottom: 0, marginTop: 12 }} type="secondary">
          {owner.rules}
        </Paragraph>
      ) : null}
    </Card>
  )
}

function Designs({ data, run }: { data: Knowledge; run: Run }) {
  const { modal } = App.useApp()
  const [editing, setEditing] = useState<Partial<Design>>()
  const [form] = Form.useForm()

  const open = (design?: Design) => {
    setEditing(design ?? {})
    form.resetFields()
    form.setFieldsValue(design ?? emptyDesign)
  }

  const save = async () => {
    const { name, ...design } = await form.validateFields()
    if (await run(api.knowledgePost('designs', { design, id: editing?.id, name }), 'Design system saved')) setEditing(undefined)
  }

  const confirmActivate = (design: Design) =>
    modal.confirm({
      cancelText: 'Only activate',
      content:
        'From now on, AI apps use this design. You can also add its colours, font sizes and fonts to the theme. Then blocks can use them by name. This changes the choices in the block editor.',
      okText: 'Activate and add to theme',
      onCancel: () => run(api.knowledgePost(`designs/${design.id}/activate`, { apply_to_theme: false }), 'Design system activated'),
      onOk: () => run(api.knowledgePost(`designs/${design.id}/activate`, { apply_to_theme: true }), 'Design system activated'),
      title: `Activate "${design.name}"?`,
      width: 480
    })

  return (
    <>
      <DesignOwner />
      <Card
        extra={
          <Button icon={<Icon icon={Plus} />} onClick={() => open()} type="primary">
            New design system
          </Button>
        }
        styles={{ body: { padding: 0 } }}
        title="Design systems"
      >
        <Table
          columns={[
            {
              render: (_, design) => (
                <>
                  <Text strong>{design.name}</Text> {design.active && <Tag color="success">Active</Tag>}
                  {design.problems.length > 0 && <Tag color="warning">{design.problems.length} to fix</Tag>}
                </>
              ),
              title: 'Design system'
            },
            {
              render: (_, design) => (
                <Flex gap={4}>
                  {design.colors.slice(0, 8).map(color => (
                    <ColorPicker disabled key={color.slug} size="small" value={color.value} />
                  ))}
                </Flex>
              ),
              title: 'Colours',
              width: 260
            },
            {
              align: 'right',
              render: (_, design) => (
                <Flex gap={4} justify="end">
                  {!design.active && (
                    <Button onClick={() => confirmActivate(design)} type="link">
                      Activate
                    </Button>
                  )}
                  <Button onClick={() => open(design)} type="text">
                    Edit
                  </Button>
                  <Button
                    danger
                    onClick={() =>
                      modal.confirm({
                        content: 'This cannot be undone here.',
                        okButtonProps: { danger: true },
                        okText: 'Delete design system',
                        onOk: () => run(api.knowledgeDelete(`designs/${design.id}`)),
                        title: `Delete "${design.name}"?`,
                        width: 480
                      })
                    }
                    type="text"
                  >
                    Delete
                  </Button>
                </Flex>
              ),
              width: 260
            }
          ]}
          dataSource={data.designs}
          expandable={{
            expandedRowRender: design => (
              <Flex gap={8} vertical>
                {design.problems.map(problem => (
                  <Alert key={problem.message} title={problem.message} showIcon type={problem.level === 'error' ? 'error' : 'warning'} />
                ))}
              </Flex>
            ),
            rowExpandable: design => design.problems.length > 0
          }}
          locale={{
            emptyText: (
              <Empty
                description="Add your brand colours and fonts. Then each page that an AI app makes looks like your site."
                image={Empty.PRESENTED_IMAGE_SIMPLE}
              />
            )
          }}
          pagination={false}
          rowKey="id"
        />
      </Card>

      <Drawer
        footer={
          <Flex gap={8} justify="end">
            <Button onClick={() => setEditing(undefined)}>Cancel</Button>
            <Button onClick={save} type="primary">
              Save design system
            </Button>
          </Flex>
        }
        onClose={() => setEditing(undefined)}
        open={!!editing}
        title={editing?.id ? editing.name : 'New design system'}
        size={720}
      >
        <Form form={form} layout="vertical">
          <Form.Item label="Name" name="name" rules={[{ message: 'Enter a name', required: true }]}>
            <Input />
          </Form.Item>
          <TokenList color label="Colours" name="colors" />
          <Form.Item extra='CSS font-family, for example "Inter, sans-serif".' label="Heading font" name={['fonts', 'heading']}>
            <Input />
          </Form.Item>
          <Form.Item label="Body font" name={['fonts', 'body']}>
            <Input />
          </Form.Item>
          <TokenList label="Font sizes" name="font_sizes" />
          <TokenList label="Spacing" name="spacing" />
          <Form.Item extra="For example 8px." label="Corner radius" name="radius">
            <Input />
          </Form.Item>
          <Form.Item extra="A colour slug from above, or a hex value." label="Button background" name={['buttons', 'background']}>
            <Input />
          </Form.Item>
          <Form.Item label="Button text" name={['buttons', 'text']}>
            <Input />
          </Form.Item>
          <Form.Item extra="Tone of voice, layout habits, what to avoid." label="Rules" name="rules">
            <Input.TextArea autoSize={{ maxRows: 16, minRows: 5 }} />
          </Form.Item>
        </Form>
      </Drawer>
    </>
  )
}

export default function KnowledgePage() {
  const { message } = App.useApp()
  const { token } = theme.useToken()
  const [data, setData] = useState<Knowledge>()

  useEffect(() => {
    api
      .knowledge()
      .then(setData)
      .catch((error: Error) => message.error(error.message))
  }, [message])

  const run: Run = useCallback(
    async (request, done) => {
      try {
        setData(await request)
        if (done) message.success(done)
        return true
      } catch (error) {
        message.error((error as Error).message)
        return false
      }
    },
    [message]
  )

  if (!data) return <Skeleton active />

  return (
    <Tabs
      items={[
        { children: <Instructions data={data} run={run} />, key: 'instructions', label: 'Instructions' },
        { children: <Skills data={data} run={run} />, key: 'skills', label: `Skills (${data.skills.filter(skill => skill.enabled).length})` },
        { children: <Memories data={data} run={run} />, key: 'memory', label: `Memory (${data.memories.length})` },
        { children: <Designs data={data} run={run} />, key: 'design', label: 'Design system' }
      ]}
      style={{ marginTop: -token.marginXS }}
    />
  )
}
