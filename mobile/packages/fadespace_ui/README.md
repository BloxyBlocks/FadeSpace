# fadespace_ui

Tema Material 3 y componentes compartidos de FadeSpace para la app del barbero (y futuras apps
Flutter del monorepo). Paquete interno (`publish_to: none`), pensado para *mobile-first*: base de
360 px, texto mínimo de 16 sp, objetivos táctiles de al menos 48 dp y alto contraste para el
**Modo Silla**.

## Contenido

Exportado desde `package:fadespace_ui/fadespace_ui.dart`:

- `FadeSpaceTheme`: tema claro/oscuro (`FadeSpaceTheme.light()`, `FadeSpaceTheme.dark()`) derivado
  de la semilla `0xFF0F5132`, con Material 3, cuerpo ≥ 16 sp y botones/iconos de al menos 48 dp.
- `PrimaryActionButton`: acción primaria de 64 dp de alto, texto grande, respuesta háptica y estado
  de carga (`isLoading`) que deshabilita el botón.
- `StatusPill`: etiqueta compacta de estado (en línea, en silla, en espera…) con icono y color
  opcionales.

## Uso

```dart
import 'package:fadespace_ui/fadespace_ui.dart';
import 'package:flutter/material.dart';

MaterialApp(
  theme: FadeSpaceTheme.light(),
  darkTheme: FadeSpaceTheme.dark(),
  home: Scaffold(
    body: Column(
      children: [
        const StatusPill(label: 'En línea', icon: Icons.wifi),
        PrimaryActionButton(
          label: 'Cliente en Silla',
          onPressed: () {},
        ),
      ],
    ),
  ),
);
```

## Desarrollo y pruebas

El paquete forma parte del workspace Melos en `mobile/` (Dart `^3.14.0`, Flutter `>= 3.50.0`,
dependencia `material_ui ^1.11.0`).

```bash
cd mobile
flutter analyze
dart run melos exec --dir-exists=test -- flutter test
```

Las pruebas del paquete (`test/ui_test.dart`) cubren el tema (16 sp / 48 dp), la altura de 64 dp y
respuesta al toque de `PrimaryActionButton`, el estado de carga deshabilitado y la ausencia de
desbordes a 360 px con escala de texto 1,3×.
