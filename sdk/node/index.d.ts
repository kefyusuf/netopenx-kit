export type Health = { status: 'ok'; component: 'gateway' };
export type Stock = {
  sku: string;
  warehouse: string;
  unit: string;
  /** Fixed three-decimal quantity; preserve as text. */
  available_quantity: string;
  observed_at: string;
};
export type ErrorResult = { code: string };
export class GatewayError extends Error {
  readonly code: string;
  constructor(code: string);
}
export class GatewayClient {
  constructor(baseUrl: string, token?: string);
  health(): Promise<Health>;
  stock(sku: string, warehouse: string): Promise<Stock>;
}
export function runGatewayCommand(
  args: readonly string[], url: string, token?: string,
): Promise<[0, Health | Stock] | [2, ErrorResult]>;
