# Katkı rehberi

[English](#english)

- Bir SDK’yı değiştiriyorsan o dilin `sdk/<dil>/tests/` ve gerekiyorsa `examples/` klasörünü güncelle.
- HTTP davranışı değişiyorsa [sözleşmeyi](contracts/v1/) ve etkilenen SDK’nın kendi testlerini güncelle. Beklenen sonucu para ve stokta kayan nokta sayısına dönüştürme.
- PR’da davranışın ne olduğunu, nasıl test ettiğini ve hangi sınırların değişmediğini belirt. Temiz kabul testi: `bash sdk/acceptance.sh`.
- Örnekler yalnızca sentetik veri kullanır. Gerçek ERP’ye istek, müşteri kayıtları, iç ağ adresleri ve kimlik bilgileri ekleme.

## English

- Update the SDK’s own `sdk/<language>/tests/` and, when appropriate, `examples/` when changing that SDK.
- When HTTP behavior changes, update the [contract](contracts/v1/) and the affected SDK’s own tests. Do not coerce exact money or stock values to floating point.
- Describe the behavior, verification and relevant limits in the pull request. Run `bash sdk/acceptance.sh` for clean-source acceptance.
- Use synthetic fixtures only. Do not send live ERP requests or commit customer records, internal endpoints or credentials.
