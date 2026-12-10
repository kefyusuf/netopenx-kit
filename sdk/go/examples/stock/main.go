package main

import (
	"context"
	"fmt"
	"log"
	"os"

	gateway "github.com/kefyusuf/netopenx-kit/sdk/go"
)

func main() {
	client, err := gateway.New(os.Getenv("NETOPENX_GATEWAY_URL"), os.Getenv("NETOPENX_GATEWAY_TOKEN"))
	if err != nil {
		log.Fatal(err)
	}
	stock, err := client.Stock(context.Background(), "DEMO-SKU", "EXACT")
	if err != nil {
		log.Fatal(err)
	}
	fmt.Printf("%s %s\n", stock.AvailableQuantity, stock.Unit)
}
