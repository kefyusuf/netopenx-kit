package gateway_test

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

func TestDealerReads(t *testing.T) {
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		if r.Method != "GET" || r.Header.Get("Authorization") != "Bearer demo-a" {
			t.Error("dealer reads must be scoped GETs")
		}
		switch r.URL.Path {
		case "/v1/dealer/orders/2026-12-01/2026-12-10/pending":
			_, _ = w.Write([]byte(`{"orders":[{"reference":"B2B-A-002","date":"2026-12-10","portal_approval":"pending","erp_approval":"not_submitted","fulfillment":"not_started"}]}`))
		case "/v1/dealer/insights/2026-12-01/2026-12-10/TRY":
			_, _ = w.Write([]byte(`{"from":"2026-12-01","to":"2026-12-10","currency":"TRY","opening_minor":"-1","closing_minor":"9007199254740993","total_open_minor":"0","movements":[],"open_documents":[],"top_products":[]}`))
		default:
			t.Errorf("unexpected path: %s", r.URL.Path)
			w.WriteHeader(404)
			_, _ = w.Write([]byte(`{"code":"not_found"}`))
		}
	}))
	defer s.Close()
	client, err := gateway.New(s.URL, "demo-a")
	if err != nil {
		t.Fatal(err)
	}
	ctx := context.Background()
	orders, err := client.Orders(ctx, "2026-12-01", "2026-12-10", "pending")
	if err != nil || len(orders.Orders) != 1 || orders.Orders[0].ERPApproval != "not_submitted" {
		t.Fatalf("orders: %+v %v", orders, err)
	}
	result, err := client.Insights(ctx, "2026-12-01", "2026-12-10", "TRY")
	if err != nil || result.ClosingMinor != "9007199254740993" || result.OpeningMinor != "-1" {
		t.Fatalf("insights: %+v %v", result, err)
	}
	b, _ := json.Marshal(result)
	if !json.Valid(b) {
		t.Fatal("insights must produce valid JSON")
	}
	if _, err := client.Orders(ctx, "2026-02-30", "2026-12-10", "pending"); err == nil {
		t.Fatal("invalid calendar date accepted")
	}
}

func TestDealerReadsRejectMalformedResponse(t *testing.T) {
	cases := []string{
		`{"orders":null}`,
		`{"orders":[{"reference":"B2B-A-002","date":"2026-12-10","portal_approval":"approved","erp_approval":"not_submitted","fulfillment":"not_started"}]}`,
		`{"orders":[{"reference":"B2B-A-002","date":"2026-12-10","portal_approval":"pending","erp_approval":"not_submitted","fulfillment":"not_started","scope":"private"}]}`,
	}
	for _, body := range cases {
		s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			w.Header().Set("Content-Type", "application/json")
			_, _ = w.Write([]byte(body))
		}))
		c, _ := gateway.New(s.URL, "demo-a")
		_, err := c.Orders(context.Background(), "2026-12-01", "2026-12-10", "pending")
		s.Close()
		if e, ok := err.(*gateway.Error); !ok || e.Code != "invalid_response" {
			t.Errorf("got %v for %s", err, body)
		}
	}
}
