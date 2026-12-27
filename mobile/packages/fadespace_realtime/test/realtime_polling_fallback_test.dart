import 'dart:async';
import 'dart:convert';

import 'package:fadespace_realtime/fadespace_realtime.dart';
import 'package:fake_async/fake_async.dart';
import 'package:flutter_test/flutter_test.dart';

final class _FakeTransport implements RealtimeTransport {
  final _controller = StreamController<String>();

  @override
  Stream<String> get messages => _controller.stream;

  @override
  void send(String message) {}

  @override
  Future<void> close() async {
    if (!_controller.isClosed) {
      await _controller.close();
    }
  }

  void emit(Map<String, Object?> message) {
    _controller.add(jsonEncode(message));
  }

  void establish() {
    emit(<String, Object?>{
      'event': 'pusher:connection_established',
      'data': jsonEncode(<String, Object?>{'socket_id': '123.456'}),
    });
  }

  void fail() {
    _controller.addError(StateError('WebSocket caído'));
  }
}

ReverbClient _buildClient(List<_FakeTransport> transports) => ReverbClient(
  config: const RealtimeConfig(
    wsUrl: 'ws://127.0.0.1:8080',
    appKey: 'test-key',
  ),
  transportFactory: (uri) {
    final transport = _FakeTransport();
    transports.add(transport);

    return transport;
  },
);

void main() {
  test('sondea de inmediato y cada 15 s mientras no hay conexión', () {
    fakeAsync((async) {
      final transports = <_FakeTransport>[];
      final client = _buildClient(transports);
      var polls = 0;
      final fallback = RealtimePollingFallback(
        client: client,
        onPoll: () async => polls++,
      )..start();

      async.flushMicrotasks();

      expect(fallback.isPolling, isTrue);
      expect(polls, 1);

      async.elapse(const Duration(seconds: 14));
      expect(polls, 1);

      async.elapse(const Duration(seconds: 1));
      expect(polls, 2);

      async.elapse(const Duration(seconds: 15));
      expect(polls, 3);

      unawaited(fallback.stop());
      async
        ..flushMicrotasks()
        ..elapse(const Duration(seconds: 60));
      expect(polls, 3);
      expect(fallback.isPolling, isFalse);

      unawaited(client.dispose());
      async.flushMicrotasks();
    });
  });

  test('detiene el sondeo al conectar y lo reanuda al perder la conexión', () {
    fakeAsync((async) {
      final transports = <_FakeTransport>[];
      final client = _buildClient(transports);
      var polls = 0;
      final fallback = RealtimePollingFallback(
        client: client,
        onPoll: () async => polls++,
      )..start();

      async.flushMicrotasks();
      expect(polls, 1);

      unawaited(client.connect());
      async.flushMicrotasks();
      transports.single.establish();
      async.flushMicrotasks();

      expect(client.state, RealtimeConnectionState.connected);
      expect(fallback.isPolling, isFalse);

      async.elapse(const Duration(seconds: 30));
      expect(polls, 1);

      transports.single.fail();
      async.flushMicrotasks();

      expect(client.state, RealtimeConnectionState.reconnecting);
      expect(fallback.isPolling, isTrue);
      expect(polls, 2);

      async.elapse(const Duration(seconds: 15));
      expect(polls, 3);

      unawaited(fallback.dispose());
      async.flushMicrotasks();
      unawaited(client.dispose());
      async.flushMicrotasks();
    });
  });

  test('no solapa sondeos lentos, notifica errores y continúa', () {
    fakeAsync((async) {
      final transports = <_FakeTransport>[];
      final client = _buildClient(transports);
      final firstPoll = Completer<void>();
      final errors = <Object>[];
      var polls = 0;
      final fallback = RealtimePollingFallback(
        client: client,
        onError: errors.add,
        onPoll: () {
          polls++;

          return polls == 1 ? firstPoll.future : Future<void>.value();
        },
      )..start();

      async.flushMicrotasks();
      expect(polls, 1);

      async.elapse(const Duration(seconds: 30));
      expect(polls, 1);

      firstPoll.completeError(StateError('API de respaldo caída'));
      async.flushMicrotasks();

      expect(errors, hasLength(1));

      async.elapse(const Duration(seconds: 15));
      expect(polls, 2);

      unawaited(fallback.stop());
      async.flushMicrotasks();
      unawaited(client.dispose());
      async.flushMicrotasks();
    });
  });

  test('stop evita sondeos posteriores y es idempotente', () async {
    final transports = <_FakeTransport>[];
    final client = _buildClient(transports);
    var polls = 0;
    final fallback = RealtimePollingFallback(
      client: client,
      pollImmediately: false,
      interval: const Duration(milliseconds: 20),
      onPoll: () async => polls++,
    )..start();

    expect(polls, 0);

    await Future<void>.delayed(const Duration(milliseconds: 55));
    final beforeStop = polls;
    expect(beforeStop, greaterThanOrEqualTo(2));

    await fallback.stop();
    await fallback.stop();
    await Future<void>.delayed(const Duration(milliseconds: 60));

    expect(polls, beforeStop);
    expect(fallback.isPolling, isFalse);

    await client.dispose();
  });
}
