import { runGatewayCommand } from '../../sdk/node/index.js';
import type { ErrorResult, Health, PriceQuote, Product, Stock } from '../../sdk/node/index.js';

const result: [0, Health | Stock | Product | PriceQuote] | [2, ErrorResult] = await runGatewayCommand(
  process.argv.slice(2), process.env.NETOPENX_GATEWAY_URL ?? '', process.env.NETOPENX_GATEWAY_TOKEN,
);
console.log(JSON.stringify(result[1]));
process.exitCode = result[0];
