# frozen_string_literal: true

require_relative '../gateway'

client = NetOpenX::GatewayClient.new(ENV.fetch('NETOPENX_GATEWAY_URL'), ENV.fetch('NETOPENX_GATEWAY_TOKEN', ''))
stock = client.stock('DEMO-SKU', 'EXACT')
puts "#{stock.fetch('available_quantity')} #{stock.fetch('unit')}"
