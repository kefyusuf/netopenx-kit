//! Native command line demonstration of the synthetic read and order contracts.

use netopenx_kit_rust::{GatewayClient, GatewayError, OrderLabClient};
use serde_json::{Value, json};
use std::{env, process::ExitCode};

fn quantity(value: &str) -> Result<u32, GatewayError> {
    if value.starts_with('0') || !value.bytes().all(|b| b.is_ascii_digit()) {
        return Err(GatewayError("invalid_input"));
    }
    value.parse().map_err(|_| GatewayError("invalid_input"))
}

fn run() -> Result<Value, GatewayError> {
    let args = env::args_os()
        .skip(1)
        .map(|arg| arg.into_string().map_err(|_| GatewayError("invalid_input")))
        .collect::<Result<Vec<_>, _>>()?;
    let args = args.iter().map(String::as_str).collect::<Vec<_>>();
    let gateway = || {
        GatewayClient::new(
            &env::var("NETOPENX_GATEWAY_URL").unwrap_or_default(),
            &env::var("NETOPENX_GATEWAY_TOKEN").unwrap_or_default(),
        )
    };
    let order_lab = || {
        OrderLabClient::new(
            &env::var("NETOPENX_ORDER_LAB_URL").unwrap_or_default(),
            &env::var("NETOPENX_ORDER_LAB_TOKEN").unwrap_or_default(),
        )
    };
    match args.as_slice() {
        ["health"] => Ok(json!(gateway()?.health()?)),
        ["catalog", sku] => Ok(json!(gateway()?.product(sku)?)),
        ["stock", sku, warehouse] => Ok(json!(gateway()?.stock(sku, warehouse)?)),
        ["price", sku, qty] => Ok(json!(gateway()?.price(sku, quantity(qty)?)?)),
        ["orders", from, to, status] => Ok(json!(gateway()?.orders(from, to, status)?)),
        ["insights", from, to, currency] => Ok(json!(gateway()?.insights(from, to, currency)?)),
        ["profile"] => Ok(json!(gateway()?.dealer_profile()?)),
        ["credit-preview", sku, qty, warehouse] => Ok(json!(gateway()?.credit_preview(
            sku,
            quantity(qty)?,
            warehouse
        )?)),
        ["submit", reference, sku, qty, warehouse] => Ok(json!(order_lab()?.submit(
            reference,
            sku,
            quantity(qty)?,
            warehouse
        )?)),
        ["reconcile", reference] => Ok(json!(order_lab()?.reconcile(reference)?)),
        _ => Err(GatewayError("invalid_input")),
    }
}

fn main() -> ExitCode {
    match run() {
        Ok(value) => {
            println!("{value}");
            ExitCode::SUCCESS
        }
        Err(error) => {
            println!("{}", json!({ "code": error.0 }));
            ExitCode::from(2)
        }
    }
}
