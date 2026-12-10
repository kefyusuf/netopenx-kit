// Package gateway reads the local synthetic NetOpenX gateway and offers a
// separate local OrderLabClient for simulated order submission and reconciliation.
// It does not implement the vendor REST protocol or support remote hosts.
package gateway

import (
	"bytes"
	"context"
	"encoding/json"
	"io"
	"mime"
	"net"
	"net/http"
	"regexp"
	"strconv"
	"time"
	"unicode/utf8"
)

const maxBodyBytes = 16 * 1024

var (
	basePattern     = regexp.MustCompile(`^http://127\.0\.0\.1:([1-9][0-9]{0,4})\z`)
	tokenPattern    = regexp.MustCompile(`^[A-Za-z0-9_-]{0,64}\z`)
	idPattern       = regexp.MustCompile(`^[A-Z0-9][A-Z0-9_-]{0,63}\z`)
	quantityPattern = regexp.MustCompile(`^(0|[1-9][0-9]{0,17})\.[0-9]{3}\z`)
)

const timestampLayout = "2006-01-02T15:04:05Z"

// Error is a stable gateway or transport failure code.
type Error struct {
	Code string `json:"code"`
}

func (e *Error) Error() string { return e.Code }

// Health reports gateway readiness, not ERP health.
type Health struct {
	Status    string `json:"status"`
	Component string `json:"component"`
}

// Stock preserves the fixed three-decimal quantity as text.
type Stock struct {
	SKU               string `json:"sku"`
	Warehouse         string `json:"warehouse"`
	Unit              string `json:"unit"`
	AvailableQuantity string `json:"available_quantity"`
	ObservedAt        string `json:"observed_at"`
}

// Client is a reusable loopback-only gateway consumer.
type Client struct {
	baseURL string
	token   string
	http    *http.Client
}

// New creates a client for read-only synthetic gateway endpoints.
func New(baseURL, token string) (*Client, error) {
	m := basePattern.FindStringSubmatch(baseURL)
	if m == nil || !tokenPattern.MatchString(token) {
		return nil, &Error{Code: "invalid_config"}
	}
	port, _ := strconv.Atoi(m[1])
	if port > 65535 {
		return nil, &Error{Code: "invalid_config"}
	}
	dialer := &net.Dialer{Timeout: 450 * time.Millisecond}
	transport := &http.Transport{
		DialContext:        dialer.DialContext,
		DisableKeepAlives:  true,
		DisableCompression: true,
	}
	client := &http.Client{
		Transport: transport,
		Timeout:   1500 * time.Millisecond,
		CheckRedirect: func(_ *http.Request, _ []*http.Request) error {
			return http.ErrUseLastResponse
		},
	}
	return &Client{baseURL: baseURL, token: token, http: client}, nil
}

func (c *Client) Health(ctx context.Context) (Health, error) {
	var out Health
	if err := c.get(ctx, "/v1/health", false, &out, "status", "component"); err != nil {
		return Health{}, err
	}
	if out.Status != "ok" || out.Component != "gateway" {
		return Health{}, &Error{Code: "invalid_response"}
	}
	return out, nil
}

func (c *Client) Stock(ctx context.Context, sku, warehouse string) (Stock, error) {
	if !idPattern.MatchString(sku) || !idPattern.MatchString(warehouse) {
		return Stock{}, &Error{Code: "invalid_input"}
	}
	var out Stock
	path := "/v1/catalog/items/" + sku + "/warehouses/" + warehouse + "/stock"
	if err := c.get(ctx, path, true, &out, "sku", "warehouse", "unit", "available_quantity", "observed_at"); err != nil {
		return Stock{}, err
	}
	observed, err := time.Parse(timestampLayout, out.ObservedAt)
	if out.SKU != sku || out.Warehouse != warehouse || !idPattern.MatchString(out.Unit) ||
		!quantityPattern.MatchString(out.AvailableQuantity) || err != nil || observed.Format(timestampLayout) != out.ObservedAt {
		return Stock{}, &Error{Code: "invalid_response"}
	}
	return out, nil
}

func (c *Client) get(ctx context.Context, path string, protected bool, dest any, expectedFields ...string) error {
	res, err := c.request(ctx, http.MethodGet, path, protected, nil, maxBodyBytes, gatewayErrors)
	if err != nil {
		return err
	}
	return res.decode(dest, expectedFields...)
}

var gatewayErrors = map[int]string{
	400: "invalid_input", 401: "unauthenticated", 404: "not_found", 503: "upstream_unavailable",
}

type jsonResponse struct {
	raw   []byte
	shape map[string]json.RawMessage
}

func (c *Client) request(ctx context.Context, method, path string, protected bool, body []byte, limit int64, codes map[int]string) (jsonResponse, error) {
	invalid := &Error{Code: "invalid_response"}
	var content io.Reader
	if body != nil {
		content = bytes.NewReader(body)
	}
	req, err := http.NewRequestWithContext(ctx, method, c.baseURL+path, content)
	if err != nil {
		return jsonResponse{}, &Error{Code: "invalid_input"}
	}
	req.Header.Set("Accept", "application/json")
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
		req.GetBody = nil // Never make an order POST replayable by the transport.
	}
	if protected && c.token != "" {
		req.Header.Set("Authorization", "Bearer "+c.token)
	}
	res, err := c.http.Do(req)
	if err != nil {
		return jsonResponse{}, &Error{Code: "unreachable"}
	}
	defer res.Body.Close()
	media, _, err := mime.ParseMediaType(res.Header.Get("Content-Type"))
	if err != nil || media != "application/json" {
		return jsonResponse{}, invalid
	}
	raw, err := io.ReadAll(io.LimitReader(res.Body, limit+1))
	if err != nil {
		return jsonResponse{}, &Error{Code: "unreachable"}
	}
	if int64(len(raw)) > limit || !utf8.Valid(raw) {
		return jsonResponse{}, invalid
	}
	var shape map[string]json.RawMessage
	if err := json.Unmarshal(raw, &shape); err != nil || shape == nil {
		return jsonResponse{}, invalid
	}
	if res.StatusCode != http.StatusOK {
		var code string
		want := codes[res.StatusCode]
		if want == "" || len(shape) != 1 || json.Unmarshal(shape["code"], &code) != nil || code != want {
			return jsonResponse{}, invalid
		}
		return jsonResponse{}, &Error{Code: code}
	}
	return jsonResponse{raw: raw, shape: shape}, nil
}

func (r jsonResponse) hasFields(expectedFields ...string) bool {
	if len(r.shape) != len(expectedFields) {
		return false
	}
	for _, key := range expectedFields {
		if value, ok := r.shape[key]; !ok || (key != "barcode" && string(value) == "null") {
			return false
		}
	}
	return true
}

func (r jsonResponse) decode(dest any, expectedFields ...string) error {
	if !r.hasFields(expectedFields...) {
		return &Error{Code: "invalid_response"}
	}
	decoder := json.NewDecoder(bytes.NewReader(r.raw))
	decoder.DisallowUnknownFields()
	if decoder.Decode(dest) != nil {
		return &Error{Code: "invalid_response"}
	}
	return nil
}
