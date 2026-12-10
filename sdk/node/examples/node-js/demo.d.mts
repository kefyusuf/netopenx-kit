import type {
  CreditPreview, DealerInsights, DealerOrders, DealerProfile, Health, PriceQuote, Product, Stock,
} from '../../index.js';
import type { ReconciliationResult } from '../../order-lab.js';

export type DemoResult = Health | Product | Stock | PriceQuote | DealerOrders | DealerInsights |
  DealerProfile | CreditPreview | ReconciliationResult;

export declare function runDemo(
  args: readonly string[], env?: Readonly<Record<string, string | undefined>>,
): Promise<DemoResult>;
