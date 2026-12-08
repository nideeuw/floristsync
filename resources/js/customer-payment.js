export default function customerPayment(config) {
    return {
        orderId: config.orderId,
        transactionId: config.transactionId,
        total: config.total,
        clientKey: config.clientKey,
        csrfToken: config.csrfToken,
        trackUrl: config.trackUrl,

        method: config.initialState?.method || '',
        activeCharge: config.initialState?.method ? {
            method: config.initialState.method,
            qr_url: config.initialState.qr_url,
            deeplink: config.initialState.deeplink,
            qr_string: config.initialState.qr_string,
            redirect_url: config.initialState.redirect_url,
        } : null,

        chargeStatus: (() => {
            if (!config.initialState?.method) return 'idle';
            if (config.initialState.payment_status === 'settlement' || config.initialState.payment_status === 'capture') return 'settlement';
            if (config.initialState.payment_status === 'expire') return 'expire';
            if (config.initialState.method === 'credit_card') {
                if (config.initialState.payment_status === 'pending' && config.initialState.redirect_url) {
                    return 'pending';
                }
                return 'card_input';
            }
            return config.initialState.payment_status === 'pending' ? 'pending' : 'idle';
        })(),
        loading: false,
        errorMessage: '',

        // Card details state (stored ONLY in frontend memory, never submitted to our backend)
        cardNumber: '',
        cardRawNumber: '',
        cardHolder: config.customerName || '',
        cardExp: '',
        cardCvv: '',
        cardError: '',
        cardSubmitting: false,

        // 3-D Secure Modal state
        threeDsUrl: '',
        threeDsOpen: false,

        remainingSeconds: config.initialState?.remaining_seconds ?? 3600,
        timerInterval: null,
        pollInterval: null,

        init() {
            this.startTimer();
            if (this.activeCharge && this.chargeStatus === 'pending') {
                this.startPolling();
                if (this.method === 'credit_card' && this.activeCharge.redirect_url) {
                    this.handle3ds(this.activeCharge.redirect_url);
                }
            }
        },

        get formattedTime() {
            if (this.remainingSeconds <= 0) return '00:00';
            const m = Math.floor(this.remainingSeconds / 60);
            const s = this.remainingSeconds % 60;
            return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        },

        get cardBrand() {
            const clean = (this.cardNumber || '').replace(/\D/g, '');
            if (/^4/.test(clean)) return 'visa';
            if (/^(5[1-5]|2[2-7])/.test(clean)) return 'mastercard';
            if (/^35/.test(clean)) return 'jcb';
            if (/^3[47]/.test(clean)) return 'amex';
            return 'unknown';
        },

        formatCardNumber(e) {
            let v = e.target.value.replace(/\D/g, '').slice(0, 16);
            this.cardRawNumber = v;
            this.cardNumber = v.replace(/(\d{4})(?=\d)/g, '$1 ');
        },

        formatCardExpiry(e) {
            let v = e.target.value.replace(/\D/g, '').slice(0, 4);
            if (v.length >= 3) {
                this.cardExp = v.slice(0, 2) + ' / ' + v.slice(2);
            } else {
                this.cardExp = v;
            }
        },

        formatCardCvv(e) {
            this.cardCvv = e.target.value.replace(/\D/g, '').slice(0, 4);
        },

        fillTestCard() {
            this.cardRawNumber = '4811111111111114';
            this.cardNumber = '4811 1111 1111 1114';
            this.cardHolder = config.customerName || 'TEST USER';
            this.cardExp = '12 / 28';
            this.cardCvv = '123';
            this.cardError = '';
        },

        retryCardInput() {
            this.stopPolling();
            this.threeDsOpen = false;
            this.threeDsUrl = '';
            this.cardSubmitting = false;
            this.method = 'credit_card';
            this.chargeStatus = 'card_input';
            this.cardCvv = '';
            if (this.errorMessage) {
                this.cardError = this.errorMessage;
            }
            this.errorMessage = '';
        },

        validateCard() {
            this.cardError = '';
            const cleanNumber = (this.cardNumber || '').replace(/\s+/g, '');
            if (cleanNumber.length < 15 || cleanNumber.length > 16) {
                this.cardError = 'Please enter a valid 15 or 16-digit card number.';
                return false;
            }

            const expParts = (this.cardExp || '').split('/');
            const expMonth = parseInt(expParts[0]?.trim(), 10);
            const expYearStr = expParts[1]?.trim() || '';
            const expYear = expYearStr.length === 2 ? 2000 + parseInt(expYearStr, 10) : parseInt(expYearStr, 10);

            if (!expMonth || expMonth < 1 || expMonth > 12) {
                this.cardError = 'Please enter a valid expiry month (01-12).';
                return false;
            }

            const now = new Date();
            const curYear = now.getFullYear();
            const curMonth = now.getMonth() + 1;
            if (!expYear || expYear < curYear || (expYear === curYear && expMonth < curMonth)) {
                this.cardError = 'Card expiration date cannot be in the past.';
                return false;
            }

            if (!this.cardCvv || this.cardCvv.length < 3 || this.cardCvv.length > 4) {
                this.cardError = 'Please enter a valid 3 or 4-digit CVV.';
                return false;
            }

            return true;
        },

        startTimer() {
            if (this.timerInterval) clearInterval(this.timerInterval);
            this.timerInterval = setInterval(() => {
                if (this.remainingSeconds > 0) {
                    this.remainingSeconds--;
                } else {
                    clearInterval(this.timerInterval);
                    this.chargeStatus = 'expire';
                    this.stopPolling();
                }
            }, 1000);
        },

        async selectMethod(m) {
            if (this.loading || this.remainingSeconds <= 0) return;

            if (m === 'card' || m === 'credit_card') {
                this.method = 'credit_card';
                this.chargeStatus = 'card_input';
                this.errorMessage = '';
                this.cardError = '';
                return;
            }

            if (this.method === m && this.activeCharge && this.chargeStatus === 'pending') return;

            this.method = m;
            this.loading = true;
            this.errorMessage = '';
            this.chargeStatus = 'generating';
            this.stopPolling();

            try {
                const res = await fetch(`/api/customer/orders/${this.transactionId}/charge`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ method: m }),
                });

                const json = await res.json();
                if (!res.ok) {
                    this.chargeStatus = 'error';
                    this.errorMessage = json.message || 'Failed to start payment. Please try again.';
                    return;
                }

                this.activeCharge = json.data;
                this.chargeStatus = 'pending';
                this.startPolling();
            } catch (err) {
                this.chargeStatus = 'error';
                this.errorMessage = 'Network error. Please try again.';
            } finally {
                this.loading = false;
            }
        },

        async submitCardPayment() {
            if (this.cardSubmitting || this.remainingSeconds <= 0) return;
            if (!this.validateCard()) return;

            if (typeof MidtransNew3ds === 'undefined') {
                this.cardError = 'Card security module is not loaded. Please refresh the page and try again.';
                return;
            }

            this.cardSubmitting = true;
            this.cardError = '';
            this.errorMessage = '';

            const cleanNumber = (this.cardNumber || '').replace(/\s+/g, '');
            const expParts = (this.cardExp || '').split('/');
            const expMonth = parseInt(expParts[0]?.trim(), 10);
            const expYearStr = expParts[1]?.trim() || '';
            const expYear = expYearStr.length === 2 ? '20' + expYearStr : expYearStr;

            const cardData = {
                card_number: cleanNumber,
                card_exp_month: String(expMonth).padStart(2, '0'),
                card_exp_year: String(expYear),
                card_cvv: this.cardCvv,
            };

            MidtransNew3ds.getCardToken(cardData, {
                onSuccess: async (res) => {
                    await this.chargeCardToken(res.token_id);
                },
                onFailure: (res) => {
                    this.cardSubmitting = false;
                    this.cardError = res.status_message || 'Could not verify card details. Please check your card number, expiry, and CVV.';
                }
            });
        },

        async chargeCardToken(tokenId) {
            try {
                const res = await fetch(`/api/customer/orders/${this.transactionId}/charge`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({
                        method: 'credit_card',
                        token_id: tokenId,
                    }),
                });

                const json = await res.json();
                if (!res.ok) {
                    this.cardSubmitting = false;
                    this.cardError = json.message || 'Payment failed. Please try again.';
                    return;
                }

                this.activeCharge = json.data;
                this.chargeStatus = 'pending';

                if (json.data?.redirect_url) {
                    this.handle3ds(json.data.redirect_url);
                } else {
                    this.cardSubmitting = false;
                    this.checkStatusNow();
                }

                this.startPolling();
            } catch (err) {
                this.cardSubmitting = false;
                this.cardError = 'Network error while processing payment. Please try again.';
            }
        },

        handle3ds(redirectUrl) {
            if (!redirectUrl) {
                this.checkStatusNow();
                return;
            }

            if (typeof MidtransNew3ds === 'undefined') {
                this.threeDsUrl = redirectUrl;
                this.threeDsOpen = true;
                return;
            }

            MidtransNew3ds.authenticate(redirectUrl, {
                performAuthentication: (url) => {
                    this.threeDsUrl = url;
                    this.threeDsOpen = true;
                },
                onSuccess: () => {
                    this.threeDsOpen = false;
                    this.cardSubmitting = false;
                    this.checkStatusNow();
                },
                onFailure: () => {
                    this.threeDsOpen = false;
                    this.cardSubmitting = false;
                    this.checkStatusNow();
                },
                onPending: () => {
                    this.threeDsOpen = false;
                    this.cardSubmitting = false;
                    this.checkStatusNow();
                },
                onClose: () => {
                    this.threeDsOpen = false;
                    this.cardSubmitting = false;
                    this.checkStatusNow();
                }
            });
        },

        close3dsModal() {
            this.threeDsOpen = false;
            this.threeDsUrl = '';
            this.cardSubmitting = false;
            this.checkStatusNow();
        },

        startPolling() {
            this.stopPolling();
            this.pollInterval = setInterval(() => {
                this.checkStatusNow();
            }, 2500);
        },

        stopPolling() {
            if (this.pollInterval) {
                clearInterval(this.pollInterval);
                this.pollInterval = null;
            }
        },

        async checkStatusNow() {
            if (this.chargeStatus === 'settlement' || this.remainingSeconds <= 0) {
                this.stopPolling();
                return;
            }

            try {
                const res = await fetch(`/api/customer/orders/${this.transactionId}/payment-status`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                });

                if (!res.ok) return;

                const data = await res.json();

                if (data.is_paid) {
                    this.stopPolling();
                    this.chargeStatus = 'settlement';
                    setTimeout(() => {
                        window.location.href = data.redirect_url || this.trackUrl;
                    }, 1200);
                } else if (data.is_failed) {
                    this.stopPolling();
                    this.chargeStatus = data.status || 'cancel';
                    if (data.message) {
                        this.errorMessage = data.message;
                    }
                }
            } catch (e) {
                console.error('Polling status error', e);
            }
        },

        async changeMethod() {
            this.stopPolling();
            this.loading = true;
            this.errorMessage = '';
            this.cardError = '';
            this.threeDsOpen = false;
            this.threeDsUrl = '';

            // If user was only on card input screen and hadn't charged yet, no need to cancel on server
            if (this.chargeStatus === 'card_input') {
                this.method = '';
                this.activeCharge = null;
                this.chargeStatus = 'idle';
                this.loading = false;
                return;
            }

            try {
                await fetch(`/api/customer/orders/${this.transactionId}/cancel-charge`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                });
            } catch (e) {
                console.error('Cancel charge error', e);
            } finally {
                this.method = '';
                this.activeCharge = null;
                this.chargeStatus = 'idle';
                this.loading = false;
            }
        },
    };
}
