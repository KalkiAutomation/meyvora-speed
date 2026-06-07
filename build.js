/**
 * Build script: copies plugin to dist/meyvora-speed and creates dist/meyvora-speed.zip.
 * Root files (meyvora-speed.php, advanced-cache.php, uninstall, readme) plus includes/,
 * admin/, modules/, assets/, languages/, cli/. Mac/archive junk is excluded and pruned.
 */

const fs = require('fs');
const path = require('path');
const archiver = require('archiver');

const PLUGIN_SLUG = 'meyvora-speed';
const ROOT = path.resolve(__dirname);
const DIST = path.join(ROOT, 'dist');
const PLUGIN_DIST = path.join(DIST, PLUGIN_SLUG);

/** Root-level entries that are allowed into the package. No other files/folders are copied. */
const ALLOWED_ROOT = [
  'meyvora-speed.php',
  'advanced-cache.php',
  'uninstall.php',
  'readme.txt',
  'includes',
  'admin',
  'modules',
  'assets',
  'languages',
  'cli',
];

function readDistignore() {
  const file = path.join(ROOT, '.distignore');
  if (!fs.existsSync(file)) return [];
  return fs.readFileSync(file, 'utf8')
    .split('\n')
    .map(line => line.replace(/#.*$/, '').trim())
    .filter(Boolean);
}

function isJunkName(name) {
  if (!name || name === '.') return true;
  if (name === '__MACOSX' || name === '.DS_Store' || name === 'Thumbs.db') return true;
  if (name.endsWith('.zip')) return true;
  if (name === 'Archive.zip') return true;
  if (name.startsWith('.') && /^\.(git|gitignore|DS_Store)$/.test(name)) return true;
  return false;
}

function shouldIgnoreInTree(relativePath, distignore) {
  const normalized = relativePath.replace(/\\/g, '/');
  const segments = normalized.split('/');
  if (segments.some(s => isJunkName(s))) return true;
  for (const pattern of distignore) {
    const p = pattern.replace(/\\/g, '/');
    if (p === '__MACOSX' && (normalized === '__MACOSX' || segments[0] === '__MACOSX')) return true;
    if (p === '*.zip' && normalized.endsWith('.zip')) return true;
    if (p === 'Archive.zip' && (normalized === 'Archive.zip' || segments.includes('Archive.zip'))) return true;
    if (p.endsWith('/')) {
      if (normalized === p.slice(0, -1) || normalized.startsWith(p)) return true;
    } else if (normalized === p || normalized.startsWith(p + '/')) return true;
    if (p.includes('*')) {
      const re = new RegExp('^' + p.replace(/\*/g, '.*') + '$');
      if (re.test(normalized)) return true;
    }
  }
  return false;
}

function copyRecursive(src, dest, relativeBase, distignore) {
  if (!fs.existsSync(src)) return;
  const stat = fs.statSync(src);
  const rel = path.relative(relativeBase, src).replace(/\\/g, '/');
  const name = path.basename(src);

  if (isJunkName(name)) return;
  if (shouldIgnoreInTree(rel || name, distignore)) return;

  if (stat.isDirectory()) {
    if (!fs.existsSync(dest)) fs.mkdirSync(dest, { recursive: true });
    for (const child of fs.readdirSync(src)) {
      copyRecursive(path.join(src, child), path.join(dest, child), relativeBase, distignore);
    }
  } else {
    fs.mkdirSync(path.dirname(dest), { recursive: true });
    fs.copyFileSync(src, dest);
  }
}

function pruneJunk(dir) {
  if (!fs.existsSync(dir)) return;
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const ent of entries) {
    const full = path.join(dir, ent.name);
    if (ent.isDirectory()) {
      if (isJunkName(ent.name)) {
        fs.rmSync(full, { recursive: true });
      } else {
        pruneJunk(full);
      }
    } else {
      if (isJunkName(ent.name)) fs.unlinkSync(full);
    }
  }
}

function build() {
  const distignore = readDistignore();
  distignore.push('dist');

  // Clear dist first so output is only the zip
  if (fs.existsSync(DIST)) {
    fs.rmSync(DIST, { recursive: true });
  }
  fs.mkdirSync(PLUGIN_DIST, { recursive: true });

  for (const name of ALLOWED_ROOT) {
    const src = path.join(ROOT, name);
    const dest = path.join(PLUGIN_DIST, name);
    if (!fs.existsSync(src)) continue;
    copyRecursive(src, dest, ROOT, distignore);
  }

  pruneJunk(PLUGIN_DIST);

  const zipPath = path.join(DIST, PLUGIN_SLUG + '.zip');
  const output = fs.createWriteStream(zipPath);
  const archive = archiver('zip', { zlib: { level: 9 } });

  output.on('close', () => {
    const required = [
      'meyvora-speed.php',
      'advanced-cache.php',
      'uninstall.php',
      'readme.txt',
      'includes',
      'admin',
      'admin/views',
      'modules',
      'cli/class-meyvora-speed-cli.php',
      'assets',
      'assets/css/admin.css',
      'assets/js/admin.js',
    ];
    const missing = required.filter(r => {
      const full = path.join(PLUGIN_DIST, r);
      return !fs.existsSync(full);
    });
    if (missing.length) {
      console.warn('Warning: missing in dist: ' + missing.join(', '));
    }
    // Keep only the zip in dist/
    if (fs.existsSync(PLUGIN_DIST)) {
      fs.rmSync(PLUGIN_DIST, { recursive: true });
    }
    console.log('Build complete:');
    console.log('  Zip: ' + zipPath + ' (' + Math.round(archive.pointer() / 1024) + ' KB)');
    console.log('  Install: upload zip to wp-content/plugins/');
  });

  archive.on('error', (err) => { throw err; });
  archive.pipe(output);
  archive.directory(PLUGIN_DIST, PLUGIN_SLUG);
  archive.finalize();
}

build();
