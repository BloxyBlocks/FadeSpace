import { test, expect } from '@playwright/test';

const SESSION_KEY = 'fadespace.customer.session.v1';

/**
 * Próximo día con horario del tenant demo (lunes a sábado), en America/Bogota.
 *
 * @param {number} offset días mínimos a sumar desde hoy
 * @returns {string} fecha YYYY-MM-DD
 */
function nextOpenDate(offset = 1) {
    const formatter = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Bogota',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
    const [year, month, day] = formatter.format(new Date()).split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    withLoop: for (let step = 0; step < 14; step++) {
        date.setUTCDate(date.getUTCDate() + 1);

        if (step < offset - 1) {
            continue;
        }

        const weekday = date.getUTCDay();

        if (weekday >= 1 && weekday <= 6) {
            break withLoop;
        }
    }

    return date.toISOString().slice(0, 10);
}

/**
 * Crea un dispositivo recordado real vía API de OTP (sin tocar la UI).
 *
 * @param {import('@playwright/test').Page} page
 * @param {{name: string, phone: string}} customer
 */
async function rememberDevice(page, customer) {
    await page.goto('/reservar');

    const session = await page.evaluate(async ({ name, phone }) => {
        const post = async (url, body) => {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(body),
            });

            return { status: response.status, payload: await response.json() };
        };

        const requested = await post('/api/v1/public/otp/request', {
            name,
            phone,
            consent: true,
        });
        const code = requested.payload?.data?.debug_code;

        if (!code) {
            throw new Error(`OTP debug no disponible: ${JSON.stringify(requested)}`);
        }

        const verified = await post('/api/v1/public/otp/verify', {
            phone,
            code,
            device_name: 'Playwright',
        });

        if (!verified.payload?.access_token) {
            throw new Error(`Token no disponible: ${JSON.stringify(verified)}`);
        }

        return {
            token: verified.payload.access_token,
            token_type: 'Bearer',
            expires_at: verified.payload.expires_at,
            customer: verified.payload.customer,
        };
    }, customer);

    await page.evaluate(({ key, value }) => {
        window.localStorage.setItem(key, JSON.stringify(value));
    }, { key: SESSION_KEY, value: session });

    return session;
}

/**
 * Avanza por servicio, barbero y fecha hasta obtener el primer hold.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} date
 */
async function reachHoldStep(page, date) {
    await page.locator('[data-testid^="service-"]').first().click();
    await page.getByTestId('continue-services').click();
    await page.getByTestId('barber-auto').click();
    await page.getByTestId('continue-barber').click();

    await page.getByTestId('booking-date').fill(date);
    await page.getByTestId('load-slots').click();
    await expect(page.getByTestId('slot-0')).toBeVisible();

    await page.getByTestId('slot-0').click();
    await expect(page.getByTestId('confirm-data')).toBeVisible();
}

test('cliente recurrente completa la reserva en 15 s o menos', async ({ page }) => {
    const customer = { name: 'Cliente Recurrente', phone: '3005550001' };
    await rememberDevice(page, customer);

    const startedAt = Date.now();

    await page.goto('/reservar');
    await expect(page.getByTestId('continue-services')).toBeVisible();

    await reachHoldStep(page, nextOpenDate());

    await expect(page.locator('.countdown')).toBeVisible();
    await page.getByTestId('customer-name').fill(customer.name);
    await page.getByTestId('customer-phone').fill(customer.phone);
    await page.getByTestId('customer-consent').check();

    await expect(page.getByTestId('confirm-data')).toContainText('Confirmar cita');
    await page.getByTestId('confirm-data').click();

    await expect(page.getByTestId('booking-confirmation')).toBeVisible();
    await expect(page.getByTestId('booking-reference')).toHaveText(/^[A-Z0-9]{8}$/);

    const elapsed = Date.now() - startedAt;
    console.log(`Reserva recurrente completada en ${elapsed} ms`);
    expect(elapsed).toBeLessThanOrEqual(15_000);

    await page.getByTestId('go-my-appointment').click();
    await expect(page).toHaveURL(/\/mi-cita$/);
    await expect(page.locator('.appointment').first()).toBeVisible();
    await expect(page.getByTestId('appointments-empty')).toBeHidden();
});

