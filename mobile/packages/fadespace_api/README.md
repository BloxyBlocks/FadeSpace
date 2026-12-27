# fadespace_api

Cliente HTTP de FadeSpace sobre Dio para `/api/v1`. Paquete interno (`publish_to: none`) que
centraliza cabeceras multi-tenant, versión de cliente, token, claves de idempotencia y traducción
de errores a fallos de dominio de `fadespace_core`.

## Contenido

Exportado desde `package:fadespace_api/fadespace_api.dart`:

- `ApiConfig`: `baseUrl`, `tenantDomain` (se envía como `X-Tenant-Domain`; nunca `tenant_id`) y
  `clientVersion` (`X-Client-Version`).
- `FadeSpaceApiClient`: `getJson`, `postJson` y `delete`. Añade `Accept: application/json`,
  `Authorization: Bearer <token>` mediante `TokenProvider` e `Idempotency-Key` automática en
  `POST` (`SecureIdempotencyKeyGenerator`).
- `ApiException` y `mapDioException`: convierten respuestas `401`/`403`, `422`, otros `4xx`, red
  caída y errores desconocidos en `UnauthorizedFailure`, `ValidationFailure`, `DomainFailure`,
  `NetworkFailure` y `UnknownFailure`.

## Uso

```dart
import 'package:fadespace_api/fadespace_api.dart';

final api = FadeSpaceApiClient(
  config: const ApiConfig(
    baseUrl: 'https://staging.example.com',
    tenantDomain: 'barberia.example.com',
  ),
  tokenProvider: () async => sessionToken,
);

final availability = await api.getJson(
  '/api/v1/availability',
  query: {'barber_id': 1, 'date': '2026-12-27'},
);
```

## Desarrollo y pruebas

El paquete forma parte del workspace Melos en `mobile/` (Dart `^3.14.0`, Flutter `>= 3.50.0`,
`dio ^5.11.1`, `fadespace_core ^0.1.0`).

```bash
cd mobile
flutter analyze
dart run melos exec --dir-exists=test -- flutter test
```

Pruebas (`test/api_client_test.dart`): cabeceras enviadas, `Idempotency-Key` generada y explícita,
traducción de `401`, `422` y errores de red/dominio.
