// Ecclesia desktop shell. Loads the offline-first SPA from disk; all data is
// kept in the window's IndexedDB (persisted in the user's profile directory)
// and synchronised with the configured server when a connection is available.
const { app, BrowserWindow, shell, Menu } = require('electron')
const path = require('path')

function createWindow() {
  const win = new BrowserWindow({
    width: 1360,
    height: 900,
    minWidth: 380,
    title: 'Ecclesia',
    backgroundColor: '#1e1b4b',
    webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true },
  })
  win.loadFile(path.join(__dirname, 'app', 'index.html'))
  // Open external links in the system browser, never inside the app.
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (/^https?:/.test(url)) shell.openExternal(url)
    return { action: 'deny' }
  })
}

Menu.setApplicationMenu(Menu.buildFromTemplate([
  { role: 'fileMenu' }, { role: 'editMenu' }, { role: 'viewMenu' }, { role: 'windowMenu' },
]))

app.whenReady().then(() => {
  createWindow()
  app.on('activate', () => { if (BrowserWindow.getAllWindows().length === 0) createWindow() })
})
app.on('window-all-closed', () => { if (process.platform !== 'darwin') app.quit() })
