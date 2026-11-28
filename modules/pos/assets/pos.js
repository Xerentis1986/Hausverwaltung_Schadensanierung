(function () {

    'use strict';



    const cart = [];

    const apiUrl = 'pos_api.php';

    let paymentMethods = [{ id: 'cash', name: 'Bar' }, { id: 'card', name: 'Karte' }];

    let selectedPayment = 'cash';
    let voucherCredit = 0;
    let appliedVoucherCode = '';

    const urlParams = new URLSearchParams(window.location.search);
    const preferredPayment = (urlParams.get('payment') || '').toLowerCase();

    const els = {

        search: document.getElementById('pos-search'),

        scan: document.getElementById('pos-scan'),

        articles: document.getElementById('pos-articles'),

        cart: document.getElementById('pos-cart'),

        subtotal: document.getElementById('pos-subtotal'),

        total: document.getElementById('pos-total'),

        payment: document.getElementById('pos-payment'),

        paymentButtons: document.getElementById('pos-payment-buttons'),

        discount: document.getElementById('pos-discount'),

        discountPanel: document.getElementById('pos-discount-panel'),

        toggleDiscount: document.getElementById('pos-toggle-discount'),

        toggleVoucher: document.getElementById('pos-toggle-voucher'),

        voucherPanel: document.getElementById('pos-voucher-panel'),

        voucherCode: document.getElementById('pos-voucher-code'),

        applyVoucher: document.getElementById('pos-apply-voucher'),

        voucherMsg: document.getElementById('pos-voucher-msg'),

        focusCustomer: document.getElementById('pos-focus-customer'),

        checkout: document.getElementById('pos-checkout'),

        clear: document.getElementById('pos-clear'),

        customer: document.getElementById('pos-customer'),

        customerId: document.getElementById('pos-customer-id'),

        customerList: document.getElementById('pos-customer-list'),

        message: document.getElementById('pos-message'),

    };



    function fmt(n) {

        return '€ ' + Number(n || 0).toFixed(2).replace('.', ',');

    }



    function cartSubtotal() {

        return cart.reduce(function (sum, line) {

            return sum + line.quantity * line.unit_price;

        }, 0);

    }



    function cartTotal() {

        const sub = cartSubtotal();

        const disc = parseFloat(els.discount?.value) || 0;

        let total = disc > 0 ? sub * (1 - disc / 100) : sub;

        total = Math.max(0, total - voucherCredit);

        return total;

    }



    function showMsg(text, ok) {

        if (!els.message) return;

        if (!text) {

            els.message.hidden = true;

            els.message.textContent = '';

            return;

        }

        els.message.innerHTML = text;

        els.message.className = 'hc-pos-message hc-pos-message-float ' + (ok ? 'is-success' : 'is-error');

        els.message.hidden = false;

    }



    async function api(action, data) {

        const res = await fetch(apiUrl + '?action=' + encodeURIComponent(action), {

            method: 'POST',

            headers: { 'Content-Type': 'application/json' },

            credentials: 'same-origin',

            body: JSON.stringify(data || {}),

        });

        return res.json();

    }



    function addToCart(article, qty) {

        const existing = cart.find(function (l) { return l.article_id === article.id; });

        if (existing) {

            existing.quantity += qty;

        } else {

            cart.push({

                article_id: article.id,

                name: article.name,

                unit_price: parseFloat(article.selling_price) || 0,

                tax_rate: parseFloat(article.tax_rate) || 20,

                quantity: qty,

            });

        }

        renderCart();

    }



    function changeQty(idx, delta) {

        if (!cart[idx]) return;

        cart[idx].quantity = Math.max(0.001, cart[idx].quantity + delta);

        renderCart();

    }



    function renderCart() {

        if (!els.cart) return;

        els.cart.innerHTML = '';

        if (cart.length === 0) {

            els.cart.innerHTML = '<p class="hc-pos-empty">Noch keine Artikel – rechts auswählen oder Barcode scannen.</p>';

        }

        cart.forEach(function (line, idx) {

            const lt = line.quantity * line.unit_price;

            const row = document.createElement('div');

            row.className = 'hc-pos-cart-line';

            row.innerHTML =

                '<div><strong>' + escapeHtml(line.name) + '</strong><small>' + fmt(line.unit_price) + '</small></div>' +

                '<div class="hc-pos-qty-wrap">' +

                    '<button type="button" class="hc-pos-qty-btn" data-qty-minus="' + idx + '" aria-label="Menge verringern">−</button>' +

                    '<span class="hc-pos-qty-val">' + formatQty(line.quantity) + '</span>' +

                    '<button type="button" class="hc-pos-qty-btn" data-qty-plus="' + idx + '" aria-label="Menge erhöhen">+</button>' +

                '</div>' +

                '<span class="hc-pos-line-total">' + fmt(lt) + '</span>' +

                '<button type="button" class="hc-pos-remove" data-remove="' + idx + '" aria-label="Entfernen">×</button>';

            els.cart.appendChild(row);

        });



        const sub = cartSubtotal();

        const total = cartTotal();

        const disc = parseFloat(els.discount?.value) || 0;

        if (els.subtotal) {

            let extra = disc > 0 ? ' · Rabatt ' + disc + ' %' : '';

            if (voucherCredit > 0) extra += ' · Gutschein ' + fmt(voucherCredit);

            if (voucherCredit > 0 && cartTotal() > 0) extra += ' · Rest bar/Karte ' + fmt(cartTotal());

            els.subtotal.textContent = cart.length

                ? 'Zwischensumme ' + fmt(sub) + extra

                : '';

        }

        if (els.total) els.total.textContent = fmt(total);



        els.cart.querySelectorAll('[data-qty-minus]').forEach(function (btn) {

            btn.addEventListener('click', function () {

                changeQty(parseInt(btn.getAttribute('data-qty-minus'), 10), -1);

            });

        });

        els.cart.querySelectorAll('[data-qty-plus]').forEach(function (btn) {

            btn.addEventListener('click', function () {

                changeQty(parseInt(btn.getAttribute('data-qty-plus'), 10), 1);

            });

        });

        els.cart.querySelectorAll('[data-remove]').forEach(function (btn) {

            btn.addEventListener('click', function () {

                cart.splice(parseInt(btn.getAttribute('data-remove'), 10), 1);

                renderCart();

            });

        });

    }



    function formatQty(q) {

        const n = Number(q);

        if (Number.isInteger(n)) return String(n);

        return n.toFixed(3).replace(/\.?0+$/, '');

    }



    function escapeHtml(s) {

        return String(s).replace(/[&<>"']/g, function (c) {

            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];

        });

    }



    async function searchArticles(q) {

        const data = await api('search', { q: q });

        if (!els.articles) return;

        els.articles.innerHTML = '';

        (data.articles || []).forEach(function (a) {

            const btn = document.createElement('button');

            btn.type = 'button';

            btn.className = 'hc-pos-tile';

            btn.innerHTML =

                '<div class="hc-pos-tile-price">' + fmt(a.selling_price) + '</div>' +

                '<div class="hc-pos-tile-name">' + escapeHtml(a.name) + '</div>';

            btn.addEventListener('click', function () { addToCart(a, 1); });

            els.articles.appendChild(btn);

        });

    }



    async function searchCustomers(q) {

        if (!els.customerList || q.length < 2) return;

        const data = await api('customers', { q: q });

        els.customerList.innerHTML = '';

        (data.customers || []).forEach(function (c) {

            const opt = document.createElement('option');

            opt.value = c.label;

            opt.dataset.id = c.id;

            els.customerList.appendChild(opt);

        });

    }



    function resolveCustomerId() {

        if (!els.customer || !els.customerId) return null;

        const val = els.customer.value.trim();

        if (!val) {

            els.customerId.value = '';

            return null;

        }

        const opts = els.customerList?.querySelectorAll('option') || [];

        for (let i = 0; i < opts.length; i++) {

            if (opts[i].value === val) {

                els.customerId.value = opts[i].dataset.id || '';

                return parseInt(els.customerId.value, 10) || null;

            }

        }

        return parseInt(els.customerId.value, 10) || null;

    }



    async function handleScan(code) {

        const data = await api('barcode', { code: code });

        if (data.success && data.article) {

            addToCart(data.article, 1);

            if (els.scan) els.scan.value = '';

            showMsg('', true);

        } else {

            showMsg('Artikel nicht gefunden: ' + escapeHtml(code), false);

        }

    }



    function renderPaymentButtons() {

        if (!els.paymentButtons) return;

        els.paymentButtons.innerHTML = '';

        paymentMethods.forEach(function (m, index) {

            const id = String(m.id ?? m.name ?? index);

            const btn = document.createElement('button');

            btn.type = 'button';

            btn.className = 'hc-pos-pay-btn' + (selectedPayment === id ? ' is-active' : '');

            btn.textContent = m.name || id;

            btn.addEventListener('click', function () {

                selectedPayment = id;

                if (els.payment) els.payment.value = id;

                renderPaymentButtons();

            });

            els.paymentButtons.appendChild(btn);

        });

        if (els.payment) {

            els.payment.innerHTML = paymentMethods.map(function (m, index) {

                const id = String(m.id ?? m.name ?? index);

                return '<option value="' + escapeHtml(id) + '">' + escapeHtml(m.name || id) + '</option>';

            }).join('');

            els.payment.value = selectedPayment;

        }

    }



    function pickPreferredPayment() {

        if (!preferredPayment) return;

        const match = paymentMethods.find(function (m) {

            const id = String(m.id ?? '').toLowerCase();

            const name = String(m.name ?? '').toLowerCase();

            if (preferredPayment === 'card') {

                return id.includes('card') || id.includes('karte') || name.includes('karte') || name.includes('card');

            }

            return id === preferredPayment || name.includes(preferredPayment);

        });

        if (match) {

            selectedPayment = String(match.id ?? match.name);

            if (els.payment) els.payment.value = selectedPayment;

        }

    }



    async function applyVoucher() {

        const code = (els.voucherCode?.value || '').trim();

        if (!code) {

            if (els.voucherMsg) {

                els.voucherMsg.textContent = 'Bitte Gutscheincode eingeben.';

                els.voucherMsg.className = 'hc-pos-voucher-msg is-error';

            }

            return;

        }

        if (!cart.length) {

            if (els.voucherMsg) {

                els.voucherMsg.textContent = 'Zuerst Artikel zum Bon hinzufügen.';

                els.voucherMsg.className = 'hc-pos-voucher-msg is-error';

            }

            return;

        }

        const disc = parseFloat(els.discount?.value) || 0;

        let due = cartSubtotal();

        if (disc > 0) due *= (1 - disc / 100);

        due = Math.max(0, due - voucherCredit);

        if (due <= 0) {

            if (els.voucherMsg) {

                els.voucherMsg.textContent = 'Kein offener Betrag mehr.';

                els.voucherMsg.className = 'hc-pos-voucher-msg is-error';

            }

            return;

        }

        const data = await api('voucher_redeem', { code: code, amount: due });

        if (!data.success) {

            if (els.voucherMsg) {

                els.voucherMsg.textContent = data.message || 'Einlösung fehlgeschlagen.';

                els.voucherMsg.className = 'hc-pos-voucher-msg is-error';

            }

            return;

        }

        voucherCredit += parseFloat(data.amount) || 0;

        appliedVoucherCode = code;

        if (els.voucherMsg) {

            els.voucherMsg.textContent = data.message || 'Gutschein eingelöst.';

            els.voucherMsg.className = 'hc-pos-voucher-msg is-ok';

        }

        if (data.partial && els.toggleVoucher) {

            els.toggleVoucher.classList.add('is-active');

        }

        renderCart();

    }



    async function checkout() {

        if (!cart.length) {

            showMsg('Warenkorb ist leer.', false);

            return;

        }

        const discount = parseFloat(els.discount?.value) || 0;

        const payment = selectedPayment || els.payment?.value || 'cash';

        const customerId = resolveCustomerId();

        els.checkout.disabled = true;

        const data = await api('checkout', {

            cart: cart,

            payment_method: payment,

            discount_percent: discount,

            customer_id: customerId,

            voucher_amount: voucherCredit,

            voucher_code: appliedVoucherCode,

        });

        els.checkout.disabled = false;

        if (data.success) {

            cart.length = 0;

            if (els.customer) els.customer.value = '';

            if (els.customerId) els.customerId.value = '';

            if (els.discount) els.discount.value = '';

            if (els.discountPanel) els.discountPanel.hidden = true;

            if (els.toggleDiscount) els.toggleDiscount.classList.remove('is-active');

            voucherCredit = 0;

            appliedVoucherCode = '';

            if (els.voucherCode) els.voucherCode.value = '';

            if (els.voucherMsg) els.voucherMsg.textContent = '';

            renderCart();

            const pdfHint = data.hellocash_invoice_id

                ? ' <a href="receipt_pdf.php?hellocash_id=' + data.hellocash_invoice_id + '" target="_blank" rel="noopener">Bon PDF</a>'

                : '';

            showMsg('Beleg #' + (data.hellocash_invoice_id || data.receipt_id) + ' erstellt.' + pdfHint, true);

        } else {

            showMsg(escapeHtml(data.message || 'Checkout fehlgeschlagen.'), false);

        }

    }



    async function loadPaymentMethods() {

        try {

            const data = await api('payment_methods', {});

            const methods = data.data?.payment_methods || data.data?.methods;

            if (Array.isArray(methods) && methods.length) {

                paymentMethods = methods.map(function (m) {

                    return { id: String(m.id ?? m.key ?? m.name), name: m.name || m.label || String(m.id) };

                });

                selectedPayment = String(paymentMethods[0].id);

            }

        } catch (e) { /* defaults */ }

        pickPreferredPayment();

        renderPaymentButtons();

    }



    let searchTimer;

    els.search?.addEventListener('input', function () {

        clearTimeout(searchTimer);

        searchTimer = setTimeout(function () { searchArticles(els.search.value); }, 250);

    });



    let customerTimer;

    els.customer?.addEventListener('input', function () {

        clearTimeout(customerTimer);

        customerTimer = setTimeout(function () { searchCustomers(els.customer.value); }, 300);

    });



    els.scan?.addEventListener('keydown', function (e) {

        if (e.key === 'Enter') {

            e.preventDefault();

            handleScan(els.scan.value.trim());

        }

    });



    els.discount?.addEventListener('input', renderCart);



    els.toggleDiscount?.addEventListener('click', function () {

        if (!els.discountPanel) return;

        const open = els.discountPanel.hidden;

        els.discountPanel.hidden = !open;

        els.toggleDiscount.classList.toggle('is-active', open);

        if (open && els.discount) els.discount.focus();

    });



    els.toggleVoucher?.addEventListener('click', function () {

        if (!els.voucherPanel) return;

        const open = els.voucherPanel.hidden;

        els.voucherPanel.hidden = !open;

        els.toggleVoucher.classList.toggle('is-active', open);

        if (open && els.voucherCode) els.voucherCode.focus();

    });



    els.applyVoucher?.addEventListener('click', applyVoucher);



    els.focusCustomer?.addEventListener('click', function () {

        if (els.customer) {

            els.customer.focus();

            els.customer.select();

        }

    });



    els.checkout?.addEventListener('click', checkout);

    els.clear?.addEventListener('click', function () {

        cart.length = 0;

        voucherCredit = 0;

        appliedVoucherCode = '';

        renderCart();

    });



    els.scan?.focus();



    searchArticles('');

    loadPaymentMethods();

    renderCart();

})();

