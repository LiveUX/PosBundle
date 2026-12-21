import { Controller } from '@hotwired/stimulus';

/**
 * Yalnızca rakamları alır ve 4'lü bloklar halinde biçimlendirir.
 * @param {string} raw
 * @returns {string}
 */
export function formatCardNumber(raw) {
    const digits = String(raw || '').replace(/\D+/g, '').slice(0, 19);
    return digits.replace(/(.{4})/g, '$1 ').trim();
}

/**
 * İstemci tarafı Luhn doğrulaması.
 * @param {string} raw
 * @returns {boolean}
 */
export function isValidLuhn(raw) {
    const digits = String(raw || '').replace(/\D+/g, '');
    if (digits.length < 13 || digits.length > 19) {
        return false;
    }
    let sum = 0;
    let alt = false;
    for (let i = digits.length - 1; i >= 0; i -= 1) {
        let n = Number(digits[i]);
        if (alt) {
            n *= 2;
            if (n > 9) {
                n -= 9;
            }
        }
        sum += n;
        alt = !alt;
    }
    return sum % 10 === 0;
}

/**
 * Ekran genişliği ve banka moduna göre tam sayfa 3DS fallback kararını belirler.
 * @param {string} resolvedMode
 * @param {number} viewportWidth
 * @param {number} mobileBreakpointPx
 * @returns {boolean}
 */
export function shouldUseFullPageFallback(resolvedMode, viewportWidth, mobileBreakpointPx = 640) {
    if (resolvedMode === 'full_page') {
        return true;
    }
    return Number(viewportWidth) > 0 && Number(viewportWidth) < Number(mobileBreakpointPx);
}

/**
 * postMessage köprüsünden gelen 3DS sonucunu sıkı same-origin ve deneme kimliği kurallarıyla doğrular.
 * @param {MessageEvent|{origin: string, data: any}} event
 * @param {string} expectedOrigin
 * @param {string|null} activeAttemptToken
 * @returns {object|null}
 */
export function validatePostMessageEvent(event, expectedOrigin, activeAttemptToken) {
    if (!event || event.origin !== expectedOrigin) {
        return null;
    }
    const data = event.data;
    if (!data || typeof data !== 'object' || data.type !== 'liveux:pos:3ds-result') {
        return null;
    }
    if (!activeAttemptToken || data.denemeId !== activeAttemptToken) {
        return null;
    }
    return data;
}

/**
 * Kuruş tutarını Türkçe para birimi biçimine çevirir.
 * @param {number} kurus
 * @param {string} sembol
 * @returns {string}
 */
export function formatMinorCurrency(kurus, sembol = '₺') {
    const val = (Number(kurus) || 0) / 100;
    return `${val.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${sembol}`;
}

/**
 * Açık yönlendirme koruması: yalnızca göreli yol veya aynı origin kabul edilir.
 * @param {string|null|undefined} url
 * @param {string} currentOrigin
 * @returns {string|null}
 */
export function sanitizeClientRedirectUrl(url, currentOrigin) {
    if (typeof url !== 'string') {
        return null;
    }
    const trimmed = url.trim();
    if (trimmed === '') {
        return null;
    }
    if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
        return trimmed;
    }
    try {
        const parsed = new URL(trimmed);
        if ((parsed.protocol === 'https:' || parsed.protocol === 'http:') && parsed.origin === currentOrigin) {
            return parsed.toString();
        }
    } catch {
        return null;
    }
    return null;
}

export default class extends Controller {
    static targets = [
        'form',
        'cardNumber',
        'holderName',
        'expireMonth',
        'expireYear',
        'cvv',
        'binBadge',
        'installmentContainer',
        'installmentList',
        'installmentNote',
        'summaryTotal',
        'submitButton',
        'errorBox',
        'modal',
        'iframe',
        'modalLoader',
        'fallbackBanner',
    ];

    static values = {
        binUrl: String,
        initiateUrl: String,
        orderRef: String,
        amountMinor: Number,
        currency: { type: String, default: 'TRY' },
        currencySymbol: { type: String, default: '₺' },
        posCode: { type: String, default: '' },
        csrfToken: { type: String, default: '' },
        mobileBreakpoint: { type: Number, default: 640 },
        iframeTimeout: { type: Number, default: 15000 },
    };

