# frozen_string_literal: true

require 'open3'
require 'rbconfig'
require 'socket'
require_relative '../gateway'

def check(condition, label)
  raise "FAIL: #{label}" unless condition
end

def expect_error(code)
  yield
  raise "FAIL: expected #{code}"
rescue NetOpenX::GatewayError => e
  check(e.message == code, "expected #{code}, got #{e.message}")
end

def with_response(route, data, status: '200 OK', method: 'GET', token: 'demo-a', input: nil)
  TCPServer.open('127.0.0.1', 0) do |server|
    worker = Thread.new do
      socket = server.accept
      check(socket.gets == "#{method} #{route} HTTP/1.1\r\n", "#{method} #{route}")
      headers = {}
      while (line = socket.gets) && line != "\r\n"
        key, value = line.chomp.split(': ', 2)
        headers[key.downcase] = value
      end
      check(headers['authorization'] == (token && "Bearer #{token}"), 'bearer scope')
      if input
        check(headers['content-type'] == 'application/json', 'JSON request content type')
        check(JSON.parse(socket.read(Integer(headers.fetch('content-length')))) == input, 'exact POST fields')
      end
      unless data.nil?
        body = data.is_a?(String) ? data : JSON.generate(data)
        socket.write("HTTP/1.1 #{status}\r\nContent-Type: application/json\r\n" \
                     "Content-Length: #{body.bytesize}\r\nConnection: close\r\n\r\n#{body}")
      end
    ensure
      socket&.close
    end
    yield "http://127.0.0.1:#{server.addr[1]}"
    check(worker.join(2), 'request reached the fixture')
    check(!IO.select([server], nil, nil, 0), 'no automatic retry')
  ensure
    worker&.kill
  end
end

def with_gateway(method, args, route, data, **options)
  with_response(route, data, **options) do |url|
    yield NetOpenX::GatewayClient.new(url, options.fetch(:token, 'demo-a') || '').public_send(method, *args)
  end
end

def cli(env, *args)
  demo = File.expand_path('../examples/demo.rb', __dir__)
  out, err, status = Open3.capture3(env, RbConfig.ruby, demo, *args)
  check(err.empty?, 'CLI stderr is empty')
  [status.exitstatus, JSON.parse(out)]
end

expect_error('invalid_config') { NetOpenX::GatewayClient.new('http://localhost:8747', 'demo-a') }
expect_error('invalid_config') { NetOpenX::GatewayClient.new('http://127.0.0.1:8747?dealer=B', 'demo-a') }
expect_error('invalid_config') { NetOpenX::GatewayClient.new('http://127.0.0.1:8747', "demo-a\r\n") }

health = { 'status' => 'ok', 'component' => 'gateway' }
with_response('/v1/health', health, token: nil) do |url|
  check(NetOpenX::GatewayClient.new(url, 'demo-a').health == health, 'health is unauthenticated')
end

stock_route = '/v1/catalog/items/DEMO-SKU/warehouses/W1/stock'
zero = { 'sku' => 'DEMO-SKU', 'warehouse' => 'W1', 'unit' => 'ADET',
         'available_quantity' => '0.000', 'observed_at' => '2026-12-10T00:00:00Z' }
with_gateway(:stock, %w[DEMO-SKU W1], stock_route, zero) do |result|
  check(result == zero, 'zero is exact text')
end
with_response(stock_route, { 'code' => 'upstream_unavailable' }, status: '503 Service Unavailable') do |url|
  expect_error('upstream_unavailable') { NetOpenX::GatewayClient.new(url, 'demo-a').stock('DEMO-SKU', 'W1') }
end
with_response(stock_route, zero.merge('available_quantity' => 0)) do |url|
  expect_error('invalid_response') { NetOpenX::GatewayClient.new(url, 'demo-a').stock('DEMO-SKU', 'W1') }
end

product = { 'sku' => 'DEMO-SKU', 'name' => 'Örnek ürün', 'barcode' => '0001',
            'unit' => 'ADET', 'active' => true, 'attributes' => { 'color' => 'Blue' } }
