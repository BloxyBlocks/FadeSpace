# fadespace_core

Núcleo compartido de FadeSpace para la app del barbero y futuras apps Flutter del monorepo.
Paquete interno (`publish_to: none`) sin dependencias de UI ni de red.

## Contenido

Exportado desde `package:fadespace_core/fadespace_core.dart`:

- `Money`: importe exacto en unidades mínimas (`int`), sin `double`; `fromMinorUnits`, `parse`,
  `zero`, suma/resta/comparación con la misma moneda y `toDecimalString` (por defecto `COP`,
  2 decimales).
- `Result<T>`: `Ok<T>` o `Err<T>`, con `isOk`, `valueOrNull` y `failureOrNull`.
- `AppFailure`: errores tipados con `code`, `message` y `details` (`ValidationFailure`,
  `DomainFailure`, `NetworkFailure`, `UnauthorizedFailure`, `UnknownFailure`).

## Uso

```dart
import 'package:fadespace_core/fadespace_core.dart';

final total = Money.parse('25000.50') + Money.parse('5000.00');
final result = Result<int>.ok(1);
```

## Desarrollo y pruebas

El paquete forma parte del workspace Melos en `mobile/` (Dart `^3.14.0`, Flutter `>= 3.50.0`).

```bash
cd mobile
flutter analyze
dart run melos exec --dir-exists=test -- flutter test
```

Pruebas (`test/money_test.dart`): parseo exacto, rechazo de formatos inválidos, operaciones,
monedas distintas, comparación y `Result`/`AppFailure`.
