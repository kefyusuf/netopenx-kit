//! Clients for the loopback synthetic gateway and separate synthetic order lab.

mod catalog;
mod dealer;
mod order_lab;

pub use catalog::{PriceQuote, Product};
pub use dealer::{
    CreditPreview, DealerInsights, DealerOrder, DealerOrders, DealerProfile, FutureDocument,
    LedgerMovement, RankedProduct,
};
pub use order_lab::{OrderLabClient, OrderOutcome};

use serde::{Deserialize, Serialize, de::DeserializeOwned};
use std::{error::Error, fmt, io::Read, time::Duration};

const INVALID_INPUT: GatewayError = GatewayError("invalid_input");
const INVALID_RESPONSE: GatewayError = GatewayError("invalid_response");
const UNREACHABLE: GatewayError = GatewayError("unreachable");

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub struct GatewayError(pub &'static str);

impl fmt::Display for GatewayError {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        f.write_str(self.0)
    }
}

impl Error for GatewayError {}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct Health {
    pub status: String,
    pub component: String,
}

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct Stock {
    pub sku: String,
    pub warehouse: String,
    pub unit: String,
    /// A fixed three-decimal quantity; preserve it as text.
    pub available_quantity: String,
    pub observed_at: String,
}

pub struct GatewayClient(Transport);

struct Transport {
    base_url: String,
    token: String,
    agent: ureq::Agent,
    order_lab: bool,
}

impl GatewayClient {
    pub fn new(base_url: &str, token: &str) -> Result<Self, GatewayError> {
        Transport::new(base_url, token, false).map(Self)
    }

    pub fn health(&self) -> Result<Health, GatewayError> {
        let value: Health = self.read("/v1/health", false)?;
        if value.status != "ok" || value.component != "gateway" {
            return Err(GatewayError("invalid_response"));
        }
        Ok(value)
    }

    pub fn stock(&self, sku: &str, warehouse: &str) -> Result<Stock, GatewayError> {
        if !valid_code(sku) || !valid_code(warehouse) {
            return Err(GatewayError("invalid_input"));
        }
        let value: Stock = self.read(
            &format!("/v1/catalog/items/{sku}/warehouses/{warehouse}/stock"),
            true,
        )?;
        if value.sku != sku
            || value.warehouse != warehouse
            || !valid_code(&value.unit)
            || !valid_quantity(&value.available_quantity)
            || !valid_stamp(&value.observed_at)
        {
            return Err(GatewayError("invalid_response"));
        }
        Ok(value)
    }

    fn read<T: DeserializeOwned>(&self, path: &str, auth: bool) -> Result<T, GatewayError> {
        self.0.request(path, auth, None)
    }
}

impl Transport {
    fn new(base_url: &str, token: &str, order_lab: bool) -> Result<Self, GatewayError> {
        let port = base_url
            .strip_prefix("http://127.0.0.1:")
            .ok_or(GatewayError("invalid_config"))?;
        if !port
            .parse::<u16>()
            .is_ok_and(|p| p > 0 && p.to_string() == port)
            || token.len() > 64
            || !token
                .bytes()
                .all(|c| c.is_ascii_alphanumeric() || matches!(c, b'-' | b'_'))
            || (order_lab && !matches!(token, "demo-a" | "demo-b"))
        {
            return Err(GatewayError("invalid_config"));
        }
        let config = ureq::Agent::config_builder()
            .proxy(None)
            .max_redirects(0)
            .http_status_as_error(false)
            .max_response_header_size(16_384)
            .timeout_connect(Some(Duration::from_millis(450)))
            .timeout_global(Some(Duration::from_millis(if order_lab {
                3_000
            } else {
                1_500
            })));
        // The admission transport has neither connection reuse nor any request retry.
        let config = if order_lab {
            config.max_idle_connections(0)
        } else {
            config
        };
        Ok(Self {
            base_url: base_url.into(),
            token: token.into(),
            agent: ureq::Agent::new_with_config(config.build()),
            order_lab,
        })
    }

    fn request<T: DeserializeOwned>(
        &self,
        path: &str,
        auth: bool,
        payload: Option<&str>,
    ) -> Result<T, GatewayError> {
        let invalid = INVALID_RESPONSE;
        let url = format!("{}{path}", self.base_url);
        let mut response = if let Some(payload) = payload {
            self.agent
                .post(url)
                .header("Accept", "application/json")
                .header("Accept-Encoding", "identity")
                .header("Content-Type", "application/json")
                .header("Authorization", format!("Bearer {}", self.token))
                .send(payload)
        } else {
            let mut request = self
                .agent
                .get(url)
                .header("Accept", "application/json")
                .header("Accept-Encoding", "identity");
            if auth && !self.token.is_empty() {
                request = request.header("Authorization", format!("Bearer {}", self.token));
            }
            request.call()
        }
        .map_err(|_| UNREACHABLE)?;
        let media = response
            .headers()
            .get("content-type")
            .and_then(|h| h.to_str().ok())
            .and_then(|v| v.split(';').next())
            .unwrap_or("")
            .trim();
        if !media.eq_ignore_ascii_case("application/json") {
            return Err(invalid);
        }
        if let Some(encoding) = response.headers().get("content-encoding")
            && !encoding
                .to_str()
                .is_ok_and(|e| e.eq_ignore_ascii_case("identity"))
        {
            return Err(invalid);
        }
        let status = response.status().as_u16();
        let max_body = if self.order_lab { 4_096 } else { 16_384 };
        let mut body = Vec::new();
        response
            .body_mut()
            .as_reader()
            .take(max_body + 1)
            .read_to_end(&mut body)
            .map_err(|_| UNREACHABLE)?;
        if body.len() as u64 > max_body
            || body.iter().find(|b| !b.is_ascii_whitespace()) != Some(&b'{')
        {
            return Err(invalid);
        }
        if status != 200 {
            #[derive(Deserialize)]
            #[serde(deny_unknown_fields)]
            struct Failure {
                code: String,
            }
            let expected = match status {
                400 => "invalid_input",
                401 => "unauthenticated",
                404 => "not_found",
                405 if self.order_lab => "method_not_allowed",
                413 if self.order_lab => "payload_too_large",
                415 if self.order_lab => "unsupported_media_type",
                503 => "upstream_unavailable",
                _ => return Err(invalid),
            };
            let actual: Failure = serde_json::from_slice(&body).map_err(|_| invalid)?;
            return Err(if actual.code == expected {
                GatewayError(expected)
            } else {
                invalid
            });
        }
        serde_json::from_slice(&body).map_err(|_| invalid)
    }
}

