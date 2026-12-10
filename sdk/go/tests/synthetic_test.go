package gateway_test

import (
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

func serveJSON(w http.ResponseWriter, status int, body string) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	fmt.Fprint(w, body)
}

const profileJSON = `{"dealer_id":"BAYI-A","account_code":"ACC-A","display_name":"Örnek bayi","active":false,"payment_terms_code":"NET30"}`
const previewJSON = `{"status":"eligible","reason":"within_limit","write_authorized":false,"policy_version":"demo-risk-v1","currency":"TRY","gross_minor":"0","available_credit_minor":"9007199254740993"}`

func TestDealerProfileAndCreditPreview(t *testing.T) {
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodGet || r.Header.Get("Authorization") != "Bearer demo-a" {
			t.Errorf("unexpected method or authorization: %s %q", r.Method, r.Header.Get("Authorization"))
		}
		switch r.URL.Path {
		case "/v1/dealer/profile":
			serveJSON(w, 200, profileJSON)
		case "/v1/dealer/credit-preview/DEMO-SKU/1/W1":
			serveJSON(w, 200, previewJSON)
		case "/v1/dealer/credit-preview/DEMO-SKU/2/W1":
			serveJSON(w, 200, `{"status":"denied","reason":"insufficient_stock","write_authorized":false,"policy_version":"demo-risk-v1"}`)
		default:
			t.Errorf("unexpected path %q", r.URL.Path)
			serveJSON(w, 404, `{"code":"not_found"}`)
		}
	}))
	defer s.Close()
	c, err := gateway.New(s.URL, "demo-a")
	if err != nil {
		t.Fatal(err)
	}
	profile, err := c.DealerProfile(t.Context())
	if err != nil || profile.DealerID != "BAYI-A" || profile.Active {
		t.Fatalf("profile = %+v, %v", profile, err)
	}
	preview, err := c.CreditPreview(t.Context(), "DEMO-SKU", 1, "W1")
	if err != nil || preview.WriteAuthorized || preview.GrossMinor != "0" || preview.AvailableCreditMinor != "9007199254740993" {
		t.Fatalf("preview = %+v, %v", preview, err)
	}
	preview, err = c.CreditPreview(t.Context(), "DEMO-SKU", 2, "W1")
	if err != nil || preview.Status != "denied" || preview.Reason != "insufficient_stock" {
		t.Fatalf("preview = %+v, %v", preview, err)
	}
	raw, err := json.Marshal(preview)
	if err != nil || strings.Contains(string(raw), "gross_minor") || !strings.Contains(string(raw), `"write_authorized":false`) {
		t.Fatalf("denial JSON = %s, %v", raw, err)
	}
	_, err = c.CreditPreview(t.Context(), "DEMO-SKU", 1000001, "W1")
	assertCode(t, err, "invalid_input")
	_, err = c.CreditPreview(t.Context(), "DEMO-SKU", 1, "../W1")
	assertCode(t, err, "invalid_input")
}

func TestRejectMalformedPreview(t *testing.T) {
	for _, tc := range []struct{ name, target, replacement string }{
		{"cannot authorize write", `:false`, `:true`},
		{"null write flag", `:false`, `:null`},
		{"missing write flag", `"write_authorized":false,`, ""},
		{"number not text", `"9007199254740993"`, `9007199254740993`},
		{"unexpected currency", `"TRY"`, `"USD"`},
		{"invalid policy version", `"demo-risk-v1"`, `"demo-risk-v0"`},
		{"inconsistent status and reason", `"eligible"`, `"denied"`},
		{"unexpected field", `}`, `,"dealer_id":"BAYI-A"}`},
	} {
		t.Run(tc.name, func(t *testing.T) {
			s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
				serveJSON(w, 200, strings.Replace(previewJSON, tc.target, tc.replacement, 1))
			}))
			defer s.Close()
			c, err := gateway.New(s.URL, "demo-b")
			if err != nil {
				t.Fatal(err)
			}
			_, err = c.CreditPreview(t.Context(), "DEMO-SKU", 1, "W1")
			assertCode(t, err, "invalid_response")
		})
	}
}

