package main

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os"

	gateway "github.com/kefyusuf/netopenx-php/sdk/go"
)

func main() {
	body, err := run(context.Background(), os.Args[1:])
	if err != nil {
		var failure *gateway.Error
		if !errors.As(err, &failure) {
			fmt.Fprintln(os.Stderr, "unexpected gateway client failure")
			os.Exit(1)
		}
		body = failure
	}
	if encodeErr := json.NewEncoder(os.Stdout).Encode(body); encodeErr != nil {
		fmt.Fprintln(os.Stderr, "cannot write gateway result")
		os.Exit(1)
	}
	if err != nil {
		os.Exit(2)
	}
}

func run(ctx context.Context, args []string) (any, error) {
	client, err := gateway.New(os.Getenv("NETOPENX_GATEWAY_URL"), os.Getenv("NETOPENX_GATEWAY_TOKEN"))
	if err != nil {
		return nil, err
	}
	switch {
	case len(args) == 1 && args[0] == "health":
		return client.Health(ctx)
	case len(args) == 3 && args[0] == "stock":
		return client.Stock(ctx, args[1], args[2])
	default:
		return nil, &gateway.Error{Code: "invalid_input"}
	}
}