with_gateway(:product, ['DEMO-SKU'], '/v1/catalog/items/DEMO-SKU', product) do |result|
  check(result == product, 'product preserves Turkish strings and barcode')
end
quote = { 'sku' => 'DEMO-SKU', 'quantity' => 10, 'min_quantity' => 10, 'unit' => 'ADET',
          'unit_price_minor' => '9007199254740993', 'currency' => 'TRY', 'vat_basis_points' => 2000,
          'vat_included' => false, 'effective_at' => '2000-01-01T00:00:00Z', 'valid_until' => '2099-01-01T00:00:00Z' }
price_route = '/v1/catalog/items/DEMO-SKU/price/10'
with_gateway(:price, ['DEMO-SKU', 10], price_route, quote) do |result|
  check(result == quote, 'quote preserves exact monetary evidence')
end
with_response(price_route, quote.merge('unit_price_minor' => 9007199254740993)) do |url|
  expect_error('invalid_response') { NetOpenX::GatewayClient.new(url, 'demo-a').price('DEMO-SKU', 10) }
end

from, to = %w[2026-01-01 2026-01-31]
orders = { 'orders' => [{ 'reference' => 'ORDER-1', 'date' => from,
                         'portal_approval' => 'approved', 'erp_approval' => 'pending', 'fulfillment' => 'partial' }] }
with_gateway(:orders, [from, to, 'approved'], "/v1/dealer/orders/#{from}/#{to}/approved", orders) do |result|
  check(result == orders, 'order states are independent')
end
insights = {
  'from' => from, 'to' => to, 'currency' => 'TRY', 'opening_minor' => '0', 'closing_minor' => '-400',
  'movements' => [{ 'document' => 'DOC-A', 'date' => from, 'debit_minor' => '0', 'credit_minor' => '400',
                    'balance_minor' => '-400' }],
  'total_open_minor' => '500', 'open_documents' => [{ 'document' => 'DOC-B', 'due_date' => '2026-02-01',
                                                      'open_minor' => '500' }],
  'top_products' => [{ 'sku' => 'DEMO-SKU', 'base_unit' => 'ADET', 'net_base_milli' => '1000' }]
}
with_gateway(:insights, [from, to, 'TRY'], "/v1/dealer/insights/#{from}/#{to}/TRY", insights) do |result|
  check(result == insights, 'all movement, balance, document, and quantity values remain exact strings')
end
with_response("/v1/dealer/insights/#{from}/#{to}/TRY", insights.merge('opening_minor' => 0)) do |url|
  expect_error('invalid_response') { NetOpenX::GatewayClient.new(url, 'demo-a').insights(from, to, 'TRY') }
end
profile = { 'dealer_id' => 'DEALER-B', 'account_code' => 'CARI-B', 'display_name' => 'Bayi B',
            'active' => true, 'payment_terms_code' => 'NET30' }
with_gateway(:dealer_profile, [], '/v1/dealer/profile', profile, token: 'demo-b') do |result|
  check(result == profile, 'profile preserves dealer scope')
end
preview = { 'write_authorized' => false, 'policy_version' => 'demo-risk-v1', 'status' => 'eligible',
            'reason' => 'within_limit', 'currency' => 'TRY', 'gross_minor' => '432000',
            'available_credit_minor' => '600000' }
preview_route = '/v1/dealer/credit-preview/DEMO-SKU/3/W1'
with_gateway(:credit_preview, ['DEMO-SKU', 3, 'W1'], preview_route, preview) do |result|
  check(result == preview, 'preview is exact and cannot authorize writes')
end
with_response(preview_route, preview.merge('write_authorized' => true)) do |url|
  expect_error('invalid_response') { NetOpenX::GatewayClient.new(url, 'demo-a').credit_preview('DEMO-SKU', 3, 'W1') }
end

base = 'http://127.0.0.1:65535'
gateway = NetOpenX::GatewayClient.new(base, 'demo-a')
expect_error('invalid_input') { gateway.product('DEMO-SKU?dealer=demo-b') }
expect_error('invalid_input') { gateway.price('DEMO-SKU', '001') }
expect_error('invalid_input') { gateway.orders('2026-02-29', to, 'all') }
expect_error('invalid_input') { gateway.insights(from, to, 'TRY/../../stock') }
expect_error('invalid_input') { gateway.credit_preview('DEMO-SKU', 3, '../W1') }

