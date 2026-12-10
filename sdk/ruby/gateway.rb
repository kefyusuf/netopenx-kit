# frozen_string_literal: true

require 'date'
require 'json'
require 'net/http'
require 'time'
require 'timeout'

module NetOpenX
  class GatewayError < StandardError; end

  # Shared transport for the two local synthetic services; no vendor API.
  class LoopbackJsonClient
    BASE = %r{\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z}
    TOKEN = /\A[A-Za-z0-9_-]{0,64}\z/
    CODE = /\A[A-Z0-9][A-Z0-9_-]{0,63}\z/
    ERRORS = {
      400 => 'invalid_input', 401 => 'unauthenticated',
      404 => 'not_found', 503 => 'upstream_unavailable'
    }.freeze

    def initialize(base_url, token = '')
      match = BASE.match(base_url) if matches?(base_url, BASE)
      unless match && match[1].to_i <= 65_535 && matches?(token, TOKEN)
        raise GatewayError, 'invalid_config'
      end

      @port = match[1].to_i
      @token = token.dup.freeze
    end

    private

    def matches?(value, pattern)
      value.is_a?(String) && value.encoding.ascii_compatible? && value.valid_encoding? && pattern.match?(value)
    end

    def code?(value)
      matches?(value, CODE)
    end

    def whole?(value, max = 1_000_000)
      value.is_a?(Integer) && value.between?(1, max)
    end

    def request_json(path, body: nil, authorized: true, limit: 16_384, timeout: 1.5, errors: ERRORS)
      headers = { 'Accept' => 'application/json', 'Accept-Encoding' => 'identity' }
      request = body.nil? ? Net::HTTP::Get.new(path, headers) : Net::HTTP::Post.new(path, headers)
      request['Authorization'] = "Bearer #{@token}" if authorized && !@token.empty?
      unless body.nil?
        request['Content-Type'] = 'application/json'
        request.body = JSON.generate(body)
      end
      http = Net::HTTP.new('127.0.0.1', @port, nil)
      http.open_timeout = 0.45
      http.read_timeout = timeout
      http.write_timeout = timeout
      http.max_retries = 0
      result = nil
      Timeout.timeout(timeout) do
        http.start do |connection|
          connection.request(request) do |response|
            media = response['content-type'].to_s.split(';', 2)[0].to_s.strip.downcase
            encoding = response['content-encoding'].to_s.strip.downcase
            raise GatewayError, 'invalid_response' unless media == 'application/json' && ['', 'identity'].include?(encoding)

            raw = String.new(encoding: Encoding::BINARY)
            length = response.content_length
            raise GatewayError, 'invalid_response' if length && length > limit

            response.read_body do |chunk|
              raise GatewayError, 'invalid_response' if raw.bytesize + chunk.bytesize > limit

              raw << chunk.b
            end
            raw.force_encoding(Encoding::UTF_8)
            raise GatewayError, 'invalid_response' unless raw.valid_encoding? && (!length || raw.bytesize == length)

            result = JSON.parse(raw)
            raise GatewayError, 'invalid_response' unless result.is_a?(Hash)

            status = response.code.to_i
            if status != 200
              expected = errors[status]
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
  private_constant :LoopbackJsonClient

  # Read-only client for synthetic catalog and dealer data.
  class GatewayClient < LoopbackJsonClient
    QUANTITY = /\A(?:0|[1-9][0-9]{0,17})\.[0-9]{3}\z/
    TIMESTAMP = /\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/
    DATE = /\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/
    MINOR = /\A(?:0|[1-9][0-9]{0,17})\z/
    SIGNED_MINOR = /\A(?:0|-?[1-9][0-9]{0,17})\z/
    POSITIVE_TEXT = /\A[1-9][0-9]{0,17}\z/
    HEALTH = { 'status' => 'ok', 'component' => 'gateway' }.freeze
    STOCK_FIELDS = %w[available_quantity observed_at sku unit warehouse].freeze
    PRODUCT_FIELDS = %w[active attributes barcode name sku unit].freeze
    APPROVAL = %w[pending approved rejected].freeze
    ERP_APPROVAL = ['not_submitted', *APPROVAL].freeze
    FULFILLMENT = %w[not_started partial delivered].freeze

    def health
      result = request_json('/v1/health', authorized: false)
      raise GatewayError, 'invalid_response' unless result == HEALTH

      result
    end

    def stock(sku, warehouse)
      raise GatewayError, 'invalid_input' unless code?(sku) && code?(warehouse)

      result = request_json("/v1/catalog/items/#{sku}/warehouses/#{warehouse}/stock")
      unless result.keys.sort == STOCK_FIELDS && result['sku'] == sku && result['warehouse'] == warehouse &&
             code?(result['unit']) && matches?(result['available_quantity'], QUANTITY) && valid_stamp?(result['observed_at'])
        raise GatewayError, 'invalid_response'
      end

      result
    end

    def product(sku)
      raise GatewayError, 'invalid_input' unless code?(sku)

      result = request_json("/v1/catalog/items/#{sku}")
      attrs = result['attributes']
      barcode = result['barcode']
      unless result.keys.sort == PRODUCT_FIELDS && result['sku'] == sku && text?(result['name']) &&
             (barcode.nil? || matches?(barcode, /\A[0-9]{1,32}\z/)) && code?(result['unit']) &&
             boolean?(result['active']) && attrs.is_a?(Hash) && attrs.size <= 16 &&
             attrs.all? { |key, value| matches?(key, /\A[a-z][a-z0-9_-]{0,31}\z/) && text?(value) }
        raise GatewayError, 'invalid_response'
      end

      result
    end
    alias catalog product

    def price(sku, quantity)
      raise GatewayError, 'invalid_input' unless code?(sku) && whole?(quantity)

      result = request_json("/v1/catalog/items/#{sku}/price/#{quantity}")
      from, to = result.values_at('effective_at', 'valid_until')
      vat = result['vat_basis_points']
      unless result.size == 10 && result['sku'] == sku && quantity.eql?(result['quantity']) &&
             whole?(result['min_quantity'], quantity) && code?(result['unit']) &&
             matches?(result['unit_price_minor'], MINOR) && matches?(result['currency'], /\A[A-Z]{3}\z/) &&
             vat.is_a?(Integer) && vat.between?(0, 10_000) && boolean?(result['vat_included']) &&
             valid_stamp?(from) && valid_stamp?(to) && from < to
        raise GatewayError, 'invalid_response'
      end
      now = Time.now.utc.strftime('%Y-%m-%dT%H:%M:%SZ')
      raise GatewayError, 'not_found' unless now >= from && now < to

      result
    end

    def orders(from, to, approval = 'all')
      unless valid_date?(from) && valid_date?(to) && from <= to && ['all', *APPROVAL].include?(approval)
        raise GatewayError, 'invalid_input'
      end

      result = request_json("/v1/dealer/orders/#{from}/#{to}/#{approval}")
      orders = result['orders']
      raise GatewayError, 'invalid_response' unless result.size == 1 && orders.is_a?(Array)

      seen = {}
      previous = nil
      orders.each do |row|
        unless row.is_a?(Hash) && row.size == 5 && code?(row['reference']) &&
               valid_date?(row['date']) && row['date'].between?(from, to) &&
               APPROVAL.include?(row['portal_approval']) && ERP_APPROVAL.include?(row['erp_approval']) &&
               FULFILLMENT.include?(row['fulfillment']) && (approval == 'all' || row['portal_approval'] == approval)
          raise GatewayError, 'invalid_response'
        end
        key = "#{row['date']}/#{row['reference']}"
        raise GatewayError, 'invalid_response' if seen.key?(row['reference']) || (previous && key >= previous)

        seen[row['reference']] = true
        previous = key
      end
      result
    end

    def insights(from, to, currency)
      unless valid_date?(from) && valid_date?(to) && from <= to && %w[TRY USD].include?(currency)
        raise GatewayError, 'invalid_input'
      end

      result = request_json("/v1/dealer/insights/#{from}/#{to}/#{currency}")
      movements, documents, products = result.values_at('movements', 'open_documents', 'top_products')
      unless result.size == 9 && result.values_at('from', 'to', 'currency') == [from, to, currency] &&
             matches?(result['opening_minor'], SIGNED_MINOR) && matches?(result['closing_minor'], SIGNED_MINOR) &&
             matches?(result['total_open_minor'], MINOR) && movements.is_a?(Array) && documents.is_a?(Array) &&
             products.is_a?(Array) && products.size <= 5 &&
             movements.all? { |row| movement?(row, from, to) } &&
             documents.all? { |row| open_document?(row, to) } &&
             products.all? { |row| top_product?(row) }
        raise GatewayError, 'invalid_response'
      end

      result
    end

    def dealer_profile
      result = request_json('/v1/dealer/profile')
      unless result.size == 5 && code?(result['dealer_id']) && code?(result['account_code']) &&
             text?(result['display_name']) && boolean?(result['active']) && code?(result['payment_terms_code'])
        raise GatewayError, 'invalid_response'
      end

      result
    end
    alias profile dealer_profile

    def credit_preview(sku, quantity, warehouse)
      raise GatewayError, 'invalid_input' unless code?(sku) && whole?(quantity) && code?(warehouse)

      result = request_json("/v1/dealer/credit-preview/#{sku}/#{quantity}/#{warehouse}")
      status, reason = result.values_at('status', 'reason')
      evidence = %w[within_limit credit_limit_exceeded].include?(reason)
      decision = case status
                 when 'eligible' then reason == 'within_limit'
                 when 'review_required' then reason == 'credit_limit_exceeded'
                 when 'denied' then %w[credit_limit_exceeded dealer_inactive insufficient_stock].include?(reason)
                 when 'indeterminate' then matches?(reason, /\A(?:dealer|stock|price|risk)_[a-z_]{1,60}\z/)
                 end
      unless decision && result['write_authorized'] == false && matches?(result['policy_version'], /\Ademo-risk-v[1-9][0-9]*\z/) &&
             result.size == (evidence ? 7 : 4) &&
             (!evidence || (result['currency'] == 'TRY' && matches?(result['gross_minor'], MINOR) &&
                            matches?(result['available_credit_minor'], MINOR)))
        raise GatewayError, 'invalid_response'
      end

      result
    end

    private

    def boolean?(value)
      value == true || value == false
    end

    def text?(value)
      value.is_a?(String) && value.valid_encoding? && !value.strip.empty? && value.size <= 200
    end

    def valid_stamp?(value)
      matches?(value, TIMESTAMP) && Time.iso8601(value).utc.strftime('%Y-%m-%dT%H:%M:%SZ') == value
    rescue ArgumentError
      false
    end

    def valid_date?(value)
      matches?(value, DATE) && Date.iso8601(value, Date::GREGORIAN).iso8601 == value
    rescue ArgumentError
      false
    end

    def movement?(row, from, to)
      row.is_a?(Hash) && row.size == 5 && code?(row['document']) &&
        valid_date?(row['date']) && row['date'].between?(from, to) &&
        matches?(row['debit_minor'], MINOR) && matches?(row['credit_minor'], MINOR) &&
        matches?(row['balance_minor'], SIGNED_MINOR)
    end

    def open_document?(row, to)
      row.is_a?(Hash) && row.size == 3 && code?(row['document']) &&
        valid_date?(row['due_date']) && row['due_date'] > to && matches?(row['open_minor'], POSITIVE_TEXT)
    end

    def top_product?(row)
      row.is_a?(Hash) && row.size == 3 && code?(row['sku']) && code?(row['base_unit']) &&
        matches?(row['net_base_milli'], POSITIVE_TEXT)
    end
  end

  # The separately configured synthetic order lab, never the read gateway.
  class OrderLabClient < LoopbackJsonClient
    ROUTE = '/v1/simulation/orders'
    LAB_ERRORS = ERRORS.merge(
      405 => 'method_not_allowed', 413 => 'payload_too_large', 415 => 'unsupported_media_type'
    ).freeze
    UNKNOWN = { 'status' => 'unknown', 'reason' => 'reconcile_required' }.freeze

    def initialize(base_url, token)
      raise GatewayError, 'invalid_config' unless %w[demo-a demo-b].include?(token)

      super
    end

    def submit(reference, sku, quantity, warehouse)
      unless code?(reference) && code?(sku) && whole?(quantity, 1_000) && code?(warehouse)
        raise GatewayError, 'invalid_input'
      end

      order = { reference: reference, sku: sku, quantity: quantity, warehouse: warehouse }
      outcome(request_json(ROUTE, body: order, limit: 4096, timeout: 3, errors: LAB_ERRORS), reconcile: false)
    rescue GatewayError => e
      raise unless %w[unreachable invalid_response].include?(e.message)

      # The POST may have committed. Preserve the reference and reconcile without resending.
      UNKNOWN.dup
    end

    def reconcile(reference)
      raise GatewayError, 'invalid_input' unless code?(reference)

      outcome(request_json("#{ROUTE}/#{reference}", limit: 4096, timeout: 3, errors: LAB_ERRORS), reconcile: true)
    end

    private

    def outcome(result, reconcile:)
      valid = case result['status']
              when 'accepted' then result.size == 2 && matches?(result['document'], /\ASIM-[a-f0-9]{16}\z/)
              when 'unknown' then result == UNKNOWN
              when 'no_local_record' then reconcile && result.size == 1
              when 'conflict', 'denied', 'review_required'
                result.size == 2 && matches?(result['reason'], /\A[a-z][a-z_0-9]{0,63}\z/)
              end
      raise GatewayError, 'invalid_response' unless valid

      result
    end
  end

  def self.run_demo_command(argv, env: ENV, output: $stdout)
    command, *args = argv
    result = case [command, *args]
             in ['submit', reference, sku, count, warehouse]
               OrderLabClient.new(env['NETOPENX_ORDER_LAB_URL'], env['NETOPENX_ORDER_LAB_TOKEN'])
                             .submit(reference, sku, demo_quantity(count), warehouse)
             in ['reconcile', reference]
               OrderLabClient.new(env['NETOPENX_ORDER_LAB_URL'], env['NETOPENX_ORDER_LAB_TOKEN']).reconcile(reference)
             else
               client = GatewayClient.new(env['NETOPENX_GATEWAY_URL'], env.fetch('NETOPENX_GATEWAY_TOKEN', ''))
               case [command, *args]
               in ['health'] then client.health
               in ['catalog' | 'product', sku] then client.product(sku)
               in ['stock', sku, warehouse] then client.stock(sku, warehouse)
               in ['price', sku, count] then client.price(sku, demo_quantity(count))
               in ['orders', from, to, approval] then client.orders(from, to, approval)
               in ['insights', from, to, currency] then client.insights(from, to, currency)
               in ['profile'] then client.dealer_profile
               in ['credit-preview', sku, count, warehouse] then client.credit_preview(sku, demo_quantity(count), warehouse)
               else raise GatewayError, 'invalid_input'
               end
             end
    output.puts JSON.generate(result)
    0
  rescue GatewayError => e
    output.puts JSON.generate('code' => e.message)
    2
  end

  def self.demo_quantity(value)
    raise GatewayError, 'invalid_input' unless /\A[1-9][0-9]{0,6}\z/.match?(value)

    value.to_i
  end
  private_class_method :demo_quantity
end

exit NetOpenX.run_demo_command(ARGV) if $PROGRAM_NAME == __FILE__
