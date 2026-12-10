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
export type DealerCurrency = 'TRY' | 'USD';
export type DealerInsights = {
  from: string;
  to: string;
  currency: DealerCurrency;
  opening_minor: string;
  closing_minor: string;
  total_open_minor: string;
  movements: { document: string; date: string; debit_minor: string; credit_minor: string; balance_minor: string }[];
  open_documents: { document: string; due_date: string; open_minor: string }[];
  top_products: { sku: string; base_unit: string; net_base_milli: string }[];
};
export type DealerProfile = {
  dealer_id: string;
  account_code: string;
  display_name: string;
  active: boolean;
  payment_terms_code: string;
};
export type CreditPreview = { write_authorized: false; policy_version: string } & (
  | {
      status: 'eligible' | 'denied' | 'review_required';
      reason: 'within_limit' | 'credit_limit_exceeded';
      currency: 'TRY';
      gross_minor: string;
      available_credit_minor: string;
    }
  | { status: 'denied'; reason: 'dealer_inactive' | 'insufficient_stock' }
  | { status: 'indeterminate'; reason: string }
);
export type ErrorResult = { code: string };
export class GatewayError extends Error {
  readonly code: string;
  constructor(code: string);
}
export class GatewayClient {
  constructor(baseUrl: string, token?: string);
  health(): Promise<Health>;
  dealerProfile(): Promise<DealerProfile>;
  creditPreview(sku: string, quantity: number, warehouse: string): Promise<CreditPreview>;
  stock(sku: string, warehouse: string): Promise<Stock>;
  product(sku: string): Promise<Product>;
  price(sku: string, quantity: number): Promise<PriceQuote>;
  orders(from: string, to: string, approval?: OrderApprovalFilter): Promise<DealerOrders>;
  insights(from: string, to: string, currency: DealerCurrency): Promise<DealerInsights>;
}
export function runGatewayCommand(
  args: readonly string[], url: string, token?: string,
): Promise<[0, Health | Stock | Product | PriceQuote] | [2, ErrorResult]>;