fn valid_code(value: &str) -> bool {
    let letter_or_digit = |x: u8| x.is_ascii_uppercase() || x.is_ascii_digit();
    (1..=64).contains(&value.len())
        && letter_or_digit(value.as_bytes()[0])
        && value
            .bytes()
            .all(|x| letter_or_digit(x) || matches!(x, b'_' | b'-'))
}

fn valid_quantity(value: &str) -> bool {
    let Some((whole, fraction)) = value.split_once('.') else {
        return false;
    };
    valid_amount(whole) && fraction.len() == 3 && fraction.bytes().all(|c| c.is_ascii_digit())
}

fn valid_amount(value: &str) -> bool {
    (1..=18).contains(&value.len())
        && (value == "0" || !value.starts_with('0'))
        && value.bytes().all(|c| c.is_ascii_digit())
}

fn valid_text(value: &str) -> bool {
    !value.trim().is_empty() && value.chars().count() <= 200
}

fn valid_count(value: u32) -> bool {
    (1..=1_000_000).contains(&value)
}

fn valid_stamp(value: &str) -> bool {
    timestamp_seconds(value).is_some()
}

fn date_parts(value: &str) -> Option<(i64, usize, i64)> {
    let b = value.as_bytes();
    if b.len() != 10
        || b.iter().enumerate().any(|(i, byte)| {
            if i == 4 || i == 7 {
                *byte != b'-'
            } else {
                !byte.is_ascii_digit()
            }
        })
    {
        return None;
    }
    let year = value[..4].parse().ok()?;
    let month = value[5..7].parse::<usize>().ok()?;
    let day = value[8..10].parse().ok()?;
    if year == 0 || !(1..=12).contains(&month) {
        return None;
    }
    if !(1..=month_days(year)[month - 1]).contains(&day) {
        return None;
    }
    Some((year, month, day))
}

fn month_days(year: i64) -> [i64; 12] {
    let leap = year % 4 == 0 && (year % 100 != 0 || year % 400 == 0);
    let february = if leap { 29 } else { 28 };
    [31, february, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]
}

fn timestamp_seconds(value: &str) -> Option<i64> {
    let b = value.as_bytes();
    if b.len() != 20 || !b.is_ascii() {
        return None;
    }
    if [b[10], b[13], b[16], b[19]] != *b"T::Z" {
        return None;
    }
    let (year, month, day) = date_parts(&value[..10])?;
    let part = |start: usize, end: usize, max: i64| {
        let digits = &value[start..end];
        if !digits.bytes().all(|b| b.is_ascii_digit()) {
            return None;
        }
        digits.parse::<i64>().ok().filter(|n| *n <= max)
    };
    let (hour, minute, second) = (part(11, 13, 23)?, part(14, 16, 59)?, part(17, 19, 59)?);
    let prior_year_days = |y| 365 * y + y / 4 - y / 100 + y / 400;
    let day_offset = prior_year_days(year - 1) - prior_year_days(1969)
        + month_days(year)[..month - 1].iter().sum::<i64>()
        + day
        - 1;
    Some(day_offset * 86_400 + hour * 3600 + minute * 60 + second)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn exact_quantities_and_calendar_dates() {
        assert!(valid_quantity("9007199254740993.001"));
        assert!(valid_quantity("0.000"));
        for bad in ["00.000", "1.0000", "1e3.000", "-1.000", "1.000\n"] {
            assert!(!valid_quantity(bad));
        }
        assert_eq!(timestamp_seconds("1969-12-31T23:59:59Z"), Some(-1));
        assert_eq!(timestamp_seconds("1970-01-01T00:00:00Z"), Some(0));
        assert_eq!(timestamp_seconds("2000-03-01T00:00:00Z"), Some(951_868_800));
        assert!(valid_stamp("2028-02-29T00:00:00Z"));
        assert!(!valid_stamp("2026-02-29T00:00:00Z"));
        assert!(!valid_stamp("2026-12-10T24:00:00Z"));
    }

    #[test]
    fn loopback_config_and_no_path_scope_inputs() {
        assert!(GatewayClient::new("http://127.0.0.1:8747", "demo-a").is_ok());
        assert!(GatewayClient::new("http://127.0.0.1:08747", "demo-a").is_err());
        assert!(GatewayClient::new("http://localhost:8747", "demo-a").is_err());
        assert!(!valid_code("../A"));
    }
}