    connect() {
        this.lastBinQueried = '';
        this.binDebounceTimer = null;
        this.binAbortController = null;
        this.activeAttemptToken = null;
        this.lastThreeDsPayload = null;
        this.iframeTimeoutHandle = null;
        this.selectedInstallment = 1;
        this.boundMessageHandler = this.handlePostMessage.bind(this);
        window.addEventListener('message', this.boundMessageHandler);
    }

    disconnect() {
        window.removeEventListener('message', this.boundMessageHandler);
        this.clearTimers();
        if (this.binAbortController) {
            this.binAbortController.abort();
        }
    }

    onCardInput() {
        if (!this.hasCardNumberTarget) {
            return;
        }
        const formatted = formatCardNumber(this.cardNumberTarget.value);
        this.cardNumberTarget.value = formatted;

        const digits = formatted.replace(/\D+/g, '');
        if (digits.length < 6) {
            this.lastBinQueried = '';
            this.resetBinAndInstallments();
            return;
        }

        const binPrefix = digits.slice(0, digits.length >= 8 ? 8 : 6);
        if (binPrefix === this.lastBinQueried) {
            return;
        }

        if (this.binDebounceTimer) {
            window.clearTimeout(this.binDebounceTimer);
        }
        this.binDebounceTimer = window.setTimeout(() => {
            this.queryBin(binPrefix);
        }, 220);
    }

