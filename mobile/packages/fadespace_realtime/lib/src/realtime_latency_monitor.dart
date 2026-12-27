import 'package:fadespace_realtime/src/realtime_event.dart';

/// Muestra de latencia entre `emitted_at` y la recepción en el cliente.
final class RealtimeLatencySample {
  const new({
    required this.eventName,
    required this.latencyMs,
    required this.receivedAt,
  });

  final String eventName;

  /// Latencia en milisegundos (`recibido_en_cliente - emitted_at`).
  final double latencyMs;

  final DateTime receivedAt;

  Map<String, Object?> toJson() => <String, Object?>{
    'event': eventName,
    'latency_ms': latencyMs,
    'received_at': receivedAt.toIso8601String(),
  };
}

/// Resumen estadístico de una ventana de muestras de latencia.
///
/// El presupuesto de RNF-01 es `p95 < 200 ms`. Cuando no hay muestras, las
/// métricas son `null` y `withinThreshold` también es `null`.
final class RealtimeLatencySummary {
  const new({
    required this.sampleCount,
    required this.p50Ms,
    required this.p95Ms,
    required this.minMs,
    required this.maxMs,
    required this.thresholdMs,
  });

  final int sampleCount;
  final double? p50Ms;
  final double? p95Ms;
  final double? minMs;
  final double? maxMs;
  final double? thresholdMs;

  /// `true` si `p95 < thresholdMs`; `null` sin muestras o sin umbral.
  bool? get withinThreshold {
    final threshold = thresholdMs;
    final p95 = p95Ms;
    if (sampleCount == 0 || threshold == null || p95 == null) {
      return null;
    }

    return p95 < threshold;
  }

  Map<String, Object?> toJson() => <String, Object?>{
    'sample_count': sampleCount,
    'p50_ms': p50Ms,
    'p95_ms': p95Ms,
    'min_ms': minMs,
    'max_ms': maxMs,
    'threshold_ms': thresholdMs,
    'within_threshold': withinThreshold,
  };
}

/// Monitor sintético de latencia emitida → recibida (RNF-01, T-206).
///
/// Alimentar cada `RealtimeEvent` recibido con [observe]; el monitor ignora
/// eventos sin `emitted_at` válido y calcula percentiles con el reloj del
/// cliente. El sobre `emitted_at` lo genera el servidor en UTC con
/// milisegundos.
final class RealtimeLatencyMonitor {
  new({DateTime Function()? clock, this.thresholdMs = 200})
    : _clock = clock ?? DateTime.now;

  final DateTime Function() _clock;

  /// Umbral de presupuesto para `p95` en milisegundos (RNF-01 = 200 ms).
  final double? thresholdMs;

  final List<RealtimeLatencySample> _samples = <RealtimeLatencySample>[];

  List<RealtimeLatencySample> get samples =>
      List<RealtimeLatencySample>.unmodifiable(_samples);

  /// Registra un evento y devuelve su latencia en ms, o `null` si no tiene
  /// `emitted_at` válido.
  double? observe(RealtimeEvent event, {DateTime? receivedAt}) {
    final emitted = event.emittedAt;
    if (emitted == null) {
      return null;
    }

    final received = (receivedAt ?? _clock()).toUtc();
    final latencyMs = received.difference(emitted).inMicroseconds / 1000;

    _samples.add(
      RealtimeLatencySample(
        eventName: event.name,
        latencyMs: latencyMs,
        receivedAt: received,
      ),
    );

    return latencyMs;
  }

  void reset() => _samples.clear();

  RealtimeLatencySummary summary() {
    final latencies = _samples.map((sample) => sample.latencyMs).toList()
      ..sort();

    if (latencies.isEmpty) {
      return RealtimeLatencySummary(
        sampleCount: 0,
        p50Ms: null,
        p95Ms: null,
        minMs: null,
        maxMs: null,
        thresholdMs: thresholdMs,
      );
    }

    return RealtimeLatencySummary(
      sampleCount: latencies.length,
      p50Ms: _percentile(latencies, 0.50),
      p95Ms: _percentile(latencies, 0.95),
      minMs: _round(latencies.first),
      maxMs: _round(latencies.last),
      thresholdMs: thresholdMs,
    );
  }
}

double _percentile(List<double> sorted, double percentile) {
  final rawIndex = ((sorted.length - 1) * percentile).round();
  final index = rawIndex < 0
      ? 0
      : (rawIndex >= sorted.length ? sorted.length - 1 : rawIndex);

  return _round(sorted[index]);
}

double _round(double value) => double.parse(value.toStringAsFixed(3));
