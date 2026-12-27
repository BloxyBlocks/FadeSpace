# barber_app

App Flutter del barbero de FadeSpace (F1: esqueleto navegable; E-10 completará la agenda en vivo,
el Modo Silla y el cobro en un toque).

## Estado actual

- Material 3 con `FadeSpaceTheme` (claro/oscuro), localización `es_CO` y `ProviderScope` de
  Riverpod.
- Navegación con `go_router` (`ADR-007`) en cuatro ramas: `/agenda`, `/chair` (Modo Silla),
  `/earnings` y `/settings`.
- Depende de los paquetes internos `fadespace_core`, `fadespace_api`, `fadespace_ui` y
  `fadespace_realtime` (todos en el workspace Melos).

## Ejecutar y probar

```bash
cd mobile
flutter pub get
cd apps/barber_app
flutter run
flutter test
```

Desde `mobile/` también se validan formato, análisis y pruebas de todo el workspace:

```bash
dart format --output=none --set-exit-if-changed .
flutter analyze
dart run melos exec --dir-exists=test -- flutter test
```

La distribución interna (identificadores, firma y cuentas de tienda) se decide en `D-07` de
`docs/05-decisiones-y-pendientes.md`.
