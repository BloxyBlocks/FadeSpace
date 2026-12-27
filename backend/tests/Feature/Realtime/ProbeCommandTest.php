<?php

declare(strict_types=1);

/**
 * Comando emisor del monitor sintético de latencia (T-008, T-206, RNF-01).
 */
it('emite la ráfaga de probe configurada con emitted_at UTC', function (): void {
    $recorder = useRecordingBroadcasts();

    $this->mockArtisan('realtime:probe', ['--count' => 3, '--interval' => 0])
        ->assertSuccessful();

    expect($recorder->recorded)->toHaveCount(3);

    $probeIds = [];
    foreach ($recorder->recorded as $index => $delivery) {
        $payload = $delivery['payload'];

        expect($delivery['event'])->toBe('realtime.probe')
            ->and($delivery['channels'])->toBe(['fadespace.probe'])
            ->and($payload['sequence'])->toBe($index + 1)
            ->and((string) $payload['probe_id'])->not->toBe('')
            ->and((string) $payload['emitted_at'])->toMatch(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/',
            );

        $probeIds[] = (string) $payload['probe_id'];
    }

    expect(array_unique($probeIds))->toHaveCount(1);
});

it('falla de forma visible si el broadcaster no está disponible', function (): void {
    useRecordingBroadcasts(fail: true);

    $this->mockArtisan('realtime:probe', ['--count' => 1, '--interval' => 0])
        ->expectsOutputToContain('No se pudo emitir')
        ->assertFailed();
});
