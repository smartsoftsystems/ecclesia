/**
 * Builds the user guide from help-src/guide.html:
 *   - adds width/height to every screenshot (no layout jump while loading) and lazy loading
 *   - writes public/help/index.html, the copy served inside the app at /app/help/ and /help
 *   - with --fragment <file>, also writes the page body on its own (for publishing it online)
 */
const fs = require('fs')
const path = require('path')

const root = path.join(__dirname, '..')
const src = fs.readFileSync(path.join(root, 'help-src', 'guide.html'), 'utf8')
const mediaDir = path.join(root, 'public', 'help', 'media')

function jpegSize(file) {
  const b = fs.readFileSync(file)
  let i = 2
  while (i < b.length) {
    if (b[i] !== 0xff) { i++; continue }
    const marker = b[i + 1]
    const len = b.readUInt16BE(i + 2)
    if (marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker)) {
      return { height: b.readUInt16BE(i + 5), width: b.readUInt16BE(i + 7) }
    }
    i += 2 + len
  }
  throw new Error(`Cannot read size of ${file}`)
}

let count = 0
const missing = []
const body = src.replace(/<img src="media\/([^"]+\.jpg)"([^>]*)>/g, (all, name, rest) => {
  const file = path.join(mediaDir, name)
  if (!fs.existsSync(file)) { missing.push(name); return all }
  const { width, height } = jpegSize(file)
  count++
  return `<img src="media/${name}" width="${width}" height="${height}" loading="lazy" decoding="async"${rest}>`
})
for (const m of body.matchAll(/src="media\/([^"]+\.mp4)"|poster="media\/([^"]+)"/g)) {
  const name = m[1] || m[2]
  if (!fs.existsSync(path.join(mediaDir, name))) missing.push(name)
}
if (missing.length) {
  console.error('Missing media:', missing.join(', '))
  process.exit(1)
}

const page = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="How to use Ecclesia: church structure, membership, groups, finance, projects, giving, announcements, the liturgical calendar, bookings and offline sync.">
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
</head>
<body>
${body}
</body>
</html>
`
fs.writeFileSync(path.join(root, 'public', 'help', 'index.html'), page)
const fragArg = process.argv.indexOf('--fragment')
if (fragArg > 0) fs.writeFileSync(process.argv[fragArg + 1], body)
console.log(`User guide built: ${count} screenshots sized, public/help/index.html written.`)
