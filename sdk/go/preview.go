package gateway

import (
	"context"
	"encoding/json"
	"net/http"
	"regexp"
	"strconv"
)

var (
	riskPolicyVersion   = regexp.MustCompile(`^demo-risk-v[1-9][0-9]*\z`)
	indeterminateReason = regexp.MustCompile(`^(dealer|stock|price|risk)_[a-z_]{1,60}\z`)
)

// DealerProfile is the authenticated synthetic dealer's public profile.
type DealerProfile struct {
	DealerID         string `json:"dealer_id"`
	AccountCode      string `json:"account_code"`
	DisplayName      string `json:"display_name"`
	Active           bool   `json:"active"`
	PaymentTermsCode string `json:"payment_terms_code"`
}

// CreditPreview is advisory; no result authorizes a write or reserves credit.
type CreditPreview struct {
	Status               string `json:"status"`
	Reason               string `json:"reason"`
	WriteAuthorized      bool   `json:"write_authorized"`
	PolicyVersion        string `json:"policy_version"`
	Currency             string `json:"currency,omitempty"`
	GrossMinor           string `json:"gross_minor,omitempty"`
	AvailableCreditMinor string `json:"available_credit_minor,omitempty"`
}

// DealerProfile reads the current dealer's profile from the optional local fixture.
func (c *Client) DealerProfile(ctx context.Context) (DealerProfile, error) {
	var out DealerProfile
	if err := c.get(ctx, "/v1/dealer/profile", true, &out,
		"dealer_id", "account_code", "display_name", "active", "payment_terms_code"); err != nil {
		return DealerProfile{}, err
	}
	if !idPattern.MatchString(out.DealerID) || !idPattern.MatchString(out.AccountCode) ||
		!validText(out.DisplayName) || !idPattern.MatchString(out.PaymentTermsCode) {
		return DealerProfile{}, &Error{Code: "invalid_response"}
	}
	return out, nil
}

// CreditPreview reads an advisory stock, price and credit assessment for the current dealer.
func (c *Client) CreditPreview(ctx context.Context, sku string, quantity int, warehouse string) (CreditPreview, error) {
	if !idPattern.MatchString(sku) || !idPattern.MatchString(warehouse) || quantity < 1 || quantity > 1000000 {
		return CreditPreview{}, &Error{Code: "invalid_input"}
	}
	path := "/v1/dealer/credit-preview/" + sku + "/" + strconv.Itoa(quantity) + "/" + warehouse
	res, err := c.request(ctx, http.MethodGet, path, true, nil, maxBodyBytes, gatewayErrors)
	if err != nil {
		return CreditPreview{}, err
	}

	var out CreditPreview
	invalid := &Error{Code: "invalid_response"}
	if json.Unmarshal(res.raw, &out) != nil || out.WriteAuthorized || !riskPolicyVersion.MatchString(out.PolicyVersion) {
		return CreditPreview{}, invalid
	}
	fields := []string{"status", "reason", "write_authorized", "policy_version"}
	switch {
	case out.Status == "eligible" && out.Reason == "within_limit",
		(out.Status == "denied" || out.Status == "review_required") && out.Reason == "credit_limit_exceeded":
		fields = append(fields, "currency", "gross_minor", "available_credit_minor")
		if out.Currency != "TRY" || !amountPattern.MatchString(out.GrossMinor) ||
			!amountPattern.MatchString(out.AvailableCreditMinor) {
			return CreditPreview{}, invalid
		}
	case out.Status == "denied" && (out.Reason == "dealer_inactive" || out.Reason == "insufficient_stock"),
		out.Status == "indeterminate" && indeterminateReason.MatchString(out.Reason):
	default:
		return CreditPreview{}, invalid
	}
	if !res.hasFields(fields...) {
		return CreditPreview{}, invalid
	}
	return out, nil
}
