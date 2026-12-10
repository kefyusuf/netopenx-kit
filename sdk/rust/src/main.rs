use netopenx_kit_rust::{GatewayClient, GatewayError};
use serde_json::{Value, json};

fn run() -> Result<Value, GatewayError> {
    let url = std::env::var("NETOPENX_GATEWAY_URL").unwrap_or_default();
    let token = std::env::var("NETOPENX_GATEWAY_TOKEN").unwrap_or_default();
    let client = GatewayClient::new(&url, &token)?;
    let args: Vec<String> = std::env::args().skip(1).collect();
    match args.as_slice() {
        [cmd] if cmd == "health" => Ok(json!(client.health()?)),
        [cmd, sku, warehouse] if cmd == "stock" => Ok(json!(client.stock(sku, warehouse)?)),
        _ => Err(GatewayError("invalid_input")),
    }
}

fn main() -> std::process::ExitCode {
    match run() {
        Ok(value) => {
            println!("{value}");
            std::process::ExitCode::SUCCESS
        }
        Err(error) => {
            println!("{}", json!({ "code": error.0 }));
            std::process::ExitCode::from(2)
        }
    }
}
