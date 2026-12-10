import { spawn } from 'node:child_process';
import { connect, createServer } from 'node:net';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../../../../', import.meta.url));
function port(name, defaultValue) {
  const raw = process.env[name] ?? defaultValue;
  if (!/^[1-9][0-9]{0,4}$/.test(raw) || Number(raw) > 65535) {
    throw new Error(name + ' must be a valid TCP port.');
  }
  return Number(raw);
}

const gateway = port('NETOPENX_DEMO_GATEWAY_PORT', '8747');
const panel = port('NETOPENX_PANEL_PORT', '8780');
const exposed = port('NETOPENX_DEMO_EDGE_PORT', '8781');
const edgeHost = process.env.NETOPENX_DEMO_EDGE_HOST ?? '127.0.0.1';
if (new Set([gateway, panel, exposed]).size !== 3 || !['127.0.0.1', '0.0.0.0'].includes(edgeHost)) {
  throw new Error('The local demo needs three distinct ports and a valid edge address.');
}

const children = new Set();
const connections = new Set();
let stopping = false;

function stop(status) {
  if (stopping) return;
  stopping = true;
  process.exitCode = status;
  edge.close();
  for (const socket of connections) socket.destroy();
  for (const child of children) child.kill('SIGTERM');
  const deadline = setTimeout(() => {
    for (const child of children) child.kill('SIGKILL');
  }, 2000);
  deadline.unref();
}

function start(command, args, overrides) {
  const child = spawn(command, args, { cwd: root, stdio: 'inherit', env: { ...process.env, ...overrides } });
  children.add(child);
  child.on('error', (error) => {
    console.error('Could not start demo process:', error.message);
    stop(1);
  });
  child.once('exit', () => {
    children.delete(child);
    if (!stopping) {
      console.error('A demo process exited before shutdown.');
      stop(1);
    }
  });
}

function track(socket) {
  connections.add(socket);
  socket.once('close', () => connections.delete(socket));
  socket.setTimeout(5000, () => socket.destroy());
}

// Publish only the panel's original socket. The gateway remains loopback-only
// and the Host header still reaches the panel unchanged.
const edge = createServer((socket) => {
  const upstream = connect(panel, '127.0.0.1');
  track(socket);
  track(upstream);
  socket.once('error', () => upstream.destroy());
  upstream.once('error', () => socket.destroy());
  socket.once('close', () => upstream.destroy());
  upstream.once('close', () => socket.destroy());
  socket.pipe(upstream).pipe(socket);
});
edge.maxConnections = 32;
edge.on('error', (error) => {
  console.error('Could not listen on the demo edge:', error.message);
  stop(1);
});
process.once('SIGTERM', () => stop(0));
process.once('SIGINT', () => stop(0));

start('php', ['-S', '127.0.0.1:' + gateway, '-t', 'sdk/php/services/gateway/public',
  'sdk/php/services/gateway/router.php'], { NETOPENX_PREVIEW_FIXTURE_URL: '', PHP_CLI_SERVER_WORKERS: '' });
start(process.execPath, ['sdk/node/examples/dealer-panel/server.mjs'], {
  NETOPENX_GATEWAY_URL: 'http://127.0.0.1:' + gateway,
  NETOPENX_PANEL_PORT: String(panel),
});
edge.listen(exposed, edgeHost);
