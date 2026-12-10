package gateway_test

import (
	"context"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

const catalogJSON = `{"sku":"DEMO-SKU","name":"Örnek ürün","barcode":"0123456789012","unit":"ADET","active":true,"attributes":{"color":"Blue"}}`
const quoteJSON = `{"sku":"DEMO-SKU","quantity":10,"min_quantity":10,"unit":"ADET","unit_price_minor":"9007199254740993","currency":"TRY","vat_basis_points":2000,"vat_included":false,"effective_at":"2020-01-01T00:00:00Z","valid_until":"2099-01-01T00:00:00Z"}`

func TestProductAndPrice(t *testing.T) {
	s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != "GET" || r.Header.Get("Authorization") != "Bearer demo-a" {
			t.Error("unexpected request")
		}
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/v1/catalog/items/DEMO-SKU":
			fmt.Fprint(w, catalogJSON)
		case "/v1/catalog/items/DEMO-SKU/price/10":
			fmt.Fprint(w, quoteJSON)
		default:
			t.Errorf("unexpected path %s", r.URL.Path)
			w.WriteHeader(404)
		}
	}))
	defer s.Close()
	client, err := gateway.New(s.URL, "demo-a")
	if err != nil {
		t.Fatal(err)
	}
	card, err := client.Product(context.Background(), "DEMO-SKU")
	if err != nil || card.Barcode == nil || *card.Barcode != "0123456789012" {
		t.Fatalf("card = %+v, %v", card, err)
	}
	price, err := client.Price(context.Background(), "DEMO-SKU", 10)
	if err != nil || price.UnitPriceMinor != "9007199254740993" {
		t.Fatalf("price = %+v, %v", price, err)
	}
}

func TestPriceRejectsInvalidResponse(t *testing.T) {
	for _, tc := range []struct{ name, body, code string }{
		{"numeric", strings.Replace(quoteJSON, `"9007199254740993"`, "0", 1), "invalid_response"},
		{"null VAT flag", strings.Replace(quoteJSON, `"vat_included":false`, `"vat_included":null`, 1), "invalid_response"},
		{"null VAT rate", strings.Replace(quoteJSON, `"vat_basis_points":2000`, `"vat_basis_points":null`, 1), "invalid_response"},
		{"tier below requested", strings.Replace(quoteJSON, `"min_quantity":10`, `"min_quantity":11`, 1), "invalid_response"},
		{"expired", strings.Replace(quoteJSON, "2099-01-01", "2021-01-01", 1), "not_found"},
	} {
		t.Run(tc.name, func(t *testing.T) {
			s := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
				w.Header().Set("Content-Type", "application/json")
				fmt.Fprint(w, tc.body)
			}))
			defer s.Close()
			client, err := gateway.New(s.URL, "")
			if err != nil {
				t.Fatal(err)
			}
			_, err = client.Price(context.Background(), "DEMO-SKU", 10)
			assertCode(t, err, tc.code)
		})
	}
}
