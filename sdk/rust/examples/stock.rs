use netopenx_kit_rust::GatewayClient;

fn main() -> Result<(), Box<dyn std::error::Error>> {
    let url = std::env::var("NETOPENX_GATEWAY_URL")?;
    let token = std::env::var("NETOPENX_GATEWAY_TOKEN").unwrap_or_default();
    let client = GatewayClient::new(&url, &token)?;
    let stock = client.stock("DEMO-SKU", "EXACT")?;
    println!("{} {}", stock.available_quantity, stock.unit);
    Ok(())
}
