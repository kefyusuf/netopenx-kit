package main

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"strconv"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

func main() {
	result, err := run(context.Background(), os.Args[1:])
	if err != nil {
		var failure *gateway.Error
		if !errors.As(err, &failure) {
			fmt.Fprintln(os.Stderr, "unexpected synthetic client failure")
			os.Exit(1)
		}
		result = failure
	}
	if encodeErr := json.NewEncoder(os.Stdout).Encode(result); encodeErr != nil {
		fmt.Fprintln(os.Stderr, "cannot write synthetic result")
		os.Exit(1)
	}
	if err != nil {
		os.Exit(2)
	}
}

func run(ctx context.Context, args []string) (any, error) {
	invalid := &gateway.Error{Code: "invalid_input"}
	if len(args) == 0 {
		return nil, invalid
	}
	switch args[0] {
	case "submit":
		if len(args) != 5 {
			return nil, invalid
		}
		quantity, ok := readQuantity(args[3])
		if !ok {
			return nil, invalid
		}
		lab, err := orderLab()
		if err != nil {
			return nil, err
		}
		order := gateway.SyntheticOrder{Reference: args[1], SKU: args[2], Quantity: quantity, Warehouse: args[4]}
		return lab.Submit(ctx, order)
	case "reconcile":
		if len(args) != 2 {
			return nil, invalid
		}
		lab, err := orderLab()
		if err != nil {
			return nil, err
		}
		return lab.Reconcile(ctx, args[1])
	}

	client, err := gateway.New(os.Getenv("NETOPENX_GATEWAY_URL"), os.Getenv("NETOPENX_GATEWAY_TOKEN"))
	if err != nil {
		return nil, err
	}
	switch {
	case len(args) == 1 && args[0] == "health":
		return client.Health(ctx)
	case len(args) == 2 && args[0] == "catalog":
		return client.Product(ctx, args[1])
	case len(args) == 3 && args[0] == "stock":
		return client.Stock(ctx, args[1], args[2])
	case len(args) == 3 && args[0] == "price":
		if quantity, ok := readQuantity(args[2]); ok {
			return client.Price(ctx, args[1], quantity)
		}
	case len(args) == 4 && args[0] == "orders":
		return client.Orders(ctx, args[1], args[2], args[3])
	case len(args) == 4 && args[0] == "insights":
		return client.Insights(ctx, args[1], args[2], args[3])
	case len(args) == 1 && args[0] == "profile":
		return client.DealerProfile(ctx)
	case len(args) == 4 && args[0] == "credit-preview":
		if quantity, ok := readQuantity(args[2]); ok {
			return client.CreditPreview(ctx, args[1], quantity, args[3])
		}
	}
	return nil, invalid
}

func orderLab() (*gateway.OrderLabClient, error) {
	return gateway.NewOrderLab(os.Getenv("NETOPENX_ORDER_LAB_URL"), os.Getenv("NETOPENX_ORDER_LAB_TOKEN"))
}

func readQuantity(value string) (int, bool) {
	quantity, err := strconv.Atoi(value)
	return quantity, err == nil && quantity > 0 && strconv.Itoa(quantity) == value
}