func TestOrderLabSubmitAndReconcile(t *testing.T) {
	order := gateway.SyntheticOrder{Reference: "REF-1", SKU: "DEMO-SKU", Quantity: 3, Warehouse: "W1"}
	var requests atomic.Int32
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requests.Add(1)
		if r.Header.Get("Authorization") != "Bearer demo-b" || r.Header.Get("Accept") != "application/json" {
			t.Error("order lab did not send explicit demo authorization and JSON accept")
		}
		switch r.Method + " " + r.URL.Path {
		case "POST /v1/simulation/orders":
			var got gateway.SyntheticOrder
			if r.Header.Get("Content-Type") != "application/json" || json.NewDecoder(r.Body).Decode(&got) != nil || got != order {
				t.Errorf("order = %+v", got)
			}
			serveJSON(w, 200, `{"status":"accepted","document":"SIM-1234567890abcdef"}`)
		case "GET /v1/simulation/orders/REF-1":
			serveJSON(w, 200, `{"status":"accepted","document":"SIM-1234567890abcdef"}`)
		case "GET /v1/simulation/orders/MISSING":
			serveJSON(w, 200, `{"status":"no_local_record"}`)
		default:
			t.Errorf("unexpected method and path: %s %s", r.Method, r.URL.Path)
			serveJSON(w, 404, `{"code":"not_found"}`)
		}
	}))
	defer s.Close()
	c, err := gateway.NewOrderLab(s.URL, "demo-b")
	if err != nil {
		t.Fatal(err)
	}
	before, err := c.Submit(t.Context(), order)
	if err != nil || before.Status != "accepted" || before.Document != "SIM-1234567890abcdef" {
		t.Fatalf("submit = %+v, %v", before, err)
	}
	after, err := c.Reconcile(t.Context(), order.Reference)
	if err != nil || before != after {
		t.Fatalf("reconcile = %+v, %v", after, err)
	}
	missing, err := c.Reconcile(t.Context(), "MISSING")
	if err != nil || missing.Status != "no_local_record" {
		t.Fatalf("missing = %+v, %v", missing, err)
	}
	order.Quantity = 1001
	_, err = c.Submit(t.Context(), order)
	assertCode(t, err, "invalid_input")
	_, err = c.Reconcile(t.Context(), "../REF-1")
	assertCode(t, err, "invalid_input")
	if requests.Load() != 3 {
		t.Fatalf("requests = %d, want 3", requests.Load())
	}
}

func TestOrderLabNeverRetriesUncertainResponses(t *testing.T) {
	for _, tc := range []struct {
		name       string
		status     int
		body, want string
	}{
		{"redirect", 307, `{"status":"accepted","document":"SIM-1234567890abcdef"}`, "unknown"},
		{"invalid document", 200, `{"status":"accepted","document":"LIVE-123"}`, "unknown"},
		{"unexpected response field", 200, `{"status":"accepted","document":"SIM-1234567890abcdef","reason":null}`, "unknown"},
		{"not found is not submission outcome", 200, `{"status":"no_local_record"}`, "unknown"},
		{"oversize", 200, strings.Repeat(" ", 4097) + `{"status":"denied","reason":"insufficient_stock"}`, "unknown"},
		{"typed admission bootstrap failure", 503, `{"code":"upstream_unavailable"}`, "upstream_unavailable"},
	} {
		t.Run(tc.name, func(t *testing.T) {
			var requests atomic.Int32
			s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
				requests.Add(1)
				if r.URL.Path != "/v1/simulation/orders" {
					t.Errorf("unexpected path %q", r.URL.Path)
				}
				w.Header().Set("Location", "/unexpected")
				serveJSON(w, tc.status, tc.body)
			}))
			defer s.Close()
			c, err := gateway.NewOrderLab(s.URL, "demo-a")
			if err != nil {
				t.Fatal(err)
			}
			out, err := c.Submit(t.Context(), gateway.SyntheticOrder{Reference: "REF-1", SKU: "DEMO-SKU", Quantity: 1, Warehouse: "W1"})
			if tc.want == "unknown" {
				if err != nil || out.Status != "unknown" || out.Reason != "reconcile_required" {
					t.Fatalf("submit = %+v, %v", out, err)
				}
			} else {
				assertCode(t, err, tc.want)
			}
			if requests.Load() != 1 {
				t.Fatalf("requests = %d, want 1", requests.Load())
			}
		})
	}
}

func TestOrderLabReconcileAfterLostResponse(t *testing.T) {
	var submissions atomic.Int32
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.Method + " " + r.URL.Path {
		case "POST /v1/simulation/orders":
			submissions.Add(1)
			conn, _, err := w.(http.Hijacker).Hijack()
			if err != nil {
				t.Error(err)
				return
			}
			conn.Close()
		case "GET /v1/simulation/orders/REF-1":
			serveJSON(w, 200, `{"status":"accepted","document":"SIM-1234567890abcdef"}`)
		default:
			t.Errorf("unexpected method and path: %s %s", r.Method, r.URL.Path)
			serveJSON(w, 404, `{"code":"not_found"}`)
		}
	}))
	defer s.Close()
	c, err := gateway.NewOrderLab(s.URL, "demo-a")
	if err != nil {
		t.Fatal(err)
	}
	order := gateway.SyntheticOrder{Reference: "REF-1", SKU: "DEMO-SKU", Quantity: 1, Warehouse: "W1"}
	out, err := c.Submit(t.Context(), order)
	if err != nil || out.Status != "unknown" || out.Reason != "reconcile_required" {
		t.Fatalf("submit = %+v, %v", out, err)
	}
	out, err = c.Reconcile(t.Context(), order.Reference)
	if err != nil || out.Status != "accepted" || submissions.Load() != 1 {
		t.Fatalf("reconcile = %+v, %v; submissions = %d", out, err, submissions.Load())
	}
}

func TestOrderLabRestrictsEndpointAndCredentials(t *testing.T) {
	for _, configs := range [][2]string{
		{"http://localhost:8748", "demo-a"}, {"http://127.0.0.1:8748/", "demo-a"},
		{"http://127.0.0.1:70000", "demo-a"}, {"http://127.0.0.1:8748", ""},
		{"http://127.0.0.1:8748", "gateway-token"}, {"http://127.0.0.1:8748", "demo-a\n"},
	} {
		_, err := gateway.NewOrderLab(configs[0], configs[1])
		assertCode(t, err, "invalid_config")
	}
}
