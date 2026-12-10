use netopenx_kit_rust::{GatewayClient, GatewayError, OrderLabClient, OrderOutcome};
use serde_json::{Value, json};
use std::{
    io::{BufRead, BufReader, Read, Write},
    net::{TcpListener, TcpStream},
    thread,
    time::Duration,
};

fn listener() -> (TcpListener, String) {
    let listener = TcpListener::bind(("127.0.0.1", 0)).unwrap();
    let url = format!("http://{}", listener.local_addr().unwrap());
    (listener, url)
}

fn request(stream: &mut TcpStream, expected: &str, token: &str) -> Vec<u8> {
    stream
        .set_read_timeout(Some(Duration::from_secs(2)))
        .unwrap();
    let mut input = BufReader::new(stream);
    let mut line = String::new();
    input.read_line(&mut line).unwrap();
    assert_eq!(line.trim_end(), expected);
    let mut length = 0;
    let mut auth = None;
    loop {
        line.clear();
        assert_ne!(input.read_line(&mut line).unwrap(), 0);
        if line.trim_end().is_empty() {
            break;
        }
        let (name, value) = line.split_once(':').unwrap();
        if name.eq_ignore_ascii_case("Content-Length") {
            length = value.trim().parse().unwrap();
        }
        if name.eq_ignore_ascii_case("Authorization") {
            auth = Some(value.trim().to_owned());
        }
    }
    assert_eq!(auth.unwrap(), format!("Bearer {token}"));
    let mut body = vec![0; length];
    input.read_exact(&mut body).unwrap();
    body
}

fn reply(stream: &mut TcpStream, status: u16, body: &str) {
    write!(
        stream,
        "HTTP/1.1 {status} Fixture\r\nContent-Type: application/json\r\nContent-Length: {}\r\nConnection: close\r\n\r\n{body}",
        body.len()
    )
    .unwrap();
}

fn fixture(path: &'static str, body: &'static str) -> (GatewayClient, thread::JoinHandle<()>) {
    let (listener, url) = listener();
    let server = thread::spawn(move || {
        let (mut stream, _) = listener.accept().unwrap();
        request(&mut stream, &format!("GET {path} HTTP/1.1"), "demo-b");
        reply(&mut stream, 200, body);
    });
    (GatewayClient::new(&url, "demo-b").unwrap(), server)
}

#[test]
fn exact_read_contracts() {
    let (client, server) = fixture(
        "/v1/catalog/items/DEMO-SKU",
        r#"{"sku":"DEMO-SKU","name":"Örnek ürün","barcode":null,"unit":"ADET","active":true,"attributes":{}}"#,
    );
    assert_eq!(client.product("DEMO-SKU").unwrap().barcode, None);
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/catalog/items/DEMO-SKU/price/10",
        r#"{"sku":"DEMO-SKU","quantity":10,"min_quantity":1,"unit":"ADET","unit_price_minor":"900719925474099301","currency":"TRY","vat_basis_points":2000,"vat_included":false,"effective_at":"2020-01-01T00:00:00Z","valid_until":"2099-01-01T00:00:00Z"}"#,
    );
    let price = client.price("DEMO-SKU", 10).unwrap();
    assert_eq!(price.unit_price_minor, "900719925474099301");
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/orders/2026-12-01/2026-12-10/all",
        r#"{"orders":[{"reference":"ORDER-A","date":"2026-12-10","portal_approval":"approved","erp_approval":"not_submitted","fulfillment":"not_started"}]}"#,
    );
    let orders = client.orders("2026-12-01", "2026-12-10", "all").unwrap();
    assert_eq!(orders.orders[0].reference, "ORDER-A");
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/insights/2026-12-01/2026-12-10/TRY",
        r#"{"from":"2026-12-01","to":"2026-12-10","currency":"TRY","opening_minor":"-900719925474099301","closing_minor":"0","total_open_minor":"0","movements":[],"open_documents":[],"top_products":[]}"#,
    );
    let insights = client.insights("2026-12-01", "2026-12-10", "TRY").unwrap();
    assert_eq!(insights.opening_minor, "-900719925474099301");
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/profile",
        r#"{"dealer_id":"DEALER-B","account_code":"CARI-B","active":true,"display_name":"Örnek Bayi","payment_terms_code":"NET30"}"#,
    );
    assert_eq!(client.dealer_profile().unwrap().account_code, "CARI-B");
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/credit-preview/DEMO-SKU/3/W1",
        r#"{"write_authorized":false,"policy_version":"demo-risk-v1","status":"review_required","reason":"credit_limit_exceeded","currency":"TRY","gross_minor":"486000","available_credit_minor":"100000"}"#,
    );
    let preview = client.credit_preview("DEMO-SKU", 3, "W1").unwrap();
    assert!(!preview.write_authorized);
    server.join().unwrap();
}

