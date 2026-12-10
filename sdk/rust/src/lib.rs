//! Read-only client for the loopback synthetic gateway, not the vendor API.

use serde::{Deserialize, Serialize, de::DeserializeOwned};
use std::{error::Error, fmt, io::Read, time::Duration};

const MAX_BODY: usize = 16_384;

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

pub struct GatewayClient {
    base_url: String,
    token: String,
    agent: ureq::Agent,
}

impl GatewayClient {
    pub fn new(base_url: &str, token: &str) -> Result<Self, GatewayError> {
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
        {
            return Err(GatewayError("invalid_config"));
        }
        let config = ureq::Agent::config_builder()
            .proxy(None)
            .max_redirects(0)
            .http_status_as_error(false)
            .max_response_header_size(16_384)
            .timeout_connect(Some(Duration::from_millis(450)))
            .timeout_global(Some(Duration::from_millis(1_500)))
            .build();
        Ok(Self {
            base_url: base_url.into(),
            token: token.into(),
            agent: ureq::Agent::new_with_config(config),
        })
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
        let invalid = GatewayError("invalid_response");
        let mut request = self
            .agent
            .get(format!("{}{path}", self.base_url))
            .header("Accept", "application/json")
            .header("Accept-Encoding", "identity");
        if auth && !self.token.is_empty() {
            request = request.header("Authorization", format!("Bearer {}", self.token));
        }
        let mut response = request.call().map_err(|_| GatewayError("unreachable"))?;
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
        let mut body = Vec::new();
        response
            .body_mut()
            .as_reader()
            .take(MAX_BODY as u64 + 1)
            .read_to_end(&mut body)
            .map_err(|_| GatewayError("unreachable"))?;
        if body.len() > MAX_BODY {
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
    (1..=18).contains(&whole.len())
        && (whole == "0" || !whole.starts_with('0'))
        && whole.bytes().all(|c| c.is_ascii_digit())
        && fraction.len() == 3
        && fraction.bytes().all(|c| c.is_ascii_digit())
}

fn valid_stamp(value: &str) -> bool {
    let b = value.as_bytes();
    if b.len() != 20 || !b.is_ascii() {
        return false;
    }
    let markers = [
        (4, b'-'),
        (7, b'-'),
        (10, b'T'),
        (13, b':'),
        (16, b':'),
        (19, b'Z'),
    ];
    if !b
        .iter()
        .enumerate()
        .all(|(i, &c)| match markers.iter().find(|(idx, _)| *idx == i) {
            Some((_, mark)) => c == *mark,
            None => c.is_ascii_digit(),
        })
    {
        return false;
    }
    let year = value[0..4].parse::<u16>().unwrap_or(0);
    let month = value[5..7].parse::<u16>().unwrap_or(0);
    let day = value[8..10].parse::<u16>().unwrap_or(0);
    let leap = year.is_multiple_of(4) && (!year.is_multiple_of(100) || year.is_multiple_of(400));
    let max_day = match month {
        2 => {
            if leap {
                29
            } else {
                28
            }
        }
        4 | 6 | 9 | 11 => 30,
        1 | 3 | 5 | 7 | 8 | 10 | 12 => 31,
        _ => 0,
    };
    year > 0
        && (1..=max_day).contains(&day)
        && &value[11..13] <= "23"
        && &value[14..16] <= "59"
        && &value[17..19] <= "59"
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
