# frozen_string_literal: true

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

def with_stock_response(status, body)
  TCPServer.open('127.0.0.1', 0) do |server|
    worker = Thread.new do
      socket = server.accept
      request = []
      while (line = socket.gets) && line != "\r\n"
        request << line.chomp
      end
      check(request.first == 'GET /v1/catalog/items/DEMO-SKU/warehouses/W1/stock HTTP/1.1', 'stock route')
      check(request.any? { |h| h.match?(/\AAuthorization: Bearer demo-a\z/i) }, 'scoped bearer')
      socket.write("HTTP/1.1 #{status}\r\nContent-Type: application/json\r\n" \
                   "Content-Length: #{body.bytesize}\r\nConnection: close\r\n\r\n#{body}")
    ensure
      socket&.close
    end
    yield NetOpenX::GatewayClient.new("http://127.0.0.1:#{server.addr[1]}", 'demo-a')
    worker.value
  ensure
    worker&.kill
  end
end

expect_error('invalid_config') { NetOpenX::GatewayClient.new('http://localhost:8747', 'demo-a') }

zero = '{"sku":"DEMO-SKU","warehouse":"W1","unit":"ADET","available_quantity":"0.000","observed_at":"2026-12-10T00:00:00Z"}'
with_stock_response('200 OK', zero) do |client|
  check(client.stock('DEMO-SKU', 'W1').fetch('available_quantity') == '0.000', 'zero is exact text')
end
with_stock_response('503 Service Unavailable', '{"code":"upstream_unavailable"}') do |client|
  expect_error('upstream_unavailable') { client.stock('DEMO-SKU', 'W1') }
end
with_stock_response('200 OK', zero.sub('"0.000"', '0')) do |client|
  expect_error('invalid_response') { client.stock('DEMO-SKU', 'W1') }
end

puts 'PASS Ruby SDK stock tests'
