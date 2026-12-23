// export { default } from './.config/_plugin-commons/vite-config'
import react from '@vitejs/plugin-react'
import { checkSubmoduleUpdatesPlugin, generateBuildCodeNamePlugin } from 'bitapps-dev-utils'
import { humanId } from 'human-id'
import { createRequire } from 'node:module'
import path from 'node:path'
import { defineConfig, loadEnv, type Plugin } from 'vite'
import tsconfigPaths from 'vite-tsconfig-paths'

// import csso from 'postcss-csso'
// import { viteStaticCopy } from 'vite-plugin-static-copy'
// import incstr from 'incstr'

export default defineConfig(({ mode }) => {
  // Every setting has a default, so a build needs no .env file.
  const {
    DEV_SSL,
    DEV_SSL_CERT_PATH,
    DEV_SSL_KEY_PATH,
    PLUGIN_SLUG = 'nomimcp',
    SERVER_VARIABLES = 'NOMIMCP_'
  } = loadEnv(mode, process.cwd(), '')

  const isDevelopment = mode === 'development' || mode === 'test'
  const isTest = mode === 'test'
  const folderName = path.basename(process.cwd())
  const isWPStarterKitPro = process.env.VITE_PRO === 'true'
  const ASSETS_DIR = isWPStarterKitPro ? 'pro/assets' : 'assets'
  const codeName = humanId({ capitalize: false, separator: '-' })

  return {
    assetsDir: 'assets',
    base: isDevelopment ? `/wp-content/plugins/${folderName}/frontend/` : '',
    build: {
      emptyOutDir: true,
      outDir: `../${ASSETS_DIR}`,
      rollupOptions: {
        input: path.resolve(import.meta.dirname, 'frontend/src/main.tsx'),
        output: {
          assetFileNames: fInfo => {
            const pathArr = fInfo?.name?.split('/')
            const fileName = pathArr?.at(-1)

            if (fileName === 'main.css') {
              return `main-${PLUGIN_SLUG}-ba-assets-${codeName}.css`
            }

            if (fileName === 'logo.svg') {
              return `logo.svg`
            }

            return `${PLUGIN_SLUG}-ba-assets-${hash()}.[ext]`
          },
          chunkFileNames: fInfo => {
            const name = typeof fInfo.name === 'string' ? fInfo.name.slice(0, 8).toLowerCase() : ''
            const chunkName = name + '-' + hash() + '.js'
            return chunkName
          },
          entryFileNames: `main-${codeName}.js`,
          generatedCode: {
            arrowFunctions: true,
            constBindings: true,
            objectShorthand: true,
            preset: 'es2015'
          },
        }
      },
    },
    define: {
      ...(!isTest && { SERVER_VARIABLES: `window.${SERVER_VARIABLES}` })
    },
    plugins: [
      react({
        babel: {
          presets: ['jotai/babel/preset']
        },
        jsxRuntime: 'automatic'
      }),
      wordpressReact(),
      proAddon(isWPStarterKitPro),
      tsconfigPaths(),
      generateBuildCodeNamePlugin({ codeName, dir: ASSETS_DIR }),
      checkSubmoduleUpdatesPlugin()
      // viteStaticCopy({
      //   targets: [
      //     {
      //       src: normalizePath(path.resolve(__dirname, './frontend/_plugin-commons/resources/css/antd-reset.css')),
      //       dest: `../${ASSETS_DIR}/`
      //     }
      //   ]
      // })
    ],
    root: 'frontend',
    server: {
      ...(DEV_SSL === 'true' && {
        https: {
          cert: DEV_SSL_CERT_PATH,
          key: DEV_SSL_KEY_PATH
        }
      }),
      cors: true, // required to load scripts from custom host
      hmr: { host: 'localhost' },
      port: 3000,
      strictPort: true // strict port to match on PHP side
    },
    ssr: {
      noExternal: isTest ? ['@vitejs/plugin-react'] : []
    },
    test: {
      environment: 'happy-dom',
      // environment: 'jsdom',
      globals: true,
      include: ['frontend/src/**/*.test.{tsx,ts}'],
      root: './',
      setupFiles: ['./frontend/src/config/test.setup.ts'],
      testTimeout: 10_000
    }
  }
})

/** WordPress's own React scripts and the globals they set. Head.php lists the same handles as dependencies. */
const WORDPRESS_REACT: Record<string, string> = {
  react: 'React',
  'react-dom': 'ReactDOM',
  'react-dom/client': 'ReactDOM',
  'react/jsx-runtime': 'ReactJSXRuntime'
}

/**
 * Uses the React that WordPress loads instead of bundling a second copy: WordPress.org rejects a bundled react-dom.
 * Each React import becomes a module that re-exports the WordPress global, with the export names of the installed
 * package. Only for builds: the dev server and the tests keep the React from node_modules.
 */
function wordpressReact(): Plugin {
  const require = createRequire(import.meta.url)
  const prefix = '\0wordpress:'

  return {
    apply: 'build',
    enforce: 'pre',
    load(id) {
      if (!id.startsWith(prefix)) return
      const name = id.slice(prefix.length)
      const names = Object.keys(require(name)).filter(key => key !== 'default' && /^[$A-Z_a-z][\w$]*$/.test(key))
      return `const m = window.${WORDPRESS_REACT[name]}\nexport default m\nexport const { ${names.join(', ')} } = m\n`
    },
    name: 'wordpress-react',
    resolveId(id) {
      if (id in WORDPRESS_REACT) return prefix + id
    }
  }
}

/**
 * The Pro build ("pnpm build:pro") is the same app with Nomi MCP Pro's parts in it: every import of the free
 * plugin's empty add-on module (frontend/src/addon) gets pro/frontend/index.tsx instead. The free build never
 * sees Pro's code, and the free plugin's zip does not contain it.
 */
function proAddon(isPro: boolean): Plugin {
  const stub = path.resolve(import.meta.dirname, 'frontend/src/addon/index.ts')
  const proDir = path.resolve(import.meta.dirname, 'pro/frontend')

  return {
    enforce: 'pre',
    name: 'nomimcp-pro-addon',
    async resolveId(source, importer, options) {
      if (!isPro || !importer || importer.startsWith(proDir) || !/(^|\/)addon(\/index(\.ts)?)?$/.test(source)) return
      const resolved = await this.resolve(source, importer, { ...options, skipSelf: true })
      if (resolved?.id === stub) return path.join(proDir, 'index.tsx')
    }
  }
}

function hash() {
  return Math.round(Math.random() * (999 - 1) + 1)
}
