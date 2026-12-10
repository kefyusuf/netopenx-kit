use super::{
    GatewayClient, GatewayError, INVALID_INPUT, INVALID_RESPONSE, timestamp_seconds, valid_amount,
    valid_code, valid_count, valid_text,
};
use serde::{Deserialize, Deserializer, Serialize};
use std::{
    collections::BTreeMap,
    time::{SystemTime, UNIX_EPOCH},
};

#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct Product {
    pub sku: String,
    pub name: String,
    #[serde(deserialize_with = "required_barcode")]
    pub barcode: Option<String>,
    pub unit: String,
    pub active: bool,
    pub attributes: BTreeMap<String, String>,
}

fn required_barcode<'de, D: Deserializer<'de>>(d: D) -> Result<Option<String>, D::Error> {
    Option::deserialize(d)
}

/// A dealer-scoped quote; amounts in minor units remain decimal text.
#[derive(Debug, Deserialize, Serialize)]
#[serde(deny_unknown_fields)]
pub struct PriceQuote {
    pub sku: String,
    pub quantity: u32,
    pub min_quantity: u32,
    pub unit: String,
    pub unit_price_minor: String,
    pub currency: String,
    pub vat_basis_points: u32,
    pub vat_included: bool,
    pub effective_at: String,
    pub valid_until: String,
}

impl GatewayClient {
    pub fn product(&self, sku: &str) -> Result<Product, GatewayError> {
        if !valid_code(sku) {
            return Err(INVALID_INPUT);
        }
        let out: Product = self.read(&format!("/v1/catalog/items/{sku}"), true)?;
        if out.sku != sku
            || !valid_text(&out.name)
            || !valid_code(&out.unit)
            || out.barcode.as_deref().is_some_and(|code| {
                !(1..=32).contains(&code.len()) || !code.bytes().all(|b| b.is_ascii_digit())
            })
            || out.attributes.len() > 16
            || !out.attributes.iter().all(|(key, value)| {
                (1..=32).contains(&key.len())
                    && key.as_bytes()[0].is_ascii_lowercase()
                    && key.bytes().all(|b| {
                        b.is_ascii_lowercase() || b.is_ascii_digit() || matches!(b, b'-' | b'_')
                    })
                    && valid_text(value)
            })
        {
            return Err(INVALID_RESPONSE);
        }
        Ok(out)
    }

    pub fn price(&self, sku: &str, quantity: u32) -> Result<PriceQuote, GatewayError> {
        if !valid_code(sku) || !valid_count(quantity) {
            return Err(INVALID_INPUT);
        }
        let path = format!("/v1/catalog/items/{sku}/price/{quantity}");
        let out: PriceQuote = self.read(&path, true)?;
        let effective = timestamp_seconds(&out.effective_at).ok_or(INVALID_RESPONSE)?;
        let until = timestamp_seconds(&out.valid_until).ok_or(INVALID_RESPONSE)?;
        if out.sku != sku
            || out.quantity != quantity
            || !(1..=quantity).contains(&out.min_quantity)
            || !valid_code(&out.unit)
            || !valid_amount(&out.unit_price_minor)
            || out.currency.len() != 3
            || !out.currency.bytes().all(|b| b.is_ascii_uppercase())
            || out.vat_basis_points > 10_000
            || effective >= until
        {
            return Err(INVALID_RESPONSE);
        }
        let now = SystemTime::now()
            .duration_since(UNIX_EPOCH)
            .map_err(|_| INVALID_RESPONSE)?
            .as_secs();
        if !(effective..until).contains(&(now as i64)) {
            return Err(GatewayError("not_found"));
        }
        Ok(out)
    }
}