#[test]
fn invalid_input_and_response_are_not_treated_as_availability() {
    let client = GatewayClient::new("http://127.0.0.1:1", "demo-a").unwrap();
    let invalid = GatewayError("invalid_input");
    assert_eq!(client.product("DEMO%2FSKU").unwrap_err(), invalid);
    assert_eq!(client.price("DEMO-SKU", 1_000_001).unwrap_err(), invalid);
    let orders = client.orders("2026-02-29", "2026-12-10", "all");
    assert_eq!(orders.unwrap_err(), invalid);
    let insights = client.insights("2026-12-10", "2026-12-01", "TRY");
    assert_eq!(insights.unwrap_err(), invalid);
    let preview = client.credit_preview("DEMO-SKU", 1, "../W1");
    assert_eq!(preview.unwrap_err(), invalid);

    let invalid = GatewayError("invalid_response");
    let (client, server) = fixture(
        "/v1/catalog/items/DEMO-SKU",
        r#"{"sku":"DEMO-SKU","name":"Örnek ürün","unit":"ADET","active":true,"attributes":{}}"#,
    );
    assert_eq!(client.product("DEMO-SKU").unwrap_err(), invalid);
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/orders/2026-12-01/2026-12-10/all",
        r#"{"orders":[["ORDER-A","2026-12-10","approved","not_submitted","not_started"]]}"#,
    );
    let orders = client.orders("2026-12-01", "2026-12-10", "all");
    assert_eq!(orders.unwrap_err(), invalid);
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/credit-preview/DEMO-SKU/3/W1",
        r#"{"write_authorized":true,"policy_version":"demo-risk-v1","status":"denied","reason":"insufficient_stock"}"#,
    );
    let preview = client.credit_preview("DEMO-SKU", 3, "W1");
    assert_eq!(preview.unwrap_err(), invalid);
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/dealer/credit-preview/DEMO-SKU/3/W1",
        r#"{"write_authorized":false,"policy_version":"demo-risk-v1","status":"denied","reason":"insufficient_stock","gross_minor":null}"#,
    );
    let preview = client.credit_preview("DEMO-SKU", 3, "W1");
    assert_eq!(preview.unwrap_err(), invalid);
    server.join().unwrap();

    let (client, server) = fixture(
        "/v1/catalog/items/DEMO-SKU/price/10",
        r#"{"sku":"DEMO-SKU","quantity":10,"min_quantity":1,"unit":"ADET","unit_price_minor":"100","currency":"TRY","vat_basis_points":2000,"vat_included":false,"effective_at":"2020-01-01T00:00:00Z","valid_until":"2021-01-01T00:00:00Z"}"#,
    );
    let price = client.price("DEMO-SKU", 10);
    assert_eq!(price.unwrap_err(), GatewayError("not_found"));
    server.join().unwrap();
}

#[test]
fn lost_order_response_is_unknown_and_only_an_explicit_get_reconciles() {
    let (listener, url) = listener();
    assert!(OrderLabClient::new(&url, "").is_err());
    assert!(OrderLabClient::new("http://localhost:8747", "demo-a").is_err());
    assert!(OrderLabClient::new(&(url.clone() + "/"), "demo-a").is_err());
    let client = OrderLabClient::new(&url, "demo-a").unwrap();
    let invalid = client.submit("BAD/REF", "DEMO-SKU", 1, "W1");
    assert_eq!(invalid.unwrap_err(), GatewayError("invalid_input"));
    let server = thread::spawn(move || {
        let (mut stream, _) = listener.accept().unwrap();
        let body = request(&mut stream, "POST /v1/simulation/orders HTTP/1.1", "demo-a");
        assert_eq!(
            serde_json::from_slice::<Value>(&body).unwrap(),
            json!({"reference":"ORDER-LOST","sku":"DEMO-SKU","quantity":1,"warehouse":"W1"})
        );
        drop(stream);
        let (mut stream, _) = listener.accept().unwrap();
        request(
            &mut stream,
            "GET /v1/simulation/orders/ORDER-LOST HTTP/1.1",
            "demo-a",
        );
        let accepted = r#"{"status":"accepted","document":"SIM-0123456789abcdef"}"#;
        reply(&mut stream, 200, accepted);

        let (mut stream, _) = listener.accept().unwrap();
        request(
            &mut stream,
            "GET /v1/simulation/orders/MISSING HTTP/1.1",
            "demo-a",
        );
        reply(&mut stream, 200, r#"{"status":"no_local_record"}"#);

        let (mut stream, _) = listener.accept().unwrap();
        request(&mut stream, "POST /v1/simulation/orders HTTP/1.1", "demo-a");
        reply(&mut stream, 503, r#"{"code":"upstream_unavailable"}"#);
    });
    assert_eq!(
        client.submit("ORDER-LOST", "DEMO-SKU", 1, "W1").unwrap(),
        OrderOutcome::Unknown {
            reason: "reconcile_required".into()
        }
    );
    assert_eq!(
        client.reconcile("ORDER-LOST").unwrap(),
        OrderOutcome::Accepted {
            document: "SIM-0123456789abcdef".into()
        }
    );
    let missing = client.reconcile("MISSING").unwrap();
    assert_eq!(missing, OrderOutcome::NoLocalRecord {});
    let unavailable = client.submit("UNAVAILABLE", "DEMO-SKU", 1, "W1");
    assert_eq!(
        unavailable.unwrap_err(),
        GatewayError("upstream_unavailable")
    );
    server.join().unwrap();
}