    async queryBin(binPrefix) {
        if (!this.binUrlValue) {
            return;
        }

        if (this.binAbortController) {
            this.binAbortController.abort();
        }
        this.binAbortController = new AbortController();
        this.lastBinQueried = binPrefix;

        try {
            const response = await fetch(this.binUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    bin: binPrefix,
                    tutar_kurus: this.amountMinorValue,
                    para_birimi: this.currencyValue,
                    pos_kodu: this.posCodeValue || null,
                }),
                signal: this.binAbortController.signal,
            });

            const data = await response.json();
            if (!response.ok || !data.basarili) {
                this.resetBinAndInstallments();
                return;
            }

            this.renderBinBadge(data.bin, data.yonlendirme);
            this.renderInstallments(data.taksitPlani);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            this.resetBinAndInstallments();
        }
    }

    renderBinBadge(bin, yonlendirme) {
        if (!this.hasBinBadgeTarget || !bin) {
            return;
        }

        const parts = [];
        if (bin.bankName) {
            parts.push(bin.bankName);
        }
        if (bin.cardFamilyLabel && bin.cardFamily !== 'other') {
            parts.push(bin.cardFamilyLabel);
        }
        if (bin.cardTypeLabel && bin.cardType !== 'UNKNOWN') {
            parts.push(bin.cardTypeLabel);
        }
        if (bin.isCommercial) {
            parts.push('Ticari Kart');
        }
        if (yonlendirme && yonlendirme.posAdi) {
            parts.push(`POS: ${yonlendirme.posAdi}`);
        }

        this.binBadgeTarget.textContent = parts.join(' · ');
        this.binBadgeTarget.hidden = parts.length === 0;
    }

    renderInstallments(plan) {
        if (!this.hasInstallmentListTarget || !plan || !Array.isArray(plan.options)) {
            return;
        }

        this.installmentListTarget.innerHTML = '';
        this.selectedInstallment = 1;

        for (const opt of plan.options) {
            const id = `liveux-pos-inst-${opt.installmentCount}`;
            const label = document.createElement('label');
            label.className = 'liveux-pos__installment-option';
            label.htmlFor = id;

            const input = document.createElement('input');
            input.type = 'radio';
            input.name = 'taksit';
            input.id = id;
            input.value = String(opt.installmentCount);
            input.checked = opt.installmentCount === 1;
            input.dataset.totalMinor = String(opt.totalAmountMinor);
            input.dataset.action = 'change->liveux--pos-checkout#onInstallmentChange';

            const title = document.createElement('span');
            title.className = 'liveux-pos__installment-title';
            title.textContent = opt.installmentCount === 1
                ? 'Tek Çekim'
                : `${opt.installmentCount} Taksit`;

            if (opt.commercialRuleApplied) {
                const badge = document.createElement('span');
                badge.className = 'liveux-pos__pill';
                badge.textContent = 'Ticari';
                title.appendChild(badge);
            } else if (opt.installmentCount > 1 && !opt.feePassedToCustomer) {
                const badge = document.createElement('span');
                badge.className = 'liveux-pos__pill liveux-pos__pill--free';
                badge.textContent = 'Vade Farksız';
                title.appendChild(badge);
            }

            const monthly = document.createElement('span');
            monthly.className = 'liveux-pos__installment-monthly';
            monthly.textContent = opt.installmentCount === 1
                ? formatMinorCurrency(opt.totalAmountMinor, opt.currencySymbol || this.currencySymbolValue)
                : `${opt.installmentCount} × ${formatMinorCurrency(opt.monthlyAmountMinor, opt.currencySymbol || this.currencySymbolValue)}`;

            const total = document.createElement('span');
            total.className = 'liveux-pos__installment-total';
            total.textContent = formatMinorCurrency(opt.totalAmountMinor, opt.currencySymbol || this.currencySymbolValue);

            label.append(input, title, monthly, total);
            this.installmentListTarget.appendChild(label);
        }

        if (this.hasInstallmentNoteTarget) {
            if (plan.unavailableReason) {
                this.installmentNoteTarget.textContent = plan.unavailableReason;
                this.installmentNoteTarget.hidden = false;
            } else {
                this.installmentNoteTarget.textContent = '';
                this.installmentNoteTarget.hidden = true;
            }
        }

        if (this.hasInstallmentContainerTarget) {
            this.installmentContainerTarget.hidden = false;
        }

        this.updateSummaryTotal(this.amountMinorValue);
    }

    onInstallmentChange(event) {
        const input = event.target;
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        this.selectedInstallment = Math.max(1, Number(input.value) || 1);
        const totalMinor = Number(input.dataset.totalMinor) || this.amountMinorValue;
        this.updateSummaryTotal(totalMinor);
    }

    updateSummaryTotal(totalMinor) {
        if (this.hasSummaryTotalTarget) {
            this.summaryTotalTarget.textContent = formatMinorCurrency(totalMinor, this.currencySymbolValue);
        }
    }

    resetBinAndInstallments() {
        if (this.hasBinBadgeTarget) {
            this.binBadgeTarget.textContent = '';
            this.binBadgeTarget.hidden = true;
        }
        this.selectedInstallment = 1;
        this.updateSummaryTotal(this.amountMinorValue);
    }

    async submit(event) {
        event.preventDefault();
        this.clearError();

        const rawCard = this.hasCardNumberTarget ? this.cardNumberTarget.value : '';
        if (!isValidLuhn(rawCard)) {
            this.showError('Lütfen geçerli bir kart numarası girin.');
            return;
        }

        this.setBusy(true);

        try {
            const response = await fetch(this.initiateUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-Token': this.csrfTokenValue,
                },
                body: JSON.stringify({
                    _token: this.csrfTokenValue,
                    siparis_referansi: this.orderRefValue,
                    kart_no: rawCard.replace(/\D+/g, ''),
                    kart_sahibi: this.hasHolderNameTarget ? this.holderNameTarget.value.trim() : '',
                    son_kullanma_ay: this.hasExpireMonthTarget ? this.expireMonthTarget.value.trim() : '',
                    son_kullanma_yil: this.hasExpireYearTarget ? this.expireYearTarget.value.trim() : '',
                    cvv: this.hasCvvTarget ? this.cvvTarget.value.trim() : '',
                    taksit: this.selectedInstallment,
                    pos_kodu: this.posCodeValue || null,
                    ekran_genisligi: window.innerWidth || 0,
                }),
            });

            const data = await response.json();
            if (!response.ok || !data.basarili || !data.ucDs) {
                this.showError(data.mesaj || 'Ödeme başlatılamadı. Lütfen kart bilgilerinizi kontrol edin.');
                this.setBusy(false);
                return;
            }

            this.startThreeDs(data.ucDs);
        } catch {
            this.showError('Banka bağlantısı sırasında ağ hatası oluştu. Lütfen tekrar deneyin.');
            this.setBusy(false);
        }
    }

    startThreeDs(ucDs) {
        this.activeAttemptToken = ucDs.attemptToken;
        this.lastThreeDsPayload = ucDs;

        const useFullPage = shouldUseFullPageFallback(
            ucDs.resolvedMode,
            window.innerWidth || 0,
            this.mobileBreakpointValue,
        );

        if (useFullPage || !this.hasModalTarget || !this.hasIframeTarget) {
            this.submitThreeDsPayload(ucDs, '_top');
            return;
        }

        if (this.hasFallbackBannerTarget) {
            this.fallbackBannerTarget.hidden = true;
        }
        if (this.hasModalLoaderTarget) {
            this.modalLoaderTarget.hidden = false;
        }

        if (typeof this.modalTarget.showModal === 'function' && !this.modalTarget.open) {
            this.modalTarget.showModal();
        }

        this.submitThreeDsPayload(ucDs, 'pos_3ds_frame');

        this.clearTimers();
        this.iframeTimeoutHandle = window.setTimeout(() => {
            if (this.hasFallbackBannerTarget) {
                this.fallbackBannerTarget.hidden = false;
            }
            if (this.hasModalLoaderTarget) {
                this.modalLoaderTarget.hidden = true;
            }
        }, this.iframeTimeoutValue);
    }

    onIframeLoad() {
        if (this.hasModalLoaderTarget) {
            this.modalLoaderTarget.hidden = true;
        }
    }

    continueFullPage() {
        if (!this.lastThreeDsPayload) {
            return;
        }
        this.closeModal();
        this.submitThreeDsPayload(this.lastThreeDsPayload, '_top');
    }

    cancelModal() {
        this.closeModal();
        this.setBusy(false);
        this.showError('3D Secure doğrulama penceresi kapatıldı. Ödemeyi tamamlamak için tekrar deneyebilirsiniz.');
    }

    closeModal() {
        this.clearTimers();
        if (this.hasModalTarget && this.modalTarget.open) {
            this.modalTarget.close();
        }
        if (this.hasIframeTarget) {
            this.iframeTarget.removeAttribute('srcdoc');
            this.iframeTarget.src = 'about:blank';
        }
    }

    submitThreeDsPayload(ucDs, target) {
        if (ucDs.rawHtml && target === 'pos_3ds_frame' && this.hasIframeTarget) {
            this.iframeTarget.srcdoc = ucDs.rawHtml;
            return;
        }

        if (ucDs.rawHtml && target === '_top') {
            const container = document.createElement('div');
            container.style.display = 'none';
            container.innerHTML = ucDs.rawHtml;
            document.body.appendChild(container);
            const bankForm = container.querySelector('form');
            if (bankForm) {
                bankForm.target = '_top';
                HTMLFormElement.prototype.submit.call(bankForm);
            }
            return;
        }

        if (!ucDs.gatewayUrl) {
            this.showError('Banka 3D Secure yönlendirme adresi alınamadı.');
            this.setBusy(false);
            return;
        }

        const hiddenForm = document.createElement('form');
        hiddenForm.method = (ucDs.method || 'POST').toUpperCase();
        hiddenForm.action = ucDs.gatewayUrl;
        hiddenForm.target = target;
        hiddenForm.style.display = 'none';

        const inputs = ucDs.inputs || {};
        for (const [name, value] of Object.entries(inputs)) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            hiddenForm.appendChild(input);
        }

        document.body.appendChild(hiddenForm);
        hiddenForm.submit();
        hiddenForm.remove();
    }

    handlePostMessage(event) {
        const result = validatePostMessageEvent(event, window.location.origin, this.activeAttemptToken);
        if (!result) {
            return;
        }

        this.closeModal();
        this.setBusy(false);
        this.activeAttemptToken = null;
        this.lastThreeDsPayload = null;

        this.dispatch('sonuc', { detail: result, prefix: 'liveux:pos' });

        const safeUrl = sanitizeClientRedirectUrl(result.yonlendirmeUrl, window.location.origin);
        if (safeUrl) {
            window.location.assign(safeUrl);
            return;
        }

        if (!result.basarili) {
            this.showError(result.mesaj || '3D Secure ödemesi tamamlanamadı.');
        }
    }

    setBusy(busy) {
        if (this.hasSubmitButtonTarget) {
            this.submitButtonTarget.disabled = busy;
            this.submitButtonTarget.setAttribute('aria-busy', busy ? 'true' : 'false');
        }
    }

    showError(message) {
        if (!this.hasErrorBoxTarget) {
            return;
        }
        this.errorBoxTarget.textContent = message;
        this.errorBoxTarget.hidden = false;
    }

    clearError() {
        if (!this.hasErrorBoxTarget) {
            return;
        }
        this.errorBoxTarget.textContent = '';
        this.errorBoxTarget.hidden = true;
    }

    clearTimers() {
        if (this.binDebounceTimer) {
            window.clearTimeout(this.binDebounceTimer);
            this.binDebounceTimer = null;
        }
        if (this.iframeTimeoutHandle) {
            window.clearTimeout(this.iframeTimeoutHandle);
            this.iframeTimeoutHandle = null;
        }
    }
}
