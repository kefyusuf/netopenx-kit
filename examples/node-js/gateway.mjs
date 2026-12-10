import { runGatewayCommand } from '../../sdk/node/index.js';

const [exit, body] = await runGatewayCommand(
  process.argv.slice(2), process.env.NETOPENX_GATEWAY_URL ?? '', process.env.NETOPENX_GATEWAY_TOKEN,
);
console.log(JSON.stringify(body));
process.exitCode = exit;
