import 'dart:async';

import 'package:fadespace_realtime/src/realtime_client.dart';

/// Acción de sondeo REST que obtiene un snapshot para resincronizar la vista.
typedef RealtimePollCallback = Future<void> Function();

/// Sondeo REST de respaldo mientras el WebSocket no está conectado
/// (RNF-15, T-208, ESC-25).
///
/// - Al iniciar sin conexión, o al caer/reintentar el WebSocket, sondea de
///   inmediato y luego cada `interval` (por defecto 15 s).
/// - Al pasar a [RealtimeConnectionState.connected] detiene el temporizador.
/// - Nunca lanza excepciones del sondeo hacia el llamador: los fallos se
///   notifican a `onError` (si se proporciona) y el ciclo continúa.
/// - Evita solapamientos si un sondeo tarda más que el intervalo.
final class RealtimePollingFallback {
  new({
    required this._client,
    required this._onPoll,
    this.interval = const Duration(seconds: 15),
    this.pollImmediately = true,
    this._onError,
  });

  final ReverbClient _client;
  final RealtimePollCallback _onPoll;
  final void Function(Object error)? _onError;

  /// Periodicidad del sondeo; 15 s según RNF-15.
  final Duration interval;

  /// Si es `true`, sondea en cuanto entra en modo degradado.
  final bool pollImmediately;

  StreamSubscription<RealtimeConnectionState>? _subscription;
  Timer? _timer;
  bool _started = false;
  bool _polling = false;

  /// `true` mientras el respaldo mantiene activo el temporizador de sondeo.
  bool get isPolling => _timer != null;

  /// Comienza a observar el estado de la conexión.
  void start() {
    if (_started) {
      return;
    }

    _started = true;
    _subscription = _client.connectionStates.listen(_handleState);
    _handleState(_client.state);
  }

  /// Detiene el sondeo y deja de observar la conexión.
  Future<void> stop() async {
    _started = false;
    _stopTimer();

    await _subscription?.cancel();
    _subscription = null;
  }

  Future<void> dispose() => stop();

  void _handleState(RealtimeConnectionState state) {
    if (!_started) {
      return;
    }

    if (state == RealtimeConnectionState.connected) {
      _stopTimer();

      return;
    }

    _startPolling();
  }

  void _startPolling() {
    if (_timer != null) {
      return;
    }

    if (pollImmediately) {
      unawaited(_poll());
    }

    _timer = Timer.periodic(interval, (_) => unawaited(_poll()));
  }

  void _stopTimer() {
    _timer?.cancel();
    _timer = null;
  }

  Future<void> _poll() async {
    if (_polling) {
      return;
    }

    _polling = true;

    try {
      await _onPoll();
    } on Object catch (error) {
      _onError?.call(error);
    } finally {
      _polling = false;
    }
  }
}
