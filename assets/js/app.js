/**
 * AgroLedger - Phase 1 Interactive Calculator & Dashboard Charts
 */
(function () {
    'use strict';

    function initLandRateCalculator() {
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

        if (!bighaEl || !kathaEl || !dhurEl || !rateSelectEl || !customRateEl) {
            return;
        }

        const updateDuePreview = () => {
            if (!expectedInput || !paidInput || !duePreview) {
                return;
            }
            const exp = Math.max(0, parseFloat(expectedInput.value) || 0);
            const paid = Math.max(0, parseFloat(paidInput.value) || 0);
            const due = Math.max(0, exp - paid);
            duePreview.value = '₹' + due.toLocaleString('en-IN', {
                minimumFractionDigits: due % 1 === 0 ? 0 : 2,
                maximumFractionDigits: 2
            });
        };

        const syncRateFromSelect = () => {
            const selected = rateSelectEl.options[rateSelectEl.selectedIndex];
            if (selected && selected.dataset.rate) {
                customRateEl.value = selected.dataset.rate;
            }
            recalculate();
        };

        const recalculate = () => {
            const bigha = Math.max(0, parseFloat(bighaEl.value) || 0);
            const katha = Math.max(0, parseFloat(kathaEl.value) || 0);
            const dhur = Math.max(0, parseFloat(dhurEl.value) || 0);
            const rate = Math.max(0, parseFloat(customRateEl.value) || 0);

            // Saharsa Standard: 1 Bigha = 20 Katha, 1 Katha = 20 Dhur, 1 Katha = 5 Decimal
            const totalKatha = (bigha * 20) + katha + (dhur / 20);
            const totalDecimal = totalKatha * 5;
            const amount = Math.round(totalKatha * rate * 100) / 100;

            outKatha.textContent = totalKatha.toFixed(2).replace(/\.00$/, '') + ' कट्ठा';
            outDecimal.textContent = totalDecimal.toFixed(2).replace(/\.00$/, '') + ' Decimal';
            outAmount.textContent = '₹' + amount.toLocaleString('en-IN', {
                minimumFractionDigits: amount % 1 === 0 ? 0 : 2,
                maximumFractionDigits: 2
            });

            if (expectedInput) {
                expectedInput.value = amount % 1 === 0 ? String(amount) : amount.toFixed(2);
                updateDuePreview();
            }
        };

        [bighaEl, kathaEl, dhurEl, customRateEl].forEach((el) => {
            el.addEventListener('input', recalculate);
        });
        rateSelectEl.addEventListener('change', syncRateFromSelect);

        if (expectedInput && paidInput) {
            expectedInput.addEventListener('input', updateDuePreview);
            paidInput.addEventListener('input', updateDuePreview);
            updateDuePreview();
        } else {
            recalculate();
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
        initLandRateCalculator();
        initInlineCustomerToggle();
        initDashboardChart();
    });
})();
