package gateway

import (
	"context"
	"regexp"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"
)

var (
	barcodePattern   = regexp.MustCompile(`^[0-9]{1,32}\z`)
	attributePattern = regexp.MustCompile(`^[a-z][a-z0-9_-]{0,31}\z`)
	currencyPattern  = regexp.MustCompile(`^[A-Z]{3}\z`)
	amountPattern    = regexp.MustCompile(`^(0|[1-9][0-9]{0,17})\z`)
)

// Product includes catalog metadata; inventory is read separately.
type Product struct {
	SKU        string            `json:"sku"`
	Name       string            `json:"name"`
	Barcode    *string           `json:"barcode"`
	Unit       string            `json:"unit"`
	Active     bool              `json:"active"`
	Attributes map[string]string `json:"attributes"`
}

// PriceQuote is a dealer-scoped price, not permission to place an order.
type PriceQuote struct {
	SKU            string `json:"sku"`
	Quantity       int    `json:"quantity"`
	MinQuantity    int    `json:"min_quantity"`
	Unit           string `json:"unit"`
	UnitPriceMinor string `json:"unit_price_minor"`
	Currency       string `json:"currency"`
	VATBasisPoints int    `json:"vat_basis_points"`
	VATIncluded    bool   `json:"vat_included"`
	EffectiveAt    string `json:"effective_at"`
	ValidUntil     string `json:"valid_until"`
}

func validText(value string) bool {
	return strings.TrimSpace(value) != "" && utf8.RuneCountInString(value) <= 200
}

func (c *Client) Product(ctx context.Context, sku string) (Product, error) {
	if !idPattern.MatchString(sku) {
		return Product{}, &Error{Code: "invalid_input"}
	}
	var out Product
	if err := c.get(ctx, "/v1/catalog/items/"+sku, true, &out, "sku", "name", "barcode", "unit", "active", "attributes"); err != nil {
		return Product{}, err
	}
	invalid := &Error{Code: "invalid_response"}
	if out.SKU != sku || !validText(out.Name) || !idPattern.MatchString(out.Unit) ||
		(out.Barcode != nil && !barcodePattern.MatchString(*out.Barcode)) || out.Attributes == nil || len(out.Attributes) > 16 {
		return Product{}, invalid
	}
	for key, value := range out.Attributes {
		if !attributePattern.MatchString(key) || !validText(value) {
			return Product{}, invalid
		}
	}
	return out, nil
}

func canonicalTime(value string) (time.Time, bool) {
	parsed, err := time.Parse(timestampLayout, value)
	return parsed, err == nil && parsed.Format(timestampLayout) == value
}

func (c *Client) Price(ctx context.Context, sku string, quantity int) (PriceQuote, error) {
	if !idPattern.MatchString(sku) || quantity < 1 || quantity > 1000000 {
		return PriceQuote{}, &Error{Code: "invalid_input"}
	}
	var out PriceQuote
	path := "/v1/catalog/items/" + sku + "/price/" + strconv.Itoa(quantity)
	if err := c.get(ctx, path, true, &out, "sku", "quantity", "min_quantity", "unit", "unit_price_minor", "currency",
		"vat_basis_points", "vat_included", "effective_at", "valid_until"); err != nil {
		return PriceQuote{}, err
	}
	effective, effectiveOK := canonicalTime(out.EffectiveAt)
	until, untilOK := canonicalTime(out.ValidUntil)
	if out.SKU != sku || out.Quantity != quantity || out.MinQuantity < 1 || out.MinQuantity > quantity ||
		!idPattern.MatchString(out.Unit) || !amountPattern.MatchString(out.UnitPriceMinor) || !currencyPattern.MatchString(out.Currency) ||
		out.VATBasisPoints < 0 || out.VATBasisPoints > 10000 || !effectiveOK || !untilOK || !effective.Before(until) {
		return PriceQuote{}, &Error{Code: "invalid_response"}
	}
	now := time.Now()
	if now.Before(effective) || !now.Before(until) {
		return PriceQuote{}, &Error{Code: "not_found"}
	}
	return out, nil
}