test('cliente nuevo reserva con OTP y luego reprograma y cancela en Mi cita', async ({ page }) => {
    const customer = { name: 'Cliente Nuevo', phone: '3005550002' };

    await page.goto('/reservar');
    await reachHoldStep(page, nextOpenDate());

    await page.getByTestId('customer-name').fill(customer.name);
    await page.getByTestId('customer-phone').fill(customer.phone);
    await page.getByTestId('customer-consent').check();
    await page.getByTestId('confirm-data').click();

    await expect(page.getByTestId('otp-input')).toBeVisible();
    const code = (await page.locator('[data-testid="otp-debug"] strong').textContent())?.trim() ?? '';
    expect(code).toMatch(/^\d{6}$/);

    await page.getByTestId('otp-input').fill(code);
    await page.getByTestId('verify-otp').click();

    await expect(page.getByTestId('booking-confirmation')).toBeVisible();
    await expect(page.getByTestId('booking-reference')).toHaveText(/^[A-Z0-9]{8}$/);

    await page.getByTestId('go-my-appointment').click();
    await expect(page).toHaveURL(/\/mi-cita$/);
    await expect(page.getByTestId('auth-send-otp')).toBeHidden();

    const appointment = page.locator('.appointment').first();
    await expect(appointment).toBeVisible();
    await expect(appointment.locator('.pill')).toHaveText('Confirmada');

    const rescheduleDate = nextOpenDate(2);
    await appointment.locator('button[data-testid^="reschedule-"]').first().click();
    const panel = appointment.locator('[data-testid^="reschedule-panel-"]');
    await expect(panel).toBeVisible();
    await panel.locator('input[type="date"]').fill(rescheduleDate);
    await panel.getByRole('button', { name: 'Ver horarios' }).click();

    const slot = panel.locator('[data-testid^="reschedule-slot-"]').first();
    await expect(slot).toBeVisible();
    await slot.click();

    await expect(page.getByTestId('appointments-success')).toContainText('reprogramada');
    await expect(panel).toBeHidden();

    await appointment.locator('button[data-testid^="cancel-"]').first().click();
    const cancelPanel = appointment.locator('[data-testid^="cancel-panel-"]');
    await expect(cancelPanel).toBeVisible();
    await cancelPanel.locator('textarea').fill('Cambio de planes');
    await cancelPanel.locator('button[data-testid^="confirm-cancel-"]').click();

    await expect(page.getByTestId('appointments-success')).toContainText('cancelada');
    await expect(appointment.locator('.pill')).toHaveText('Cancelada');
    await expect(appointment.locator('button[data-testid^="cancel-"]').first()).toBeHidden();
});

test('SLOT_TAKEN y HOLD_EXPIRED conservan los datos y permiten elegir otra franja', async ({ page }) => {
    const customer = { name: 'Cliente Conflicto', phone: '3005550003' };
    await rememberDevice(page, customer);

    await page.goto('/reservar');
    await reachHoldStep(page, nextOpenDate());

    await page.getByTestId('customer-name').fill(customer.name);
    await page.getByTestId('customer-phone').fill(customer.phone);
    await page.getByTestId('customer-consent').check();

    let conflictCode = 'SLOT_TAKEN';
    await page.route('**/api/v1/public/appointments', async (route) => {
        if (route.request().method() === 'POST') {
            await route.fulfill({
                status: 409,
                contentType: 'application/json',
                body: JSON.stringify({
                    code: conflictCode,
                    message: conflictCode === 'SLOT_TAKEN'
                        ? 'La franja ya fue tomada.'
                        : 'La reserva temporal venció.',
                    details: [],
                }),
            });

            return;
        }

        await route.continue();
    });

    await page.getByTestId('confirm-data').click();
    await expect(page.getByTestId('booking-error')).toContainText('Esa franja ya no está disponible');
    await expect(page.getByTestId('choose-other-slot')).toBeVisible();

    await page.getByTestId('choose-other-slot').click();
    await expect(page.getByTestId('slot-0')).toBeVisible();
    await page.getByTestId('slot-1').click();
    await expect(page.getByTestId('confirm-data')).toBeVisible();

    // Los datos ingresados se conservan tras el conflicto de dominio.
    await expect(page.getByTestId('customer-name')).toHaveValue(customer.name);
    await expect(page.getByTestId('customer-phone')).toHaveValue(customer.phone);
    await expect(page.getByTestId('customer-consent')).toBeChecked();

    conflictCode = 'HOLD_EXPIRED';
    await page.getByTestId('confirm-data').click();
    await expect(page.getByTestId('booking-error')).toContainText('La reserva temporal venció');
    await expect(page.getByTestId('choose-other-slot')).toBeVisible();

    await page.getByTestId('choose-other-slot').click();
    await expect(page.getByTestId('slot-0')).toBeVisible();
    await page.getByTestId('slot-2').click();
    await expect(page.getByTestId('confirm-data')).toBeVisible();
    await expect(page.getByTestId('customer-name')).toHaveValue(customer.name);
    await expect(page.getByTestId('customer-consent')).toBeChecked();
});
