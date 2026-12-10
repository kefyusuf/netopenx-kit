package main

import (
	"context"
	"errors"
	"testing"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

func TestOrderLabNeverFallsBackToGatewayConfiguration(t *testing.T) {
	t.Setenv("NETOPENX_GATEWAY_URL", "http://127.0.0.1:8747")
	t.Setenv("NETOPENX_GATEWAY_TOKEN", "demo-a")
	t.Setenv("NETOPENX_ORDER_LAB_URL", "")
	t.Setenv("NETOPENX_ORDER_LAB_TOKEN", "")
	for _, args := range [][]string{
		{"submit", "TEST", "DEMO-SKU", "1", "W1"},
		{"reconcile", "TEST"},
	} {
		_, err := run(context.Background(), args)
		var failure *gateway.Error
		if !errors.As(err, &failure) || failure.Code != "invalid_config" {
			t.Fatalf("%s: error = %v, want invalid_config", args[0], err)
		}
	}
}
