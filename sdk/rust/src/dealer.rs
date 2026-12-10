use super::{
    GatewayClient, GatewayError, INVALID_INPUT, INVALID_RESPONSE, date_parts, valid_amount,
    valid_code, valid_count, valid_text,
};
use serde::{Deserialize, Deserializer, Serialize, de};
use std::{collections::HashSet, fmt, marker::PhantomData};

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct DealerOrder {
    pub reference: String,
    pub date: String,
    pub portal_approval: String,
    pub erp_approval: String,
    pub fulfillment: String,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct DealerOrders {
    #[serde(deserialize_with = "object_rows")]
    pub orders: Vec<DealerOrder>,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct LedgerMovement {
    pub document: String,
    pub date: String,
    pub debit_minor: String,
    pub credit_minor: String,
    pub balance_minor: String,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct FutureDocument {
    pub document: String,
    pub due_date: String,
    pub open_minor: String,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct RankedProduct {
    pub sku: String,
    pub base_unit: String,
    pub net_base_milli: String,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct DealerInsights {
    pub currency: String,
    pub from: String,
    pub to: String,
    pub opening_minor: String,
    pub closing_minor: String,
    #[serde(deserialize_with = "object_rows")]
    pub movements: Vec<LedgerMovement>,
    pub total_open_minor: String,
    #[serde(deserialize_with = "object_rows")]
    pub open_documents: Vec<FutureDocument>,
    #[serde(deserialize_with = "object_rows")]
    pub top_products: Vec<RankedProduct>,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct DealerProfile {
    pub dealer_id: String,
    pub account_code: String,
    pub display_name: String,
    pub active: bool,
    pub payment_terms_code: String,
}

/// Read-only evidence for a synthetic policy decision. Never grants write authorization.
#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct CreditPreview {
    pub write_authorized: bool,
    pub policy_version: String,
    pub status: String,
    pub reason: String,
    #[serde(
        default,
        deserialize_with = "present_text",
        skip_serializing_if = "Option::is_none"
    )]
    pub currency: Option<String>,
    #[serde(
        default,
        deserialize_with = "present_text",
        skip_serializing_if = "Option::is_none"
    )]
    pub gross_minor: Option<String>,
    #[serde(
        default,
        deserialize_with = "present_text",
        skip_serializing_if = "Option::is_none"
    )]
    pub available_credit_minor: Option<String>,
}

impl GatewayClient {
    pub fn orders(
        &self,
        from: &str,
        to: &str,
        approval: &str,
    ) -> Result<DealerOrders, GatewayError> {
        if !valid_range(from, to) || !(approval == "all" || portal_state(approval)) {
            return Err(INVALID_INPUT);
        }
        let path = format!("/v1/dealer/orders/{from}/{to}/{approval}");
        let out: DealerOrders = self.read(&path, true)?;
        let mut seen = HashSet::new();
        let mut previous = None;
        for order in &out.orders {
            let reference = order.reference.as_str();
            let date = order.date.as_str();
            let cursor = (date, reference);
            if !valid_code(reference)
                || !in_range(date, from, to)
                || !portal_state(&order.portal_approval)
                || !(order.erp_approval == "not_submitted" || portal_state(&order.erp_approval))
                || !matches!(
                    order.fulfillment.as_str(),
                    "not_started" | "partial" | "delivered"
                )
                || (approval != "all" && order.portal_approval != approval)
                || !seen.insert(reference)
                || previous.is_some_and(|value| cursor >= value)
            {
                return Err(INVALID_RESPONSE);
            }
            previous = Some(cursor);
        }
        Ok(out)
    }

    pub fn insights(
        &self,
        from: &str,
        to: &str,
        currency: &str,
    ) -> Result<DealerInsights, GatewayError> {
        if !valid_range(from, to) || !matches!(currency, "TRY" | "USD") {
            return Err(INVALID_INPUT);
        }
        let path = format!("/v1/dealer/insights/{from}/{to}/{currency}");
        let out: DealerInsights = self.read(&path, true)?;
        if out.from != from
            || out.to != to
            || out.currency != currency
            || !signed_amount(&out.opening_minor)
            || !signed_amount(&out.closing_minor)
            || !valid_amount(&out.total_open_minor)
            || !out.movements.iter().all(|row| {
                valid_code(&row.document)
                    && in_range(&row.date, from, to)
                    && valid_amount(&row.debit_minor)
                    && valid_amount(&row.credit_minor)
                    && signed_amount(&row.balance_minor)
            })
            || !out.open_documents.iter().all(|row| {
                valid_code(&row.document)
                    && date_parts(&row.due_date).is_some()
                    && row.due_date.as_str() > to
                    && positive_amount(&row.open_minor)
            })
            || out.top_products.len() > 5
            || !out.top_products.iter().all(|row| {
                valid_code(&row.sku)
                    && valid_code(&row.base_unit)
                    && positive_amount(&row.net_base_milli)
            })
        {
            return Err(INVALID_RESPONSE);
        }
        Ok(out)
    }