expect_error('invalid_config') { NetOpenX::OrderLabClient.new('http://localhost:8748', 'demo-a') }
expect_error('invalid_config') { NetOpenX::OrderLabClient.new(base, 'read-token') }
lab = NetOpenX::OrderLabClient.new(base, 'demo-a')
expect_error('invalid_input') { lab.reconcile('TEST%2FORD') }
expect_error('invalid_input') { lab.submit('RUBY-ORDER', 'DEMO-SKU', 1001, 'W1') }

order = { 'reference' => 'RUBY-ORDER', 'sku' => 'DEMO-SKU', 'quantity' => 1, 'warehouse' => 'W1' }
fields = ['RUBY-ORDER', 'DEMO-SKU', 1, 'W1']
order_route = '/v1/simulation/orders'
accepted = { 'status' => 'accepted', 'document' => 'SIM-1234567890abcdef' }
unknown = { 'status' => 'unknown', 'reason' => 'reconcile_required' }
with_response(order_route, accepted, method: 'POST', input: order) do |url|
  check(NetOpenX::OrderLabClient.new(url, 'demo-a').submit(*fields) == accepted, 'synthetic accepted result')
end
with_response(order_route, nil, method: 'POST', input: order) do |url|
  check(NetOpenX::OrderLabClient.new(url, 'demo-a').submit(*fields) == unknown, 'dropped POST response needs reconciliation')
end
with_response(order_route, { 'status' => 'no_local_record' }, method: 'POST', input: order) do |url|
  check(NetOpenX::OrderLabClient.new(url, 'demo-a').submit(*fields) == unknown, 'invalid POST response is ambiguous')
end
with_response(order_route, ' ' * 4097, method: 'POST', input: order) do |url|
  check(NetOpenX::OrderLabClient.new(url, 'demo-a').submit(*fields) == unknown, 'oversized POST response is ambiguous')
end
with_response(order_route, { 'code' => 'upstream_unavailable' }, method: 'POST', input: order,
              status: '503 Service Unavailable') do |url|
  expect_error('upstream_unavailable') { NetOpenX::OrderLabClient.new(url, 'demo-a').submit(*fields) }
end
with_response("#{order_route}/RUBY-ORDER", accepted) do |url|
  check(NetOpenX::OrderLabClient.new(url, 'demo-a').reconcile('RUBY-ORDER') == accepted, 'explicit reconciliation')
end

with_response(price_route, quote, token: 'demo-b') do |url|
  env = { 'NETOPENX_GATEWAY_URL' => url, 'NETOPENX_GATEWAY_TOKEN' => 'demo-b',
          'NETOPENX_ORDER_LAB_URL' => base, 'NETOPENX_ORDER_LAB_TOKEN' => 'demo-a' }
  check(cli(env, 'price', 'DEMO-SKU', '10') == [0, quote], 'CLI price takes no warehouse')
end
with_response("#{order_route}/RUBY-ORDER", { 'status' => 'no_local_record' }, token: 'demo-b') do |url|
  env = { 'NETOPENX_GATEWAY_URL' => url, 'NETOPENX_GATEWAY_TOKEN' => 'demo-a',
          'NETOPENX_ORDER_LAB_URL' => url, 'NETOPENX_ORDER_LAB_TOKEN' => 'demo-b' }
  check(cli(env, 'reconcile', 'RUBY-ORDER') == [0, { 'status' => 'no_local_record' }], 'CLI uses only the lab credentials')
end
check(cli({ 'NETOPENX_GATEWAY_URL' => base, 'NETOPENX_GATEWAY_TOKEN' => 'demo-a',
            'NETOPENX_ORDER_LAB_URL' => nil, 'NETOPENX_ORDER_LAB_TOKEN' => nil },
          'submit', 'RUBY-ORDER', 'DEMO-SKU', '1', 'W1') == [2, { 'code' => 'invalid_config' }],
      'order lab credentials never fall back to gateway credentials')

puts 'PASS Ruby SDK synthetic gateway and order lab tests'
