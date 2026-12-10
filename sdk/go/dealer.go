package gateway

import (
	"context"
	"regexp"
	"slices"
	"time"
)

var (
	portalApprovals = []string{"pending", "approved", "rejected"}
	fulfillments    = []string{"not_started", "partial", "delivered"}
	signedMinor     = regexp.MustCompile(`^(0|-?[1-9][0-9]{0,17})\z`)
	positiveAmount  = regexp.MustCompile(`^[1-9][0-9]{0,17}\z`)
)

// DealerOrder is a read-only historical order summary, not an admission result.
type DealerOrder struct {
	Reference      string `json:"reference"`
	Date           string `json:"date"`
	PortalApproval string `json:"portal_approval"`
	ERPApproval    string `json:"erp_approval"`
	Fulfillment    string `json:"fulfillment"`
}

type DealerOrders struct {
	Orders []DealerOrder `json:"orders"`
}

// LedgerMovement preserves minor-unit amounts as decimal strings.
type LedgerMovement struct {
	Document     string `json:"document"`
	Date         string `json:"date"`
	DebitMinor   string `json:"debit_minor"`
	CreditMinor  string `json:"credit_minor"`
	BalanceMinor string `json:"balance_minor"`
}

type FutureDocument struct {
	Document  string `json:"document"`
	DueDate   string `json:"due_date"`
	OpenMinor string `json:"open_minor"`
}

type RankedProduct struct {
	SKU          string `json:"sku"`
	BaseUnit     string `json:"base_unit"`
	NetBaseMilli string `json:"net_base_milli"`
}

type DealerInsights struct {
	From           string           `json:"from"`
	To             string           `json:"to"`
	Currency       string           `json:"currency"`
	OpeningMinor   string           `json:"opening_minor"`
	ClosingMinor   string           `json:"closing_minor"`
	TotalOpenMinor string           `json:"total_open_minor"`
	Movements      []LedgerMovement `json:"movements"`
	OpenDocuments  []FutureDocument `json:"open_documents"`
	TopProducts    []RankedProduct  `json:"top_products"`
}

func calendarDay(value string) bool {
	day, err := time.Parse(time.DateOnly, value)
	return err == nil && day.Year() > 0 && day.Format(time.DateOnly) == value
}

// Orders reads summaries in descending date/reference order with an inclusive date range.
func (c *Client) Orders(ctx context.Context, from, to, approval string) (DealerOrders, error) {
	if !calendarDay(from) || !calendarDay(to) || from > to ||
		(approval != "all" && !slices.Contains(portalApprovals, approval)) {
		return DealerOrders{}, &Error{Code: "invalid_input"}
	}
	var result DealerOrders
	if err := c.get(ctx, "/v1/dealer/orders/"+from+"/"+to+"/"+approval, true, &result, "orders"); err != nil {
		return DealerOrders{}, err
	}
	if result.Orders == nil {
		return DealerOrders{}, &Error{Code: "invalid_response"}
	}
	seen := map[string]bool{}
	previous := ""
	for _, row := range result.Orders {
		key := row.Date + "/" + row.Reference
		if !idPattern.MatchString(row.Reference) || !calendarDay(row.Date) || row.Date < from || row.Date > to ||
			!slices.Contains(portalApprovals, row.PortalApproval) ||
			(row.ERPApproval != "not_submitted" && !slices.Contains(portalApprovals, row.ERPApproval)) ||
			!slices.Contains(fulfillments, row.Fulfillment) ||
			(approval != "all" && row.PortalApproval != approval) ||
			seen[row.Reference] || (previous != "" && key >= previous) {
			return DealerOrders{}, &Error{Code: "invalid_response"}
		}
		seen[row.Reference] = true
		previous = key
	}
	return result, nil
}

// Insights reads statements, future-due documents, and the product ranking for the demo dealer.
func (c *Client) Insights(ctx context.Context, from, to, currency string) (DealerInsights, error) {
	if !calendarDay(from) || !calendarDay(to) || from > to || (currency != "TRY" && currency != "USD") {
		return DealerInsights{}, &Error{Code: "invalid_input"}
	}
	var result DealerInsights
	if err := c.get(ctx, "/v1/dealer/insights/"+from+"/"+to+"/"+currency, true, &result,
		"from", "to", "currency", "opening_minor", "closing_minor", "total_open_minor",
		"movements", "open_documents", "top_products"); err != nil {
		return DealerInsights{}, err
	}
	invalid := &Error{Code: "invalid_response"}
	if result.From != from || result.To != to || result.Currency != currency ||
		!signedMinor.MatchString(result.OpeningMinor) || !signedMinor.MatchString(result.ClosingMinor) ||
		!amountPattern.MatchString(result.TotalOpenMinor) ||
		result.Movements == nil || result.OpenDocuments == nil || result.TopProducts == nil || len(result.TopProducts) > 5 {
		return DealerInsights{}, invalid
	}
	for _, m := range result.Movements {
		if !idPattern.MatchString(m.Document) || !calendarDay(m.Date) || m.Date < from || m.Date > to ||
			!amountPattern.MatchString(m.DebitMinor) || !amountPattern.MatchString(m.CreditMinor) || !signedMinor.MatchString(m.BalanceMinor) {
			return DealerInsights{}, invalid
		}
	}
	for _, d := range result.OpenDocuments {
		if !idPattern.MatchString(d.Document) || !calendarDay(d.DueDate) || d.DueDate <= to || !positiveAmount.MatchString(d.OpenMinor) {
			return DealerInsights{}, invalid
		}
	}
	for _, p := range result.TopProducts {
		if !idPattern.MatchString(p.SKU) || !idPattern.MatchString(p.BaseUnit) || !positiveAmount.MatchString(p.NetBaseMilli) {
			return DealerInsights{}, invalid
		}
	}
	return result, nil
}
