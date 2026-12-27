module.exports = {
    ci: {
        collect: {
            url: ['http://demo.fadespace.test:8123/reservar'],
            startServerCommand: 'node scripts/e2e-server.mjs',
            startServerReadyPattern: 'E2E server ready',
            startServerReadyTimeout: 120000,
            numberOfRuns: 3,
            settings: {
                chromeFlags:
                    '--no-sandbox --disable-dev-shm-usage --host-resolver-rules="MAP demo.fadespace.test 127.0.0.1"',
                throttlingMethod: 'simulate',
                throttling: {
                    rttMs: 150,
                    throughputKbps: 1600,
                    cpuSlowdownMultiplier: 4,
                    requestLatencyMs: 0,
                    downloadThroughputKbps: 0,
                    uploadThroughputKbps: 0,
                },
                screenEmulation: {
                    mobile: true,
                    width: 360,
                    height: 800,
                    deviceScaleFactor: 2,
                    disabled: false,
                },
            },
        },
        assert: {
            assertions: {
                'total-byte-weight': ['error', { maxNumericValue: 250000 }],
                interactive: ['error', { maxNumericValue: 3000 }],
            },
        },
        upload: {
            target: 'filesystem',
            outputDir: '.lighthouseci',
        },
    },
};
