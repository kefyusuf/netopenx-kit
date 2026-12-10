use netopenx_kit_rust::{GatewayClient, GatewayError};
use std::{
    io::{BufRead, BufReader, Write},
    net::TcpListener,
    thread,
    time::Duration,
};

#[test]
fn scoped_stock_preserves_exact_quantity() {
    let listener = TcpListener::bind(("127.0.0.1", 0)).unwrap();
    let url = format!("http://{}", listener.local_addr().unwrap());
    let client = GatewayClient::new(&url, "demo-a").unwrap();
    let fixture = thread::spawn(move || {
        let (mut stream, _) = listener.accept().unwrap();
        stream
            .set_read_timeout(Some(Duration::from_secs(2)))
            .unwrap();
        let mut input = BufReader::new(&mut stream);
        let mut request_line = String::new();
        input.read_line(&mut request_line).unwrap();
        assert_eq!(
            request_line.trim_end(),
            "GET /v1/catalog/items/DEMO-SKU/warehouses/EXACT/stock HTTP/1.1"
        );
        let mut has_token = false;
        for line in input.lines() {
            let line = line.unwrap();
            if line.is_empty() {
                break;
            }
            if let Some((name, value)) = line.split_once(':') {
                has_token |=
                    name.eq_ignore_ascii_case("authorization") && value.trim() == "Bearer demo-a";
            }
        }
        assert!(has_token);
        let body = r#"{"sku":"DEMO-SKU","warehouse":"EXACT","unit":"ADET","available_quantity":"9007199254740993.001","observed_at":"2026-12-10T00:00:00Z"}"#;
        write!(
            stream,
            "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: {}\r\nConnection: close\r\n\r\n{body}",
            body.len()
        )
        .unwrap();
    });
    let stock = client.stock("DEMO-SKU", "EXACT").unwrap();
    fixture.join().unwrap();
    assert_eq!(stock.available_quantity, "9007199254740993.001");
}

#[test]
fn invalid_stock_input_is_rejected_before_transport() {
    let client = GatewayClient::new("http://127.0.0.1:1", "demo-a").unwrap();
    assert_eq!(
        client.stock("BAD/SKU", "W1").unwrap_err(),
        GatewayError("invalid_input")
    );
}
