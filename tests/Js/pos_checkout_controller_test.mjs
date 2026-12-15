import test from 'node:test';
import assert from 'node:assert/strict';

// @hotwired/stimulus bağımlılığı olmadan saf yardımcı fonksiyonları doğrulamak için kaynak modülü analiz et
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const __dirname = dirname(fileURLToPath(import.meta.url));
const controllerSource = readFileSync(
    resolve(__dirname, '../../assets/controllers/pos_checkout_controller.js'),
    'utf8',
);

// Export edilen saf fonksiyonları izole ederek çalışma zamanında değerlendir
const pureExportsOnly = controllerSource
    .replace(/^import\s+.*?;$/gm, '')
    .replace(/export\s+default\s+class[\s\S]*$/m, '')
    .replace(/export\s+function\s+/g, 'function ');

const loadHelpers = new Function(
    `${pureExportsOnly}\nreturn { formatCardNumber, isValidLuhn, shouldUseFullPageFallback, validatePostMessageEvent, formatMinorCurrency, sanitizeClientRedirectUrl };`,
);
const helpers = loadHelpers();

test('formatCardNumber yalnızca rakamları 4erli bloklar', () => {
    assert.equal(helpers.formatCardNumber('4282-2000-0000-0007'), '4282 2000 0000 0007');
    assert.equal(helpers.formatCardNumber('abc4282'), '4282');
});

test('isValidLuhn geçerli ve hatalı kart numaralarını ayırt eder', () => {
    assert.equal(helpers.isValidLuhn('4282 2000 0000 0007'), true);
    assert.equal(helpers.isValidLuhn('4282 2000 0000 0008'), false);
    assert.equal(helpers.isValidLuhn('1234'), false);
});

test('shouldUseFullPageFallback dar mobil ekran ve full_page modunda true döner', () => {
    assert.equal(helpers.shouldUseFullPageFallback('full_page', 1440, 640), true);
    assert.equal(helpers.shouldUseFullPageFallback('modal_iframe', 390, 640), true);
    assert.equal(helpers.shouldUseFullPageFallback('modal_iframe', 1280, 640), false);
});

test('validatePostMessageEvent farklı origin veya farklı denemeId mesajlarını reddeder', () => {
    const validMsg = {
        origin: 'https://magaza.com.tr',
        data: {
            type: 'liveux:pos:3ds-result',
            denemeId: 'uuid-123',
            basarili: true,
            mesaj: 'Onaylandı',
        },
    };

    assert.deepEqual(
        helpers.validatePostMessageEvent(validMsg, 'https://magaza.com.tr', 'uuid-123'),
        validMsg.data,
    );

    // Farklı origin reddedilmeli
    assert.equal(
        helpers.validatePostMessageEvent({ ...validMsg, origin: 'https://saldirgan.example' }, 'https://magaza.com.tr', 'uuid-123'),
        null,
    );

    // Farklı denemeId reddedilmeli
    assert.equal(
        helpers.validatePostMessageEvent(validMsg, 'https://magaza.com.tr', 'uuid-999'),
        null,
    );

    // Farklı mesaj türü reddedilmeli
    assert.equal(
        helpers.validatePostMessageEvent(
            { origin: 'https://magaza.com.tr', data: { type: 'baska:mesaj', denemeId: 'uuid-123' } },
            'https://magaza.com.tr',
            'uuid-123',
        ),
        null,
    );
});

test('sanitizeClientRedirectUrl açık yönlendirme girişimlerini engeller', () => {
    assert.equal(helpers.sanitizeClientRedirectUrl('/odeme/basarili', 'https://magaza.com.tr'), '/odeme/basarili');
    assert.equal(helpers.sanitizeClientRedirectUrl('https://magaza.com.tr/tamam', 'https://magaza.com.tr'), 'https://magaza.com.tr/tamam');
    assert.equal(helpers.sanitizeClientRedirectUrl('https://evil.example/phish', 'https://magaza.com.tr'), null);
    assert.equal(helpers.sanitizeClientRedirectUrl('//evil.example/phish', 'https://magaza.com.tr'), null);
    assert.equal(helpers.sanitizeClientRedirectUrl('javascript:alert(1)', 'https://magaza.com.tr'), null);
});
