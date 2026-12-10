package gateway_test

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

const stockJSON = `{"sku":"DEMO-SKU","warehouse":"W1","unit":"ADET","available_quantity":"9007199254740993.001","observed_at":"2026-12-10T00:00:00Z"}`

func assertCode(t *testing.T, err error, want string) {
	t.Helper()
	var e *gateway.Error
	if !errors.As(err, &e) || e.Code != want {
		t.Fatalf("error = %v, want %s", err, want)
	}
}

func TestHealthAndStock(t *testing.T) {
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/v1/health":
			if r.Header.Get("Authorization") != "" {
				t.Error("health must not send bearer")
			}
			fmt.Fprint(w, `{"status":"ok","component":"gateway"}`)
		case "/v1/catalog/items/DEMO-SKU/warehouses/W1/stock":
			if r.Header.Get("Authorization") != "Bearer demo-a" {
				t.Error("stock did not send demo bearer")
			}
			fmt.Fprint(w, stockJSON)
		default:
			t.Errorf("unrecognized path %s", r.URL.Path)
			w.WriteHeader(404)
		}
	}))
	defer s.Close()
	client, err := gateway.New(s.URL, "demo-a")
	if err != nil {
		t.Fatal(err)
	}
	if h, err := client.Health(context.Background()); err != nil || h.Component != "gateway" {
		t.Fatalf("health = %+v, %v", h, err)
	}
	got, err := client.Stock(context.Background(), "DEMO-SKU", "W1")
	if err != nil || got.AvailableQuantity != "9007199254740993.001" {
		t.Fatalf("stock = %+v, %v", got, err)
	}
}

func TestStockErrors(t *testing.T) {
	for _, tc := range []struct {
		name   string
		status int
		body   string
		want   string
	}{
		{"scope", 404, `{"code":"not_found"}`, "not_found"},
		{"upstream", 503, `{"code":"upstream_unavailable"}`, "upstream_unavailable"},
		{"numeric quantity", 200, strings.Replace(stockJSON, `"9007199254740993.001"`, "0", 1), "invalid_response"},
		{"mismatched SKU", 200, strings.Replace(stockJSON, "DEMO-SKU", "OTHER", 1), "invalid_response"},
		{"noncanonical date", 200, strings.Replace(stockJSON, "12-10", "02-30", 1), "invalid_response"},
		{"oversize", 200, strings.Repeat(" ", 16385) + stockJSON, "invalid_response"},
		{"misleading zero", 503, `{"code":"upstream_unavailable","available_quantity":"0.000"}`, "invalid_response"},
	} {
		t.Run(tc.name, func(t *testing.T) {
			s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
				w.Header().Set("Content-Type", "application/json")
				w.WriteHeader(tc.status)
				fmt.Fprint(w, tc.body)
			}))
			defer s.Close()
			c, err := gateway.New(s.URL, "demo-a")
			if err != nil {
				t.Fatal(err)
			}
			_, err = c.Stock(context.Background(), "DEMO-SKU", "W1")
			assertCode(t, err, tc.want)
		})
	}
}

func TestLoopbackAndCancellation(t *testing.T) {
	for _, u := range []string{"https://127.0.0.1:8747", "http://localhost:8747", "http://127.0.0.1:70000", "http://127.0.0.1:8747/"} {
		_, err := gateway.New(u, "")
		assertCode(t, err, "invalid_config")
	}
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/v1/health" {
			t.Error("redirect was followed")
			return
		}
		http.Redirect(w, r, "/unexpected", http.StatusFound)
	}))
	defer s.Close()
	c, err := gateway.New(s.URL, "")
	if err != nil {
		t.Fatal(err)
	}
	_, err = c.Health(context.Background())
	assertCode(t, err, "invalid_response")
	ctx, cancel := context.WithTimeout(context.Background(), time.Millisecond)
	defer cancel()
	<-ctx.Done()
	_, err = c.Health(ctx)
	assertCode(t, err, "unreachable")
}
