# frozen_string_literal: true

require 'json'
require 'net/http'
require 'time'
require 'timeout'

module NetOpenX
  # Read-only client for the local synthetic fixture, not the vendor API.
  class GatewayError < StandardError; end

  class GatewayClient
    BASE = %r{\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z}
    TOKEN = /\A[A-Za-z0-9_-]{0,64}\z/
    CODE = /\A[A-Z0-9][A-Z0-9_-]{0,63}\z/
    QUANTITY = /\A(?:0|[1-9][0-9]{0,17})\.[0-9]{3}\z/
    TIMESTAMP = /\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/
    MAX_BODY = 16_384
    ERRORS = {
      400 => 'invalid_input', 401 => 'unauthenticated',
      404 => 'not_found', 503 => 'upstream_unavailable'
    }.freeze
    HEALTH = { 'status' => 'ok', 'component' => 'gateway' }.freeze
    STOCK_FIELDS = %w[available_quantity observed_at sku unit warehouse].freeze

    def initialize(base_url, token = '')
      match = BASE.match(base_url) if base_url.is_a?(String)
      unless match && match[1].to_i <= 65_535 && token.is_a?(String) && TOKEN.match?(token)
        raise GatewayError, 'invalid_config'
      end

      @port = match[1].to_i
      @token = token.dup.freeze
    end

    def health
      result = get('/v1/health')
      raise GatewayError, 'invalid_response' unless result == HEALTH

      result
    end

    def stock(sku, warehouse)
      raise GatewayError, 'invalid_input' unless code?(sku) && code?(warehouse)

      result = get("/v1/catalog/items/#{sku}/warehouses/#{warehouse}/stock", authorized: true)
      quantity = result['available_quantity']
      stamp = result['observed_at']
      unless result.keys.sort == STOCK_FIELDS && result['sku'] == sku && result['warehouse'] == warehouse &&
             code?(result['unit']) && quantity.is_a?(String) && QUANTITY.match?(quantity) && valid_stamp?(stamp)
        raise GatewayError, 'invalid_response'
      end

      result
    end

    private

    def code?(value)
      value.is_a?(String) && CODE.match?(value)
    end

    def valid_stamp?(value)
      value.is_a?(String) && TIMESTAMP.match?(value) &&
        Time.iso8601(value).utc.strftime('%Y-%m-%dT%H:%M:%SZ') == value
    rescue ArgumentError
      false
    end

    def get(path, authorized: false)
      request = Net::HTTP::Get.new(path, 'Accept' => 'application/json', 'Accept-Encoding' => 'identity')
      request['Authorization'] = "Bearer #{@token}" if authorized && !@token.empty?
      http = Net::HTTP.new('127.0.0.1', @port, nil)
      http.open_timeout = 0.45
      http.read_timeout = 1.5
      http.write_timeout = 1.5
      http.max_retries = 0
      result = nil
      Timeout.timeout(1.5) do
        http.start do |connection|
          connection.request(request) do |response|
            media = response['content-type'].to_s.split(';', 2)[0].to_s.strip.downcase
            encoding = response['content-encoding'].to_s.strip.downcase
            raise GatewayError, 'invalid_response' unless media == 'application/json' && ['', 'identity'].include?(encoding)

            body = String.new(encoding: Encoding::UTF_8)
            response.read_body do |chunk|
              raise GatewayError, 'invalid_response' if body.bytesize + chunk.bytesize > MAX_BODY

              body << chunk.b
            end
            body.force_encoding(Encoding::UTF_8)
            raise GatewayError, 'invalid_response' unless body.valid_encoding?

            result = JSON.parse(body)
            raise GatewayError, 'invalid_response' unless result.is_a?(Hash)

            status = response.code.to_i
            if status != 200
              expected = ERRORS[status]
              raise GatewayError, 'invalid_response' unless expected && result == { 'code' => expected }

              raise GatewayError, expected
            end
          end
        end
      end
      result
    rescue JSON::ParserError, Net::HTTPBadResponse, Net::HTTPHeaderSyntaxError
      raise GatewayError, 'invalid_response'
    rescue Timeout::Error, SystemCallError, IOError
      raise GatewayError, 'unreachable'
    end
  end
end

if $PROGRAM_NAME == __FILE__
  begin
    client = NetOpenX::GatewayClient.new(ENV['NETOPENX_GATEWAY_URL'], ENV.fetch('NETOPENX_GATEWAY_TOKEN', ''))
    result = if ARGV == ['health']
               client.health
             elsif ARGV.length == 3 && ARGV[0] == 'stock'
               client.stock(ARGV[1], ARGV[2])
             else
               raise NetOpenX::GatewayError, 'invalid_input'
             end
    puts JSON.generate(result)
  rescue NetOpenX::GatewayError => e
    puts JSON.generate('code' => e.message)
    exit 2
  end
end
