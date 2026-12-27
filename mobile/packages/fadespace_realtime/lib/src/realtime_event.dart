/// Evento recibido por un canal de tiempo real.
final class RealtimeEvent {
  const new({required this.channel, required this.name, required this.data});

  final String channel;

  /// Nombre del evento (`realtime.probe`, `AppointmentConfirmed`, …).
  final String name;

  final Map<String, Object?> data;

  /// Instante de emisión (`emitted_at`) del sobre versionado, en UTC.
  ///
  /// Devuelve `null` si el evento no incluye una marca ISO-8601 válida.
  DateTime? get emittedAt {
    final raw = data['emitted_at'];
    if (raw is! String) {
      return null;
    }

    return DateTime.tryParse(raw)?.toUtc();
  }

  @override
  String toString() => 'RealtimeEvent($channel, $name, $data)';
}
