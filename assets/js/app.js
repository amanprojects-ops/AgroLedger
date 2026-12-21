/**
 * AgroLedger - SweetAlert2, Work Category Calculator, Direct Settle & UPI QR Engine
 */
(function () {
    'use strict';

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatInr(amount) {
        const val = Number(amount) || 0;
        return '₹' + val.toLocaleString('en-IN', {
            minimumFractionDigits: val % 1 === 0 ? 0 : 2,
            maximumFractionDigits: 2
        });
    }

    function copyTextSafe(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise((resolve, reject) => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy') ? resolve() : reject(new Error('Copy failed'));
            } catch (err) {
                reject(err);
            } finally {
                ta.remove();
            }
        });
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) {
            return meta.content;
        }
        const input = document.querySelector('input[name="_csrf_token"]');
        return input ? input.value : '';
    }

    const AgroSwal = {
        hasSwal() {
            return typeof window.Swal !== 'undefined';
        },
        toast(icon, title) {
            if (!this.hasSwal()) {
                return Promise.resolve();
            }
            const Toast = window.Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3400,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', window.Swal.stopTimer);
                    toast.addEventListener('mouseleave', window.Swal.resumeTimer);
                }
            });
            return Toast.fire({ icon: icon || 'info', title: title || '' });
        },
        alert(icon, title, text) {
            if (!this.hasSwal()) {
                return Promise.resolve();
            }
            return window.Swal.fire({
                icon: icon || 'info',
                title: title || '',
                text: text || '',
                confirmButtonColor: '#15803d',
                confirmButtonText: 'OK'
            });
        },
        error(text, title) {
            return this.alert('error', title || 'Error', text || '');
        },
        confirm(opts) {
            if (!this.hasSwal()) {
                return Promise.resolve({ isConfirmed: false });
            }
            return window.Swal.fire({
                icon: opts.icon || 'warning',
                title: opts.title || 'क्या आप सुनिश्चित हैं?',
                text: opts.text || '',
                showCancelButton: true,
                confirmButtonColor: opts.confirmColor || '#15803d',
                cancelButtonColor: '#64748b',
                confirmButtonText: opts.confirmText || 'हाँ, जारी रखें',
                cancelButtonText: opts.cancelText || 'रद्द करें'
            });
        }
    };
    window.AgroSwal = AgroSwal;

    function mapFlashIcon(type) {
        if (type === 'danger' || type === 'error') {
            return 'error';
        }
        if (type === 'warning') {
            return 'warning';
        }
        if (type === 'info' || type === 'primary') {
            return 'info';
        }
        return 'success';
    }

    function initFlashAlerts() {
        const flashEl = document.getElementById('agroFlashData');
        if (flashEl && flashEl.dataset.message) {
            const type = flashEl.dataset.type || 'success';
            const icon = mapFlashIcon(type);
            const msg = flashEl.dataset.message;
            if (icon === 'success') {
                AgroSwal.toast('success', msg);
            } else {
                const titleMap = {
                    error: 'Action Failed',
                    warning: 'Notice',
                    info: 'Information'
                };
                AgroSwal.alert(icon, titleMap[icon] || 'Notice', msg);
            }
        }

        const pageAlert = document.getElementById('agroPageAlert');
        if (pageAlert && pageAlert.dataset.message) {
            const icon = mapFlashIcon(pageAlert.dataset.type || 'error');
            AgroSwal.alert(icon, pageAlert.dataset.title || 'Alert', pageAlert.dataset.message);
        }
    }

    function initSwalConfirmForms() {
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!form || !form.matches || !form.matches('form[data-swal-confirm]')) {
                return;
            }
            if (form.dataset.swalConfirmed === '1') {
                return;
            }
            event.preventDefault();
            const message = form.dataset.swalConfirm || 'Are you sure?';
            const title = form.dataset.swalTitle || 'Confirm Action';
            const btnText = form.dataset.swalConfirmBtn || 'Yes, Continue';
            const icon = form.dataset.swalIcon || 'warning';
            const confirmColor = form.dataset.swalColor || '#dc2626';

            AgroSwal.confirm({
                icon: icon,
                title: title,
                text: message,
                confirmText: btnText,
                confirmColor: confirmColor
            }).then((res) => {
                if (res.isConfirmed) {
                    form.dataset.swalConfirmed = '1';
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
        });
    }

    function submitDynamicPost(actionUrl, fields) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = actionUrl;
        form.style.display = 'none';

        const allFields = Object.assign({ _csrf_token: getCsrfToken() }, fields);
        Object.keys(allFields).forEach((key) => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = key;
            inp.value = allFields[key] == null ? '' : String(allFields[key]);
            form.appendChild(inp);
        });

        document.body.appendChild(form);
        HTMLFormElement.prototype.submit.call(form);
    }

    function localIsoDate() {
        const d = new Date();
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function openDirectSettleModal(cfg) {
        if (!AgroSwal.hasSwal()) {
            return;
        }
        const due = Math.max(0, Number(cfg.due) || 0);
        const advance = Math.max(0, Number(cfg.advance) || 0);
        const totalWork = Number(cfg.totalWork) || 0;
        const totalPaid = Number(cfg.totalPaid) || 0;
        const today = localIsoDate();

        if (due <= 0) {
            AgroSwal.alert('info', 'Hisab Already Clear', `${cfg.customerName || 'Customer'} का कोई बकाया (Due) शेष नहीं है।`);
            return;
        }

        const advSection = advance > 0
            ? `<div class="form-check text-start p-2 mb-2 rounded bg-primary-subtle border border-primary-subtle">
                   <input class="form-check-input ms-0 me-2" type="checkbox" id="swalSettleUseAdv" checked>
                   <label class="form-check-label small fw-semibold text-primary-emphasis" for="swalSettleUseAdv">
                       पहले Advance (${formatInr(advance)}) को बकाया में Adjust करें
                   </label>
               </div>`
            : '';

        const html = `
            <div class="text-start small">
                <div class="p-2 rounded bg-light border mb-3">
                    <div class="fw-bold text-dark mb-1">${escapeHtml(cfg.customerName)}</div>
                    <div class="d-flex justify-content-between text-muted">
                        <span>Total Work: <strong>${formatInr(totalWork)}</strong></span>
                        <span>Paid: <strong class="text-success">${formatInr(totalPaid)}</strong></span>
                    </div>
                    <div class="d-flex justify-content-between mt-1 pt-1 border-top">
                        <span>Outstanding Due: <strong class="text-danger">${formatInr(due)}</strong></span>
                        <span>Advance: <strong class="text-primary">${formatInr(advance)}</strong></span>
                    </div>
                    <div class="mt-2 p-2 rounded bg-success-subtle text-success-emphasis d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Cash / UPI से प्राप्त राशि:</span>
                        <strong class="fs-6" id="swalSettleCashPreview">${formatInr(Math.max(0, due - advance))}</strong>
                    </div>
                </div>
                ${advSection}
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Payment Mode</label>
                        <select id="swalSettleMode" class="form-select form-select-sm">
                            <option value="cash">Cash (नकद)</option>
                            <option value="upi">UPI / PhonePe / GPay</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Settle Date</label>
                        <input type="date" id="swalSettleDate" class="form-control form-control-sm" value="${today}">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Settlement Amount (₹)</label>
                    <input type="number" step="0.01" min="1" max="${due}" id="swalSettleAmount" class="form-control form-control-sm fw-bold" value="${due}">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Note</label>
                    <input type="text" id="swalSettleNote" class="form-control form-control-sm" value="Direct Full Settlement (Hisab Clear)">
                </div>
                <div class="text-end mt-2">
                    <button type="button" id="swalSwitchToQrBtn" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-qr-code me-1"></i>UPI Payment Link / QR बनाएं
                    </button>
                </div>
            </div>
        `;

        window.Swal.fire({
            title: 'Direct Settle Hisab',
            html: html,
            icon: 'question',
            width: 480,
            showCancelButton: true,
            confirmButtonColor: '#15803d',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Settle & Clear Due',
            cancelButtonText: 'Cancel',
            didOpen: () => {
                const advCb = document.getElementById('swalSettleUseAdv');
                const amtInput = document.getElementById('swalSettleAmount');
                const cashOut = document.getElementById('swalSettleCashPreview');
                const qrSwitch = document.getElementById('swalSwitchToQrBtn');

                const updateCashPreview = () => {
                    const target = Math.min(due, Math.max(0, Number(amtInput.value) || 0));
                    const useAdv = advCb ? advCb.checked : false;
                    const advUsed = useAdv ? Math.min(advance, target) : 0;
                    if (cashOut) {
                        cashOut.textContent = formatInr(Math.max(0, target - advUsed));
                    }
                };
                if (advCb) {
                    advCb.addEventListener('change', updateCashPreview);
                }
                if (amtInput) {
                    amtInput.addEventListener('input', updateCashPreview);
                }
                updateCashPreview();

                if (qrSwitch) {
                    qrSwitch.addEventListener('click', () => {
                        const chosenAmt = Math.min(due, Math.max(1, Number(amtInput ? amtInput.value : due) || due));
                        window.Swal.close();
                        openPaymentLinkModal({
                            customerId: cfg.customerId,
                            customerName: cfg.customerName,
                            customerPhone: cfg.customerPhone || '',
                            amount: chosenAmt,
                            note: 'Hisab Settlement - ' + (cfg.customerName || ''),
                            workId: ''
                        });
                    });
                }
            },
            preConfirm: () => {
                const amt = Number(document.getElementById('swalSettleAmount').value) || 0;
                if (amt <= 0 || amt > due) {
                    window.Swal.showValidationMessage(`राशि ₹1 से ${formatInr(due)} के बीच दर्ज करें।`);
                    return false;
                }
                const advCb = document.getElementById('swalSettleUseAdv');
                return {
                    amount: amt,
                    mode: document.getElementById('swalSettleMode').value,
                    date: document.getElementById('swalSettleDate').value || today,
                    note: document.getElementById('swalSettleNote').value.trim(),
                    useAdvance: advCb && advCb.checked ? '1' : '0'
                };
            }
        }).then((res) => {
            if (!res.isConfirmed || !res.value) {
                return;
            }
            submitDynamicPost(cfg.actionUrl || 'customers.php', {
                action: 'settle_due',
                customer_id: cfg.customerId,
                settle_amount: res.value.amount,
                payment_mode: res.value.mode,
                payment_date: res.value.date,
                use_advance: res.value.useAdvance,
                note: res.value.note,
                return_to: cfg.returnUrl || ''
            });
        });
    }

    function initDirectSettleButtons() {
        document.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-agro-settle-btn]');
            if (!btn) {
                return;
            }
            event.preventDefault();
            openDirectSettleModal({
                customerId: btn.dataset.customerId || '',
                customerName: btn.dataset.customerName || 'Customer',
                customerPhone: btn.dataset.customerPhone || '',
                totalWork: btn.dataset.totalWork || '0',
                totalPaid: btn.dataset.totalPaid || '0',
                due: btn.dataset.due || '0',
                advance: btn.dataset.advance || '0',
                actionUrl: btn.dataset.actionUrl || 'customers.php',
                returnUrl: btn.dataset.returnUrl || ''
            });
        });
    }

    function downloadQrCardPng(qrContainer, meta) {
        const srcCanvas = qrContainer.querySelector('canvas');
        const srcImg = qrContainer.querySelector('img');
        const drawSource = srcCanvas || srcImg;
        if (!drawSource) {
            AgroSwal.toast('error', 'QR कोड अभी तैयार नहीं है।');
            return;
        }

        const out = document.createElement('canvas');
        out.width = 420;
        out.height = 510;
        const ctx = out.getContext('2d');

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, out.width, out.height);

        ctx.fillStyle = '#15803d';
        ctx.fillRect(0, 0, out.width, 72);
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 18px Inter, Arial, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(meta.businessName || 'AgroLedger', out.width / 2, 34);
        ctx.font = '13px Inter, Arial, sans-serif';
        ctx.fillText('UPI Payment QR Code', out.width / 2, 56);

        ctx.fillStyle = '#0f172a';
        ctx.font = 'bold 28px Inter, Arial, sans-serif';
        ctx.fillText(formatInr(meta.amount || 0), out.width / 2, 114);

        ctx.fillStyle = '#475569';
        ctx.font = '14px Inter, Arial, sans-serif';
        ctx.fillText('Customer: ' + (meta.customerName || ''), out.width / 2, 140);

        ctx.drawImage(drawSource, 90, 160, 240, 240);

        ctx.fillStyle = '#1e293b';
        ctx.font = 'bold 14px Inter, Arial, sans-serif';
        ctx.fillText('UPI ID: ' + (meta.upiId || ''), out.width / 2, 434);
        ctx.fillStyle = '#64748b';
        ctx.font = '12px Inter, Arial, sans-serif';
        ctx.fillText('Scan with PhonePe, GPay, Paytm or BHIM', out.width / 2, 464);

        const a = document.createElement('a');
        a.href = out.toDataURL('image/png');
        a.download = `agroledger_qr_${(meta.customerName || 'customer').replace(/[^a-z0-9]+/gi, '_')}.png`;
        a.click();
        AgroSwal.toast('success', 'QR Code PNG डाउनलोड हो गया!');
    }

    function showGeneratedQrModal(link) {
        if (!AgroSwal.hasSwal()) {
            return;
        }
        const businessName = link.business_name || document.body.dataset.businessName || 'AgroLedger';
        const isPaid = link.status === 'paid';
        const statusBadge = isPaid
            ? '<span class="badge bg-success-subtle text-success border">PAID</span>'
            : (link.status === 'cancelled'
                ? '<span class="badge bg-secondary-subtle text-secondary border">CANCELLED</span>'
                : '<span class="badge bg-warning-subtle text-warning-emphasis border">ACTIVE LINK</span>');

        const html = `
            <div class="text-center">
                <div class="mb-2 d-flex justify-content-center align-items-center gap-2">
                    <span class="fw-bold text-dark">${escapeHtml(link.customer_name || '')}</span>
                    ${statusBadge}
                </div>
                <div class="fs-3 fw-bold text-success mb-1">${formatInr(link.amount)}</div>
                <div class="small text-muted mb-3">UPI: <code>${escapeHtml(link.upi_id)}</code> · ${escapeHtml(link.note || '')}</div>

                <div class="agro-qr-box mb-3" id="agroSwalQrCanvas"></div>

                <div class="input-group input-group-sm mb-2">
                    <input type="text" class="form-control" id="agroSharePayUrl" value="${escapeHtml(link.pay_url)}" readonly>
                    <button type="button" class="btn btn-outline-success" id="agroCopyPayUrlBtn">
                        <i class="bi bi-clipboard me-1"></i>Copy Link
                    </button>
                </div>

                <div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
                    <a href="${escapeHtml(link.whatsapp_url)}" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                        <i class="bi bi-whatsapp me-1"></i>WhatsApp Share
                    </a>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="agroDownloadQrBtn">
                        <i class="bi bi-download me-1"></i>Download QR
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="agroCopyUpiUriBtn">
                        <i class="bi bi-link-45deg me-1"></i>Copy UPI URI
                    </button>
                    <a href="${escapeHtml(link.pay_url)}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Page
                    </a>
                </div>
            </div>
        `;

        window.Swal.fire({
            title: 'Payment Link & UPI QR Ready',
            html: html,
            width: 500,
            showDenyButton: !isPaid && Boolean(link.id),
            denyButtonText: 'Mark Paid (UPI Received)',
            denyButtonColor: '#0284c7',
            confirmButtonText: 'Close',
            confirmButtonColor: '#15803d',
            didOpen: () => {
                const qrBox = document.getElementById('agroSwalQrCanvas');
                if (qrBox && typeof window.QRCode !== 'undefined') {
                    new window.QRCode(qrBox, {
                        text: link.upi_uri,
                        width: 210,
                        height: 210,
                        colorDark: '#0f172a',
                        colorLight: '#ffffff',
                        correctLevel: window.QRCode.CorrectLevel.M
                    });
                }

                const copyBtn = document.getElementById('agroCopyPayUrlBtn');
                if (copyBtn) {
                    copyBtn.addEventListener('click', () => {
                        copyTextSafe(link.pay_url).then(() => {
                            AgroSwal.toast('success', 'Shareable Payment Link copied!');
                        }).catch(() => {
                            AgroSwal.alert('info', 'Copy Link', link.pay_url);
                        });
                    });
                }

                const copyUpiBtn = document.getElementById('agroCopyUpiUriBtn');
                if (copyUpiBtn) {
                    copyUpiBtn.addEventListener('click', () => {
                        copyTextSafe(link.upi_uri).then(() => {
                            AgroSwal.toast('success', 'UPI Deep Link copied!');
                        }).catch(() => {
                            AgroSwal.alert('info', 'Copy UPI URI', link.upi_uri);
                        });
                    });
                }

                const dlBtn = document.getElementById('agroDownloadQrBtn');
                if (dlBtn && qrBox) {
                    dlBtn.addEventListener('click', () => {
                        downloadQrCardPng(qrBox, {
                            businessName: businessName,
                            customerName: link.customer_name,
                            amount: link.amount,
                            upiId: link.upi_id
                        });
                    });
                }
            }
        }).then((res) => {
            if (res.isDenied && link.id) {
                fetch('api/v1/payment_links.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ action: 'mark_paid', id: link.id })
                })
                    .then((r) => r.json())
                    .then((data) => {
                        if (data.status === 'ok') {
                            AgroSwal.alert('success', 'Payment Recorded!', 'UPI भुगतान दर्ज हो गया और बकाया अपडेट कर दिया गया।')
                                .then(() => window.location.reload());
                        } else {
                            AgroSwal.alert('error', 'Failed', data.message || 'Could not update payment.');
                        }
                    })
                    .catch(() => AgroSwal.alert('error', 'Network Error', 'Server से संपर्क नहीं हो सका।'));
            }
        });
    }

    function openPaymentLinkModal(cfg) {
        if (!AgroSwal.hasSwal()) {
            return;
        }
        const defaultUpi = document.body.dataset.upiId || '';
        const defaultPayee = document.body.dataset.upiName || document.body.dataset.businessName || 'AgroLedger';
        const defaultAmt = Math.max(0, Number(cfg.amount) || 0);

        const html = `
            <div class="text-start small">
                <div class="p-2 rounded bg-light border mb-3">
                    <div class="fw-semibold text-dark">${escapeHtml(cfg.customerName || 'Customer')}</div>
                    <div class="text-muted">${cfg.customerPhone ? 'Mobile: ' + escapeHtml(cfg.customerPhone) : 'Generate UPI QR & WhatsApp Payment Link'}</div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Amount (₹) *</label>
                        <input type="number" step="0.01" min="1" id="swalQrAmount" class="form-control form-control-sm fw-bold" value="${defaultAmt > 0 ? defaultAmt : ''}" placeholder="500">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1">Your UPI ID (VPA) *</label>
                        <input type="text" id="swalQrUpiId" class="form-control form-control-sm" value="${escapeHtml(defaultUpi)}" placeholder="e.g. 9800000001@ybl">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Payee / Business Name</label>
                    <input type="text" id="swalQrPayeeName" class="form-control form-control-sm" value="${escapeHtml(defaultPayee)}">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold mb-1">Payment Note / Work Summary</label>
                    <input type="text" id="swalQrNote" class="form-control form-control-sm" value="${escapeHtml(cfg.note || '')}" placeholder="जैसे: Rotavator / Trolley Hisab">
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="swalSaveUpiCheck" ${defaultUpi === '' ? 'checked' : ''}>
                    <label class="form-check-label small" for="swalSaveUpiCheck">
                        इस UPI ID को Business Settings में Save करें
                    </label>
                </div>
            </div>
        `;

        window.Swal.fire({
            title: 'Generate Payment Link & QR',
            html: html,
            width: 480,
            showCancelButton: true,
            confirmButtonColor: '#15803d',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Generate Link & QR',
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: true,
            preConfirm: () => {
                const amt = Number(document.getElementById('swalQrAmount').value) || 0;
                const upiId = document.getElementById('swalQrUpiId').value.trim();
                const payeeName = document.getElementById('swalQrPayeeName').value.trim();
                const note = document.getElementById('swalQrNote').value.trim();
                const saveUpi = document.getElementById('swalSaveUpiCheck').checked;

                if (amt <= 0) {
                    window.Swal.showValidationMessage('कृपया सही राशि (Amount > 0) दर्ज करें।');
                    return false;
                }
                if (!/^[A-Za-z0-9._\-]{2,64}@[A-Za-z0-9.\-]{2,64}$/.test(upiId)) {
                    window.Swal.showValidationMessage('कृपया सही UPI ID दर्ज करें (जैसे: name@okaxis या 9800000001@ybl)।');
                    return false;
                }

                return fetch('api/v1/payment_links.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({
                        action: 'create',
                        customer_id: Number(cfg.customerId),
                        work_record_id: cfg.workId ? Number(cfg.workId) : null,
                        amount: amt,
                        upi_id: upiId,
                        payee_name: payeeName,
                        note: note,
                        save_upi_to_settings: saveUpi
                    })
                })
                    .then((resp) => resp.text().then((raw) => {
                        let data = {};
                        try {
                            data = JSON.parse(raw);
                        } catch (e) {
                            data = { status: 'error', message: 'Invalid server response (' + resp.status + ')' };
                        }
                        return { ok: resp.ok, data: data };
                    }))
                    .then(({ ok, data }) => {
                        if (!ok || data.status !== 'ok') {
                            window.Swal.showValidationMessage(data.message || 'Payment link create नहीं हो सका।');
                            return false;
                        }
                        if (saveUpi) {
                            document.body.dataset.upiId = upiId;
                            document.body.dataset.upiName = payeeName;
                        }
                        return data.link;
                    })
                    .catch((err) => {
                        window.Swal.showValidationMessage((err && err.message) ? err.message : 'MySQL / API से संपर्क नहीं हो सका।');
                        return false;
                    });
            },
            allowOutsideClick: () => !window.Swal.isLoading()
        }).then((res) => {
            if (res.isConfirmed && res.value) {
                showGeneratedQrModal(res.value);
            }
        });
    }

    function initPaymentLinkButtons() {
        document.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-agro-qr-btn]');
            if (!btn) {
                return;
            }
            event.preventDefault();

            if (btn.dataset.existingUpiUri) {
                showGeneratedQrModal({
                    id: Number(btn.dataset.existingId || 0),
                    customer_name: btn.dataset.customerName || '',
                    amount: Number(btn.dataset.amount || 0),
                    upi_id: btn.dataset.upiId || '',
                    note: btn.dataset.note || '',
                    status: btn.dataset.status || 'active',
                    upi_uri: btn.dataset.existingUpiUri,
                    pay_url: btn.dataset.existingPayUrl || '',
                    whatsapp_url: btn.dataset.existingWaUrl || '',
                    business_name: document.body.dataset.businessName || 'AgroLedger'
                });
                return;
            }

            openPaymentLinkModal({
                customerId: btn.dataset.customerId || '',
                customerName: btn.dataset.customerName || 'Customer',
                customerPhone: btn.dataset.customerPhone || '',
                amount: btn.dataset.amount || '0',
                workId: btn.dataset.workId || '',
                note: btn.dataset.note || ''
            });
        });

        const autoQr = document.getElementById('agroAutoQrTrigger');
        if (autoQr) {
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', 'work_history.php');
            }
            openPaymentLinkModal({
                customerId: autoQr.dataset.customerId || '',
                customerName: autoQr.dataset.customerName || 'Customer',
                customerPhone: autoQr.dataset.customerPhone || '',
                amount: autoQr.dataset.amount || '0',
                workId: autoQr.dataset.workId || '',
                note: autoQr.dataset.note || ''
            });
        }
    }

    function initLandRateCalculator() {
        const catInput = document.getElementById('workCategoryInput');
        const bighaEl = document.getElementById('calcBigha');
        const kathaEl = document.getElementById('calcKatha');
        const dhurEl = document.getElementById('calcDhur');
        const rateSelectEl = document.getElementById('calcWorkRate');
        const customRateEl = document.getElementById('calcCustomRate');

        const outKatha = document.getElementById('outTotalKatha');
        const outDecimal = document.getElementById('outTotalDecimal');
        const outAmount = document.getElementById('outExpectedAmount');
        const expectedInput = document.getElementById('workExpectedInput');
        const paidInput = document.getElementById('workPaidInput');
        const duePreview = document.getElementById('workDuePreview');
        const saveQrBtn = document.getElementById('saveAndQrBtn');

        // Non-land controls (work.php)
        const landSection = document.getElementById('landWorkSection');
        const nonLandSection = document.getElementById('nonLandWorkSection');
        const itemNameEl = document.getElementById('workItemNameInput');
        const qtyEl = document.getElementById('workQtyInput');
        const unitEl = document.getElementById('workUnitInput');
        const unitRateEl = document.getElementById('workUnitRateInput');
        const nonLandRateSel = document.getElementById('nonLandRateSelect');
        const presetBoxes = document.querySelectorAll('[data-preset-cat]');
        const catPills = document.querySelectorAll('[data-work-cat]');

        const updateDuePreview = () => {
            if (!expectedInput || !paidInput || !duePreview) {
                return;
            }
            const exp = Math.max(0, parseFloat(expectedInput.value) || 0);
            const paid = Math.max(0, parseFloat(paidInput.value) || 0);
            const due = Math.max(0, exp - paid);
            duePreview.value = formatInr(due);
            if (saveQrBtn) {
                saveQrBtn.disabled = due <= 0;
            }
        };

        if (expectedInput && paidInput) {
            expectedInput.addEventListener('input', updateDuePreview);
            paidInput.addEventListener('input', updateDuePreview);
        }

        if (!bighaEl || !kathaEl || !dhurEl || !rateSelectEl || !customRateEl) {
            return;
        }

        const currentCategory = () => (catInput ? catInput.value : 'land');
        const workFormEl = document.getElementById('dailyWorkForm');
        const minServiceFee = Math.max(0, parseFloat(workFormEl && workFormEl.dataset.minFee ? workFormEl.dataset.minFee : '0') || 0);
        const applyMinFeeLimit = (amt) => (minServiceFee > 0 && amt > 0 && amt < minServiceFee) ? minServiceFee : amt;

        const recalcLand = () => {
            const bigha = Math.max(0, parseFloat(bighaEl.value) || 0);
            const katha = Math.max(0, parseFloat(kathaEl.value) || 0);
            const dhur = Math.max(0, parseFloat(dhurEl.value) || 0);
            const rate = Math.max(0, parseFloat(customRateEl.value) || 0);

            const totalKatha = (bigha * 20) + katha + (dhur / 20);
            const totalDecimal = totalKatha * 5;
            const rawAmount = Math.round(totalKatha * rate * 100) / 100;
            const amount = applyMinFeeLimit(rawAmount);

            if (outKatha) {
                outKatha.textContent = totalKatha.toFixed(2).replace(/\.00$/, '') + ' कट्ठा';
            }
            if (outDecimal) {
                outDecimal.textContent = totalDecimal.toFixed(2).replace(/\.00$/, '') + ' Decimal';
            }
            if (outAmount) {
                outAmount.textContent = formatInr(amount) + (amount > rawAmount ? ' (Min Fee)' : '');
            }

            if (expectedInput && currentCategory() === 'land') {
                expectedInput.value = amount % 1 === 0 ? String(amount) : amount.toFixed(2);
                updateDuePreview();
            }
        };

        const recalcNonLand = () => {
            if (!qtyEl || !unitRateEl || currentCategory() === 'land') {
                return;
            }
            const qty = Math.max(0, parseFloat(qtyEl.value) || 0);
            const rate = Math.max(0, parseFloat(unitRateEl.value) || 0);
            const rawAmount = Math.round(qty * rate * 100) / 100;
            const amount = applyMinFeeLimit(rawAmount);
            if (outAmount) {
                outAmount.textContent = formatInr(amount) + (amount > rawAmount ? ' (Min Fee)' : '');
            }
            if (expectedInput && (rate > 0 || currentCategory() !== 'custom')) {
                expectedInput.value = amount % 1 === 0 ? String(amount) : amount.toFixed(2);
                updateDuePreview();
            }
        };

        const syncLandRateFromSelect = () => {
            const selected = rateSelectEl.options[rateSelectEl.selectedIndex];
            if (selected && selected.dataset.rate) {
                customRateEl.value = selected.dataset.rate;
            }
            recalcLand();
        };

        [bighaEl, kathaEl, dhurEl, customRateEl].forEach((el) => {
            el.addEventListener('input', recalcLand);
        });
        rateSelectEl.addEventListener('change', syncLandRateFromSelect);

        if (qtyEl && unitRateEl) {
            qtyEl.addEventListener('input', recalcNonLand);
            unitRateEl.addEventListener('input', recalcNonLand);
        }

        if (nonLandRateSel) {
            nonLandRateSel.addEventListener('change', () => {
                const opt = nonLandRateSel.options[nonLandRateSel.selectedIndex];
                if (!opt || !opt.value) {
                    return;
                }
                if (itemNameEl && opt.dataset.name) {
                    itemNameEl.value = opt.dataset.name;
                }
                if (unitEl && opt.dataset.unit) {
                    unitEl.value = opt.dataset.unit;
                }
                if (unitRateEl && opt.dataset.rate) {
                    unitRateEl.value = opt.dataset.rate;
                }
                recalcNonLand();
            });
        }

        let lastAutoPresetName = '';

        // Preset chip clicks (Trolley / Saman / Product / Hourly / Custom)
        document.querySelectorAll('.agro-preset-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                document.querySelectorAll('.agro-preset-chip').forEach((c) => c.classList.remove('active'));
                chip.classList.add('active');
                const pName = chip.dataset.presetName || '';
                lastAutoPresetName = pName;
                if (itemNameEl) {
                    itemNameEl.value = pName;
                }
                if (unitEl && chip.dataset.presetUnit) {
                    unitEl.value = chip.dataset.presetUnit;
                }
                if (unitRateEl && chip.dataset.presetRate !== undefined) {
                    unitRateEl.value = chip.dataset.presetRate;
                }
                if (qtyEl && (!qtyEl.value || Number(qtyEl.value) <= 0)) {
                    qtyEl.value = '1';
                }
                if (nonLandRateSel) {
                    nonLandRateSel.value = '';
                }
                recalcNonLand();
            });
        });

        const applyCategoryUI = (cat, preserveValues) => {
            if (catInput) {
                catInput.value = cat;
            }
            catPills.forEach((pill) => {
                pill.classList.toggle('active', pill.dataset.workCat === cat);
            });

            const isLand = cat === 'land';
            if (landSection) {
                landSection.classList.toggle('d-none', !isLand);
            }
            if (nonLandSection) {
                nonLandSection.classList.toggle('d-none', isLand);
            }

            presetBoxes.forEach((box) => {
                box.classList.toggle('d-none', box.dataset.presetCat !== cat);
            });

            if (nonLandRateSel) {
                Array.from(nonLandRateSel.options).forEach((opt) => {
                    if (!opt.value) {
                        opt.hidden = false;
                        return;
                    }
                    opt.hidden = opt.dataset.category !== cat;
                });
            }

            if (!preserveValues && !isLand) {
                const defaultUnits = { trolley: 'Trip', product: 'Trolley', hourly: 'Hour', custom: 'Fixed' };
                if (unitEl) {
                    unitEl.value = defaultUnits[cat] || 'Unit';
                }
                if (qtyEl && (!qtyEl.value || Number(qtyEl.value) <= 0)) {
                    qtyEl.value = '1';
                }
                const firstVisibleChip = document.querySelector(`[data-preset-cat="${cat}"] .agro-preset-chip`);
                const isAutoOrEmpty = !itemNameEl || itemNameEl.value.trim() === '' || itemNameEl.value.trim() === lastAutoPresetName;
                if (firstVisibleChip && isAutoOrEmpty) {
                    firstVisibleChip.click();
                } else {
                    recalcNonLand();
                }
            } else if (!preserveValues && isLand) {
                recalcLand();
            }
        };

        const dailyForm = document.getElementById('dailyWorkForm');
        if (dailyForm) {
            dailyForm.addEventListener('submit', (e) => {
                const custSel = document.getElementById('workCustomerSelect');
                const newCustInp = dailyForm.querySelector('input[name="new_customer_name"]');
                if (custSel && custSel.value === '0' && (!newCustInp || newCustInp.value.trim() === '')) {
                    e.preventDefault();
                    AgroSwal.alert('warning', 'Customer चुनें', 'कृपया सूची से Customer चुनें या नया Customer Name दर्ज करें।');
                    return;
                }
                if (currentCategory() !== 'land' && itemNameEl && itemNameEl.value.trim() === '') {
                    e.preventDefault();
                    AgroSwal.alert('warning', 'Work Type / Item लिखें', 'कृपया काम, ट्रॉली सामान या प्रोडक्ट का नाम चुनें या लिखें।');
                    return;
                }
                if (expectedInput && (parseFloat(expectedInput.value) || 0) <= 0) {
                    e.preventDefault();
                    AgroSwal.alert('warning', 'Expected Amount', 'कृपया सही Expected Amount (> 0) दर्ज करें।');
                }
            });
        }

        catPills.forEach((pill) => {
            pill.addEventListener('click', () => {
                applyCategoryUI(pill.dataset.workCat || 'land', false);
            });
        });

        if (catInput) {
            applyCategoryUI(currentCategory(), true);
        }
        if (expectedInput && paidInput) {
            updateDuePreview();
        } else {
            recalcLand();
        }
    }

    function initInlineCustomerToggle() {
        const select = document.getElementById('workCustomerSelect');
        const box = document.getElementById('inlineNewCustomerBox');
        if (!select || !box) {
            return;
        }
        const toggle = () => {
            box.classList.toggle('d-none', select.value !== '0');
        };
        select.addEventListener('change', toggle);
        toggle();
    }

    function initDashboardChart() {
        const canvas = document.getElementById('incomeExpenseChart');
        if (!canvas || typeof Chart === 'undefined') {
            return;
        }

        let labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Today'];
        let incomeData = [3200, 4100, 2850, 5400, 4800, 6200, 4650];
        let expenseData = [1100, 1450, 900, 1800, 1250, 1900, 1150];

        try {
            if (canvas.dataset.labels) {
                labels = JSON.parse(canvas.dataset.labels);
            }
            if (canvas.dataset.income) {
                incomeData = JSON.parse(canvas.dataset.income);
            }
            if (canvas.dataset.expense) {
                expenseData = JSON.parse(canvas.dataset.expense);
            }
        } catch (err) {
            // Keep default preview series if JSON attributes fail to parse.
        }

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Work Income (₹)',
                        data: incomeData,
                        backgroundColor: 'rgba(21, 128, 61, 0.85)',
                        borderRadius: 6
                    },
                    {
                        label: 'Expenses (₹)',
                        data: expenseData,
                        backgroundColor: 'rgba(217, 119, 6, 0.78)',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: '#edf2ed'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initFlashAlerts();
        initSwalConfirmForms();
        initDirectSettleButtons();
        initPaymentLinkButtons();
        initLandRateCalculator();
        initInlineCustomerToggle();
        initDashboardChart();
    });
})();
