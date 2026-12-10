# Katkı rehberi

[English](#english)

- Bir SDK’yı değiştiriyorsan o dilin `sdk/<dil>/tests/` ve gerekiyorsa `examples/` klasörünü güncelle.
- Diller arası davranış değişiyorsa [HTTP sözleşmeleri](contracts/v1/) ve [ortak senaryolar](docs/tr/demo-kabul.md) birlikte güncellenmeli. Beklenen sonucu para ve stokta kayan nokta sayısına dönüştürme.
- PR’da davranışın ne olduğunu, nasıl test ettiğini ve hangi sınırların değişmediğini belirt. Temiz kabul testi: `bash sdk/conformance/acceptance.sh`.
- Örnekler yalnızca sentetik veri kullanır. Gerçek ERP’ye istek, müşteri kayıtları, iç ağ adresleri ve kimlik bilgileri ekleme.

## English

- Update the SDK’s own `sdk/<language>/tests/` and, when appropriate, `examples/` when changing that SDK.
- Cross-SDK behavior changes belong in both the [HTTP contracts](contracts/v1/) and [shared scenarios](docs/en/demo-acceptance.md). Do not coerce exact money or stock values to floating point.
- Describe the behavior, verification and relevant limits in the pull request. Run `bash sdk/conformance/acceptance.sh` for clean-source acceptance.
- Use synthetic fixtures only. Do not send live ERP requests or commit customer records, internal endpoints or credentials.
