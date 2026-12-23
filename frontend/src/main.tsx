import { createRoot } from 'react-dom/client'

import App from './App'
import './resource/styles/global.css'

const elm = document.querySelector('#nomimcp-root')
if (elm) {
  createRoot(elm).render(<App />)
}
