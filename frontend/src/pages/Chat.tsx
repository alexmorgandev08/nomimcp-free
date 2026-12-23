import {
  Alert,
  App,
  Button,
  Card,
  Drawer,
  Empty,
  Flex,
  Input,
  List,
  Select,
  Skeleton,
  Spin,
  Switch,
  Tag,
  theme,
  Tooltip,
  Typography
} from 'antd'
import { History, Paperclip, Pencil, Plus, RefreshCw, SendHorizontal, Trash2, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'

import { api, type ChatAction, type ChatFile, type ChatMessage, type ChatModel, type ChatSession } from '../api'
import { Icon } from '../codenomi-ui'
import { formatTime } from '../format'
import { riskLabel, statusLabel } from '../labels'

const { Paragraph, Text } = Typography

const SESSION_KEY = 'nomimcp-chat-session'
const MODEL_KEY = 'nomimcp-chat-model'
const MAX_FILES = 4
const MAX_FILE_BYTES = 4 * 1024 * 1024
const FILE_TYPES = '.png,.jpg,.jpeg,.gif,.webp,.pdf,.txt,.md,.csv'

/** Address for the preview pane: the page without the admin bar, never served from cache. */
const previewUrl = (url: string) => {
  try {
    const parsed = new URL(url, SERVER_VARIABLES.homeURL)
    if (parsed.origin !== new URL(SERVER_VARIABLES.homeURL).origin) return ''
    parsed.searchParams.set('nomimcp_preview', String(Date.now()))
    return parsed.toString()
  } catch {
    return ''
  }
}

const newSessionId = () => `c-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`

const stored = (key: string) => {
  try {
    return window.localStorage.getItem(key) ?? ''
  } catch {
    return ''
  }
}

const store = (key: string, value: string) => {
  try {
    window.localStorage.setItem(key, value)
  } catch {
    /* storage unavailable: the choice lasts for this page view */
  }
}

const readFile = (file: File) =>
  new Promise<ChatFile>((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve({ data: String(reader.result), name: file.name, type: file.type || 'text/plain' })
    reader.onerror = () => reject(new Error(`Couldn't read ${file.name}.`))
    reader.readAsDataURL(file)
  })

export default function ChatPage() {
  const { message, modal } = App.useApp()
  const { token } = theme.useToken()
  const [status, setStatus] = useState<{ available: boolean; reason: string; settings_url?: string }>()
  const [messages, setMessages] = useState<ChatMessage[]>([])
  const [session, setSession] = useState(() => stored(SESSION_KEY))
  const [sessions, setSessions] = useState<ChatSession[]>()
  const [historyOpen, setHistoryOpen] = useState(false)
  const [models, setModels] = useState<ChatModel[]>([])
  const [model, setModel] = useState(() => stored(MODEL_KEY))
  const [draft, setDraft] = useState('')
  const [files, setFiles] = useState<ChatFile[]>([])
  const [editing, setEditing] = useState<number>()
  const [editText, setEditText] = useState('')
  const [busy, setBusy] = useState(false)
  const [undoing, setUndoing] = useState(0)
  const [workspace, setWorkspace] = useState(false)
  const [address, setAddress] = useState(SERVER_VARIABLES.homeURL)
  const [frame, setFrame] = useState(() => previewUrl(SERVER_VARIABLES.homeURL))
  const [pageOptions, setPageOptions] = useState<{ label: string; value: string }[]>([])
  const end = useRef<HTMLDivElement>(null)
  const fileInput = useRef<HTMLInputElement>(null)

  const show = (url: string) => {
    const next = previewUrl(url)
    if (!next) {
      message.warning('The preview shows only pages of this site.')
      return
    }
    setAddress(url)
    setFrame(next)
  }

  useEffect(() => {
    api
      .chatStatus()
      .then(result => {
        setStatus(result)
        if (!result.available) return
        api
          .chatModels()
          .then(list => setModels(list.models))
          .catch(() => setModels([]))
      })
      .catch((error: Error) => setStatus({ available: false, reason: error.message }))
  }, [])

  // Reopen the conversation from last time.
  useEffect(() => {
    if (!session) return
    api
      .chatSession(session)
      .then(result => setMessages(result.messages))
      .catch(() => {
        setSession('')
        store(SESSION_KEY, '')
      })
    // Only on first load: later changes of `session` come from this page itself.
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    end.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [messages, busy])

  const openHistory = () => {
    setHistoryOpen(true)
    api
      .chatSessions()
      .then(result => setSessions(result.sessions))
      .catch((error: Error) => message.error(error.message))
  }

  const openSession = (id: string) => {
    api
      .chatSession(id)
      .then(result => {
        setMessages(result.messages)
        setSession(id)
        store(SESSION_KEY, id)
        setHistoryOpen(false)
      })
      .catch((error: Error) => message.error(error.message))
  }

  const deleteSession = (item: ChatSession) =>
    modal.confirm({
      content: 'This deletes the conversation. The changes that the assistant made to the site stay in the activity log.',
      okButtonProps: { danger: true },
      okText: 'Delete conversation',
      onOk: () =>
        api
          .deleteChatSession(item.id)
          .then(result => {
            setSessions(result.sessions)
            if (item.id === session) newChat()
          })
          .catch((error: Error) => message.error(error.message)),
      title: `Delete "${item.title}"?`,
      width: 480
    })

  const newChat = () => {
    setMessages([])
    setSession('')
    store(SESSION_KEY, '')
    setEditing(undefined)
  }

  const addFiles = async (list: FileList | null) => {
    if (!list) return
    const picked = Array.from(list)
    if (files.length + picked.length > MAX_FILES) message.warning(`Attach at most ${MAX_FILES} files to one message.`)
    const tooBig = picked.find(file => file.size > MAX_FILE_BYTES)
    if (tooBig) {
      message.error(`${tooBig.name} is larger than 4 MB.`)
      return
    }
    try {
      const read = await Promise.all(picked.slice(0, MAX_FILES - files.length).map(readFile))
      setFiles(current => [...current, ...read])
    } catch (error) {
      message.error((error as Error).message)
    }
    if (fileInput.current) fileInput.current.value = ''
  }

  /** Send a conversation whose last message is the user's. */
  const run = async (next: ChatMessage[], restore: () => void) => {
    const id = session || newSessionId()
    setMessages(next)
    setBusy(true)

    try {
      const result = await api.chat(next, { model: model || undefined, page: workspace ? address : undefined, session: id })
      // Files were sent once; only their names stay in the conversation.
      const kept = next.map(item => ({ ...item, files: item.files?.map(({ name, type }) => ({ name, type })) }))
      setMessages([...kept, { actions: result.actions, role: 'assistant', text: result.reply }])
      setSession(id)
      store(SESSION_KEY, id)
      // Show what was just changed; if nothing has its own page, refresh the page being looked at.
      const changed = [...result.actions].reverse().find(action => action.link)
      if (changed) show(changed.link)
      else if (result.actions.some(action => action.risk !== 'read')) show(address)
    } catch (error) {
      message.error((error as Error).message)
      restore()
    } finally {
      setBusy(false)
    }
  }

  const send = () => {
    const text = draft.trim()
    if (!text || busy) return
    const before = messages
    const sentFiles = files
    setDraft('')
    setFiles([])
    void run([...messages, { files: sentFiles.length ? sentFiles : undefined, role: 'user', text }], () => {
      setMessages(before)
      setDraft(text)
      setFiles(sentFiles)
    })
  }

  /** Change an earlier message: everything after it is dropped and the conversation continues from there. */
  const resend = (index: number) => {
    const text = editText.trim()
    if (!text || busy) return
    const before = messages
    setEditing(undefined)
    void run([...messages.slice(0, index), { ...messages[index], files: undefined, text }], () => setMessages(before))
  }

  const undo = async (action: ChatAction) => {
    setUndoing(action.id)
    try {
      await api.undo(action.id)
      setMessages(current =>
        current.map(item => ({
          ...item,
          actions: item.actions?.map(a => (a.id === action.id ? { ...a, can_undo: false, status: 'undone' } : a))
        }))
      )
      message.success('Undone')
      show(address)
    } catch (error) {
      message.error((error as Error).message)
    } finally {
      setUndoing(0)
    }
  }

  const searchPages = (search: string) => {
    if (search.trim().length < 2) return
    api
      .searchContent(search)
      .then(results => setPageOptions(results.map(item => ({ label: `${item.title || '(no title)'} · ${item.subtype}`, value: item.url }))))
      .catch(() => setPageOptions([]))
  }

  if (!status) return <Skeleton active />

  if (!status.available) {
    return (
      <Alert
        action={
          status.settings_url && (
            <Button href={status.settings_url} type="primary">
              Open settings
            </Button>
          )
        }
        description={status.reason}
        title="The chat is not ready yet"
        showIcon
        type="info"
      />
    )
  }

  const bubble = (item: ChatMessage, index: number) => {
    const mine = item.role === 'user'

    if (editing === index) {
      return (
        <Flex gap={8} style={{ maxWidth: '80%', width: '100%' }} vertical>
          <Input.TextArea
            aria-label="Edit message"
            autoFocus
            autoSize={{ maxRows: 8, minRows: 2 }}
            onChange={event => setEditText(event.target.value)}
            value={editText}
          />
          <Flex gap={8} justify="flex-end">
            <Button onClick={() => setEditing(undefined)}>Cancel</Button>
            <Button disabled={!editText.trim()} onClick={() => resend(index)} type="primary">
              Send again
            </Button>
          </Flex>
        </Flex>
      )
    }

    return (
      <Flex align="start" gap={4} style={{ maxWidth: '80%' }}>
        {mine && !busy && (
          <Tooltip title="Edit and send again">
            <Button
              aria-label="Edit message"
              icon={<Icon icon={Pencil} />}
              onClick={() => {
                setEditing(index)
                setEditText(item.text)
              }}
              size="small"
              type="text"
            />
          </Tooltip>
        )}
        <div
          style={{
            background: mine ? token.colorPrimaryBg : token.colorFillQuaternary,
            borderRadius: token.borderRadiusLG,
            minWidth: 0,
            padding: `${token.paddingSM}px ${token.padding}px`
          }}
        >
          <Paragraph style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{item.text}</Paragraph>
          {item.files && item.files.length > 0 && (
            <Flex gap={4} style={{ marginTop: token.marginXS }} wrap>
              {item.files.map(file => (
                <Tag icon={<Icon icon={Paperclip} />} key={file.name}>
                  {file.name}
                </Tag>
              ))}
            </Flex>
          )}
          {item.actions && item.actions.filter(action => action.risk !== 'read').length > 0 && (
            <Flex gap={6} style={{ marginTop: token.marginSM }} vertical>
              {item.actions
                .filter(action => action.risk !== 'read')
                .map(action => (
                  <Flex align="center" gap={8} key={action.id} wrap>
                    <Text code>{action.tool}</Text>
                    <Tag color={riskLabel[action.risk]?.color}>{riskLabel[action.risk]?.text}</Tag>
                    <Tag color={statusLabel[action.status]?.color}>{statusLabel[action.status]?.text ?? action.status}</Tag>
                    <Text type="secondary">{action.summary}</Text>
                    {action.link && (
                      <Button
                        onClick={() => {
                          setWorkspace(true)
                          show(action.link)
                        }}
                        size="small"
                        type="link"
                      >
                        View
                      </Button>
                    )}
                    {action.can_undo && (
                      <Button loading={undoing === action.id} onClick={() => undo(action)} size="small" type="link">
                        Undo
                      </Button>
                    )}
                  </Flex>
                ))}
            </Flex>
          )}
        </div>
      </Flex>
    )
  }

  const chat = (
    <Card
      extra={
        <Flex align="center" gap={8} wrap>
          {models.length > 0 && (
            <Select
              aria-label="Model"
              onChange={(value: string) => {
                setModel(value)
                store(MODEL_KEY, value)
              }}
              options={[
                { label: 'Default model', value: '' },
                ...models.map(item => ({ label: `${item.name} · ${item.provider}`, value: `${item.provider}::${item.id}` }))
              ]}
              popupMatchSelectWidth={false}
              size="small"
              style={{ width: 180 }}
              value={models.some(item => `${item.provider}::${item.id}` === model) ? model : ''}
            />
          )}
          <Flex align="center" gap={6}>
            <Text type="secondary">Live preview</Text>
            <Switch aria-label="Live preview" checked={workspace} onChange={setWorkspace} size="small" />
          </Flex>
          <Tooltip title="Conversations">
            <Button aria-label="Conversations" icon={<Icon icon={History} />} onClick={openHistory} type="text" />
          </Tooltip>
          <Tooltip title="New chat">
            <Button aria-label="New chat" disabled={busy} icon={<Icon icon={Plus} />} onClick={newChat} type="text" />
          </Tooltip>
        </Flex>
      }
      style={{ flex: workspace ? '0 0 460px' : 1, minWidth: 0 }}
      styles={{
        body: {
          display: 'flex',
          flexDirection: 'column',
          gap: token.margin,
          height: workspace ? 'calc(100vh - 230px)' : undefined,
          minHeight: 480,
          overflowY: 'auto'
        }
      }}
      title="Chat with your site"
    >
      <Flex gap={12} style={{ flex: 1 }} vertical>
        {messages.length === 0 && (
          <Empty
            description='Ask for anything the tools can do, for example "List my draft posts" or "Write a draft about our opening hours".'
            image={Empty.PRESENTED_IMAGE_SIMPLE}
          />
        )}

        {messages.map((item, index) => (
          <Flex justify={item.role === 'user' ? 'end' : 'start'} key={index}>
            {bubble(item, index)}
          </Flex>
        ))}

        {busy && (
          <Flex align="center" gap={8}>
            <Spin size="small" />
            <Text type="secondary">The assistant is working. Actions on the site can take some time.</Text>
          </Flex>
        )}
        <div ref={end} />
      </Flex>

      <div>
        {files.length > 0 && (
          <Flex gap={4} style={{ marginBottom: token.marginXS }} wrap>
            {files.map((file, index) => (
              <Tag
                closable
                closeIcon={<Icon icon={X} />}
                icon={<Icon icon={Paperclip} />}
                key={`${file.name}-${index}`}
                onClose={() => setFiles(current => current.filter((_, i) => i !== index))}
              >
                {file.name}
              </Tag>
            ))}
          </Flex>
        )}
        <Flex align="end" gap={8}>
          <input
            accept={FILE_TYPES}
            aria-label="Attach files"
            hidden
            multiple
            onChange={event => void addFiles(event.target.files)}
            ref={fileInput}
            type="file"
          />
          <Tooltip title="Attach an image, PDF or text file. Each file can be 4 MB or less.">
            <Button
              aria-label="Attach files"
              disabled={busy || files.length >= MAX_FILES}
              icon={<Icon icon={Paperclip} />}
              onClick={() => fileInput.current?.click()}
            />
          </Tooltip>
          <Input.TextArea
            aria-label="Message"
            autoSize={{ maxRows: 8, minRows: 2 }}
            disabled={busy}
            onChange={event => setDraft(event.target.value)}
            onPressEnter={event => {
              if (!event.shiftKey) {
                event.preventDefault()
                send()
              }
            }}
            placeholder="Write a message. Press Enter to send. Press Shift+Enter for a new line."
            value={draft}
          />
          <Button aria-label="Send" disabled={!draft.trim()} icon={<Icon icon={SendHorizontal} />} loading={busy} onClick={send} type="primary">
            Send
          </Button>
        </Flex>
      </div>

      <Drawer
        onClose={() => setHistoryOpen(false)}
        open={historyOpen}
        title="Conversations"
        size={480}
      >
        <List
          dataSource={sessions}
          loading={!sessions}
          locale={{ emptyText: <Empty description="Your conversations show here." image={Empty.PRESENTED_IMAGE_SIMPLE} /> }}
          renderItem={item => (
            <List.Item
              actions={[
                <Button
                  aria-label={`Delete ${item.title}`}
                  danger
                  icon={<Icon icon={Trash2} />}
                  key="delete"
                  onClick={() => deleteSession(item)}
                  type="text"
                />
              ]}
            >
              <List.Item.Meta
                description={`${formatTime(item.updated)} · ${item.count} messages`}
                title={
                  <Typography.Link onClick={() => openSession(item.id)} strong={item.id === session}>
                    {item.title}
                  </Typography.Link>
                }
              />
            </List.Item>
          )}
        />
      </Drawer>
    </Card>
  )

  if (!workspace) return chat

  return (
    <Flex align="stretch" gap={16}>
      {chat}
      <Card
        style={{ flex: 1, minWidth: 0 }}
        styles={{ body: { display: 'flex', flexDirection: 'column', height: 'calc(100vh - 230px)', minHeight: 480, padding: 0 } }}
        title={
          <Flex gap={8}>
            <Select
              aria-label="Choose a page"
              filterOption={false}
              notFoundContent={null}
              onChange={(url: string) => show(url)}
              onSearch={searchPages}
              options={pageOptions}
              placeholder="Find a page or post"
              showSearch
              style={{ width: 240 }}
              value={null}
            />
            <Input
              aria-label="Page address"
              onChange={event => setAddress(event.target.value)}
              onPressEnter={() => show(address)}
              value={address}
            />
            <Tooltip title="Reload preview">
              <Button aria-label="Reload preview" icon={<Icon icon={RefreshCw} />} onClick={() => show(address)} />
            </Tooltip>
          </Flex>
        }
      >
        <Text style={{ fontSize: token.fontSizeSM, padding: `${token.paddingXXS}px ${token.padding}px` }} type="secondary">
          The assistant knows which page you look at. Write "this page" to refer to it. The preview loads again after each change.
        </Text>
        <iframe
          src={frame}
          style={{ border: 0, borderRadius: `0 0 ${token.borderRadiusLG}px ${token.borderRadiusLG}px`, flex: 1, width: '100%' }}
          title="Site preview"
        />
      </Card>
    </Flex>
  )
}