    pub fn dealer_profile(&self) -> Result<DealerProfile, GatewayError> {
        let out: DealerProfile = self.read("/v1/dealer/profile", true)?;
        if !valid_code(&out.dealer_id)
            || !valid_code(&out.account_code)
            || !valid_code(&out.payment_terms_code)
            || !valid_text(&out.display_name)
        {
            return Err(INVALID_RESPONSE);
        }
        Ok(out)
    }

    pub fn credit_preview(
        &self,
        sku: &str,
        quantity: u32,
        warehouse: &str,
    ) -> Result<CreditPreview, GatewayError> {
        if !valid_code(sku) || !valid_count(quantity) || !valid_code(warehouse) {
            return Err(INVALID_INPUT);
        }
        let path = format!("/v1/dealer/credit-preview/{sku}/{quantity}/{warehouse}");
        let out: CreditPreview = self.read(&path, true)?;
        let policy = out
            .policy_version
            .strip_prefix("demo-risk-v")
            .is_some_and(|v| {
                !v.is_empty() && !v.starts_with('0') && v.bytes().all(|b| b.is_ascii_digit())
            });
        let no_money = out.currency.is_none()
            && out.gross_minor.is_none()
            && out.available_credit_minor.is_none();
        let has_money = out.currency.as_deref() == Some("TRY")
            && out.gross_minor.as_deref().is_some_and(valid_amount)
            && out
                .available_credit_minor
                .as_deref()
                .is_some_and(valid_amount);
        let decision = match (out.status.as_str(), out.reason.as_str()) {
            ("eligible", "within_limit") => has_money,
            ("denied" | "review_required", "credit_limit_exceeded") => has_money,
            ("denied", "dealer_inactive" | "insufficient_stock") => no_money,
            ("indeterminate", reason) => no_money && indeterminate_reason(reason),
            _ => false,
        };
        if out.write_authorized || !policy || !decision {
            return Err(INVALID_RESPONSE);
        }
        Ok(out)
    }
}

fn indeterminate_reason(reason: &str) -> bool {
    reason.split_once('_').is_some_and(|(kind, detail)| {
        matches!(kind, "dealer" | "stock" | "price" | "risk")
            && (1..=60).contains(&detail.len())
            && detail.bytes().all(|b| b.is_ascii_lowercase() || b == b'_')
    })
}

fn portal_state(value: &str) -> bool {
    matches!(value, "pending" | "approved" | "rejected")
}

fn valid_range(from: &str, to: &str) -> bool {
    date_parts(from).is_some() && date_parts(to).is_some() && from <= to
}

fn in_range(value: &str, from: &str, to: &str) -> bool {
    date_parts(value).is_some() && from <= value && value <= to
}

fn positive_amount(value: &str) -> bool {
    value != "0" && valid_amount(value)
}

fn signed_amount(value: &str) -> bool {
    match value.strip_prefix('-') {
        Some(abs) => positive_amount(abs),
        None => valid_amount(value),
    }
}

// Optional by presence, but null is not a valid substitute for a missing field.
fn present_text<'de, D: Deserializer<'de>>(d: D) -> Result<Option<String>, D::Error> {
    String::deserialize(d).map(Some)
}

// Serde structs can accept tuple arrays by default; dealer rows must be objects.
fn object_rows<'de, D: Deserializer<'de>, T: Deserialize<'de>>(d: D) -> Result<Vec<T>, D::Error> {
    struct Object<T>(T);
    struct ObjectVisitor<T>(PhantomData<T>);

    impl<'de, T: Deserialize<'de>> de::Visitor<'de> for ObjectVisitor<T> {
        type Value = Object<T>;

        fn expecting(&self, formatter: &mut fmt::Formatter<'_>) -> fmt::Result {
            formatter.write_str("a JSON object")
        }

        fn visit_map<M: de::MapAccess<'de>>(self, map: M) -> Result<Self::Value, M::Error> {
            T::deserialize(de::value::MapAccessDeserializer::new(map)).map(Object)
        }
    }

    impl<'de, T: Deserialize<'de>> Deserialize<'de> for Object<T> {
        fn deserialize<E: Deserializer<'de>>(d: E) -> Result<Self, E::Error> {
            d.deserialize_map(ObjectVisitor(PhantomData))
        }
    }

    Vec::<Object<T>>::deserialize(d).map(|rows| rows.into_iter().map(|row| row.0).collect())
}
