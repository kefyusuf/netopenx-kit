export type SyntheticOrder = {
  reference: string;
  sku: string;
  quantity: number;
  warehouse: string;
};

export type SubmissionResult =
  | { status: 'accepted'; document: string }
  | { status: 'unknown'; reason: 'reconcile_required' }
  | { status: 'conflict' | 'denied' | 'review_required'; reason: string };

export type ReconciliationResult = SubmissionResult | { status: 'no_local_record' };

export class OrderLabClient {
  constructor(url: string, token: 'demo-a' | 'demo-b');
  submit(order: SyntheticOrder): Promise<SubmissionResult>;
  reconcile(reference: string): Promise<ReconciliationResult>;
}
