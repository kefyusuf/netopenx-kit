use super::{GatewayError, INVALID_INPUT, INVALID_RESPONSE, Transport, UNREACHABLE, valid_code};
use serde::{Deserialize, Serialize};
use serde_json::json;

/// A separate loopback-only synthetic write contract; never a live ERP client.
pub struct OrderLabClient(Transport);

#[derive(Debug, Deserialize, Serialize, PartialEq, Eq)]
#[serde(tag = "status", rename_all = "snake_case", deny_unknown_fields)]
pub enum OrderOutcome {
    Accepted { document: String },
    Unknown { reason: String },
    Denied { reason: String },
    ReviewRequired { reason: String },
    Conflict { reason: String },
    NoLocalRecord {},
}

impl OrderLabClient {
    pub fn new(base_url: &str, token: &str) -> Result<Self, GatewayError> {
        Transport::new(base_url, token, true).map(Self)
    }

    /// Submit once. A lost or malformed response requires reconciliation, never a resend.
    pub fn submit(
        &self,
        reference: &str,
        sku: &str,
        quantity: u32,
        warehouse: &str,
    ) -> Result<OrderOutcome, GatewayError> {
        let valid_ids = [reference, sku, warehouse].into_iter().all(valid_code);
        if !valid_ids || !(1..=1000).contains(&quantity) {
            return Err(INVALID_INPUT);
        }
        let payload = json!({
            "reference": reference,
            "sku": sku,
            "quantity": quantity,
            "warehouse": warehouse
        })
        .to_string();
        let path = "/v1/simulation/orders";
        let response = self.0.request(path, true, Some(&payload));
        match response.and_then(|result| checked(result, true)) {
            // Dispatch may already have happened, even if the client could not read its result.
            Err(UNREACHABLE | INVALID_RESPONSE) => Ok(OrderOutcome::Unknown {
                reason: "reconcile_required".into(),
            }),
            other => other,
        }
    }

    /// Read an earlier attempt by reference without sending any order payload.
    pub fn reconcile(&self, reference: &str) -> Result<OrderOutcome, GatewayError> {
        if !valid_code(reference) {
            return Err(INVALID_INPUT);
        }
        let path = format!("/v1/simulation/orders/{reference}");
        let response = self.0.request(&path, true, None);
        response.and_then(|result| checked(result, false))
    }
}

fn checked(out: OrderOutcome, submit: bool) -> Result<OrderOutcome, GatewayError> {
    let valid = match &out {
        OrderOutcome::Accepted { document } => document.strip_prefix("SIM-").is_some_and(|id| {
            id.len() == 16
                && id
                    .bytes()
                    .all(|b| b.is_ascii_digit() || (b'a'..=b'f').contains(&b))
        }),
        OrderOutcome::Unknown { reason } => reason == "reconcile_required",
        OrderOutcome::Denied { reason }
        | OrderOutcome::ReviewRequired { reason }
        | OrderOutcome::Conflict { reason } => {
            (1..=64).contains(&reason.len())
                && reason.as_bytes()[0].is_ascii_lowercase()
                && reason
                    .bytes()
                    .all(|b| b.is_ascii_lowercase() || b.is_ascii_digit() || b == b'_')
        }
        OrderOutcome::NoLocalRecord {} => !submit,
    };
    if valid {
        Ok(out)
    } else {
        Err(INVALID_RESPONSE)
    }
}
