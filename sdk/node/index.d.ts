export type Health = { status: 'ok'; component: 'gateway' };
export type Stock = {
  sku: string;
  warehouse: string;
  unit: string;
  /** Fixed three-decimal quantity; preserve as text. */
  available_quantity: string;
  observed_at: string;
};
export type Product = {
  sku: string;
  name: string;
  barcode: string | null;
  unit: string;
  active: boolean;
  attributes: Record<string, string>;
};
export type PriceQuote = {
  sku: string;
  quantity: number;
  min_quantity: number;
  unit: string;
  /** Exact minor-unit amount, never a JS number. */
  unit_price_minor: string;
  currency: string;
  vat_basis_points: number;
  vat_included: boolean;
  effective_at: string;
  valid_until: string;
};
export type PortalApproval = 'pending' | 'approved' | 'rejected';
export type OrderApprovalFilter = 'all' | PortalApproval;
export type DealerOrder = {
  reference: string;
  date: string;
  portal_approval: PortalApproval;
  erp_approval: 'not_submitted' | PortalApproval;
  fulfillment: 'not_started' | 'partial' | 'delivered';
};
export type DealerOrders = { orders: DealerOrder[] };
export type ErrorResult = { code: string };
export class GatewayError extends Error {
  readonly code: string;
  constructor(code: string);
}
export class GatewayClient {
  constructor(baseUrl: string, token?: string);
  health(): Promise<Health>;
  stock(sku: string, warehouse: string): Promise<Stock>;
  product(sku: string): Promise<Product>;
  price(sku: string, quantity: number): Promise<PriceQuote>;
  orders(from: string, to: string, approval?: OrderApprovalFilter): Promise<DealerOrders>;
}
export function runGatewayCommand(
  args: readonly string[], url: string, token?: string,
): Promise<[0, Health | Stock | Product | PriceQuote] | [2, ErrorResult]>;
