import { GatewayError } from '../../index.js';
import { runDemo, type DemoResult } from '../node-js/demo.mjs';

try {
  const result: DemoResult = await runDemo(process.argv.slice(2));
  console.log(JSON.stringify(result));
} catch (error: unknown) {
  console.log(JSON.stringify({ code: error instanceof GatewayError ? error.code : 'unexpected_error' }));
  process.exitCode = 2;
}
