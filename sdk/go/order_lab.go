package gateway

import (
	"context"
	"encoding/json"
	"net/http"
	"regexp"
	"time"
)

const orderLabPath = "/v1/simulation/orders"
const maxOrderLabBodyBytes = 4 * 1024

var (
	syntheticDocument = regexp.MustCompile(`^SIM-[a-f0-9]{16}\z`)
	orderReason       = regexp.MustCompile(`^[a-z][a-z_0-9]{0,63}\z`)
	orderLabErrors    = map[int]string{
		400: "invalid_input", 401: "unauthenticated", 404: "not_found",
		405: "method_not_allowed", 413: "payload_too_large", 415: "unsupported_media_type",
		503: "upstream_unavailable",
	}
)

// SyntheticOrder is an input for the local order lab, never a real ERP order.
type SyntheticOrder struct {
	Reference string `json:"reference"`
	SKU       string `json:"sku"`
	Quantity  int    `json:"quantity"`
	Warehouse string `json:"warehouse"`
}

// OrderOutcome is a synthetic domain result. For unknown, reconcile the same reference.
type OrderOutcome struct {
	Status   string `json:"status"`
	Reason   string `json:"reason,omitempty"`
	Document string `json:"document,omitempty"`
}

// OrderLabClient talks to the separately enabled local order lab.
type OrderLabClient struct {
	client *Client
}

// NewOrderLab requires an explicit HTTP 127.0.0.1:port and a synthetic lab token.
func NewOrderLab(baseURL, token string) (*OrderLabClient, error) {
	if token != "demo-a" && token != "demo-b" {
		return nil, &Error{Code: "invalid_config"}
	}
	client, err := New(baseURL, token)
	if err != nil {
		return nil, err
	}
	client.http.Timeout = 3 * time.Second
	return &OrderLabClient{client: client}, nil
}

// Submit sends one attempt. Ambiguous responses become unknown, never a retry.
func (c *OrderLabClient) Submit(ctx context.Context, order SyntheticOrder) (OrderOutcome, error) {
	if !idPattern.MatchString(order.Reference) || !idPattern.MatchString(order.SKU) ||
		!idPattern.MatchString(order.Warehouse) || order.Quantity < 1 || order.Quantity > 1000 {
		return OrderOutcome{}, &Error{Code: "invalid_input"}
	}
	body, err := json.Marshal(order)
	if err != nil {
		return OrderOutcome{}, &Error{Code: "invalid_input"}
	}
	out, err := c.send(ctx, http.MethodPost, orderLabPath, body)
	if failure, ok := err.(*Error); ok && (failure.Code == "unreachable" || failure.Code == "invalid_response") {
		return OrderOutcome{Status: "unknown", Reason: "reconcile_required"}, nil
	}
	return out, err
}

// Reconcile looks up the original reference under the same synthetic dealer.
func (c *OrderLabClient) Reconcile(ctx context.Context, reference string) (OrderOutcome, error) {
	if !idPattern.MatchString(reference) {
		return OrderOutcome{}, &Error{Code: "invalid_input"}
	}
	return c.send(ctx, http.MethodGet, orderLabPath+"/"+reference, nil)
}

func (c *OrderLabClient) send(ctx context.Context, method, path string, body []byte) (OrderOutcome, error) {
	res, err := c.client.request(ctx, method, path, true, body, maxOrderLabBodyBytes, orderLabErrors)
	if err != nil {
		return OrderOutcome{}, err
	}
	var out OrderOutcome
	invalid := &Error{Code: "invalid_response"}
	if json.Unmarshal(res.raw, &out) != nil {
		return OrderOutcome{}, invalid
	}
	switch out.Status {
	case "accepted":
		if res.hasFields("status", "document") && syntheticDocument.MatchString(out.Document) {
			return out, nil
		}
	case "no_local_record":
		if method == http.MethodGet && res.hasFields("status") {
			return out, nil
		}
	case "unknown":
		if res.hasFields("status", "reason") && out.Reason == "reconcile_required" {
			return out, nil
		}
	case "denied", "review_required", "conflict":
		if res.hasFields("status", "reason") && orderReason.MatchString(out.Reason) {
			return out, nil
		}
	}
	return OrderOutcome{}, invalid
}
