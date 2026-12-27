import 'package:fadespace_realtime/fadespace_realtime.dart';
import 'package:flutter_test/flutter_test.dart';

RealtimeEvent probeEvent({Object? emittedAt}) => RealtimeEvent(
  channel: 'fadespace.probe',
  name: 'realtime.probe',
  data: <String, Object?>{'sequence': 1, 'emitted_at': ?emittedAt},
);

void main() {
  group('RealtimeEvent.emittedAt', () {
    test('parsea emitted_at UTC con milisegundos', () {
      final event = probeEvent(emittedAt: '2026-12-01T12:00:00.250Z');

      expect(event.emittedAt, DateTime.utc(2026, 12, 1, 12, 0, 0, 250));
    });

    test('normaliza a UTC un timestamp con offset', () {
      final event = probeEvent(emittedAt: '2026-12-01T07:00:00.100-05:00');

      expect(event.emittedAt, DateTime.utc(2026, 12, 1, 12, 0, 0, 100));
    });

    test('devuelve null sin emitted_at o con valor inválido', () {
      expect(probeEvent().emittedAt, isNull);
      expect(probeEvent(emittedAt: 'no-es-fecha').emittedAt, isNull);
      expect(probeEvent(emittedAt: 123).emittedAt, isNull);
    });
  });

  group('RealtimeLatencyMonitor', () {
    test('mide received_at - emitted_at en milisegundos', () {
      final receivedAt = DateTime.utc(2026, 12, 1, 12, 0, 0, 350);
      final monitor = RealtimeLatencyMonitor(clock: () => receivedAt);

      final latency = monitor.observe(
        probeEvent(emittedAt: '2026-12-01T12:00:00.100Z'),
      );

      expect(latency, 250);
      expect(monitor.samples, hasLength(1));
      expect(monitor.samples.single.eventName, 'realtime.probe');
      expect(monitor.samples.single.receivedAt, receivedAt);
    });

    test('ignora eventos sin emitted_at válido', () {
      final monitor = RealtimeLatencyMonitor(
        clock: () => DateTime.utc(2026, 12),
      );

      expect(monitor.observe(probeEvent()), isNull);
      expect(monitor.observe(probeEvent(emittedAt: 'x')), isNull);
      expect(monitor.samples, isEmpty);
      expect(monitor.summary().sampleCount, 0);
      expect(monitor.summary().withinThreshold, isNull);
    });

    test('resume percentiles, extremos y umbral RNF-01', () {
      final receivedAt = DateTime.utc(2026, 12, 1, 12, 0, 1);
      final monitor = RealtimeLatencyMonitor(
        clock: () => receivedAt,
        thresholdMs: 200,
      );

      for (var latencyMs = 1; latencyMs <= 20; latencyMs++) {
        final emitted = receivedAt.subtract(Duration(milliseconds: latencyMs));
        final latency = monitor.observe(
          probeEvent(emittedAt: emitted.toIso8601String()),
        );
        expect(latency, latencyMs);
      }

      final summary = monitor.summary();

      expect(summary.sampleCount, 20);
      expect(summary.minMs, 1);
      expect(summary.maxMs, 20);
      expect(summary.p50Ms, 11);
      expect(summary.p95Ms, 19);
      expect(summary.thresholdMs, 200);
      expect(summary.withinThreshold, isTrue);
      expect(summary.toJson()['within_threshold'], isTrue);
    });

    test('marca el presupuesto como incumplido si p95 alcanza el umbral', () {
      final receivedAt = DateTime.utc(2026, 12, 1, 12, 0, 1);
      final monitor = RealtimeLatencyMonitor(
        clock: () => receivedAt,
        thresholdMs: 200,
      );

      for (var latencyMs = 195; latencyMs <= 205; latencyMs++) {
        final emitted = receivedAt.subtract(Duration(milliseconds: latencyMs));
        monitor.observe(probeEvent(emittedAt: emitted.toIso8601String()));
      }

      final summary = monitor.summary();

      expect(summary.p95Ms, 205);
      expect(summary.withinThreshold, isFalse);
    });

    test('reset limpia las muestras', () {
      final monitor = RealtimeLatencyMonitor(
        clock: () => DateTime.utc(2026, 12, 1, 12, 0, 0, 100),
      )..observe(probeEvent(emittedAt: '2026-12-01T12:00:00.000Z'));

      expect(monitor.samples, hasLength(1));

      monitor.reset();

      expect(monitor.samples, isEmpty);
      expect(monitor.summary().sampleCount, 0);
    });
  });
}
