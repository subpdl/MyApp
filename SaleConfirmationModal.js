class SaleConfirmationModal {
    constructor(options) {
        this.config = {
            currencySymbol: options.currencySymbol,
        };

        this.elements = {
            openBtn: document.getElementById('confirm-sale-btn'),
            modal: document.getElementById('confirmation-modal'),
            closeBtn: document.getElementById('close-modal-btn'),
            cancelBtn: document.getElementById('cancel-sale-btn'),
            summaryContainer: document.getElementById('modal-order-summary'),
            form: document.getElementById('sale-form'),
        };

        // We need access to the other modules to get the latest data
        this.shoppingCart = options.shoppingCart;
        this.paymentSummary = options.paymentSummary;

        this.init();
    }

    init() {
        this.elements.openBtn.addEventListener('click', () => this.open());
        this.elements.closeBtn.addEventListener('click', () => this.close());
        this.elements.cancelBtn.addEventListener('click', () => this.close());
        this.elements.modal.addEventListener('click', (e) => {
            if (e.target === this.elements.modal) {
                this.close();
            }
        });
    }

    open() {
        const cart = this.shoppingCart.cart;
        if (cart.length === 0) {
            showToast('Please add items to the cart first.', true);
            return;
        }

        // Recalculate to ensure we have the absolute latest summary
        const summary = this.paymentSummary.calculate(cart);
        this.renderSummary(cart, summary);

        this.elements.modal.classList.add('active');
    }

    close() {
        this.elements.modal.classList.remove('active');
    }

    renderSummary(cart, summary) {
        const { subtotal, discountAmount, taxAmount, grandTotal } = summary;
        const discountValue = parseFloat(this.paymentSummary.elements.discountInput.value) || 0;
        const discountType = this.paymentSummary.elements.discountTypeSelect.value;
        let discountLabel = '';
        if (discountType === 'percentage') {
            discountLabel = `(${toNepaliDigits(discountValue)}%)`;
        }

        let summaryHtml = `
            <table class="styled-table">
                <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                <tbody>`;

        cart.forEach(item => {
            const itemTotal = item.price * item.quantity;
            summaryHtml += `
                <tr>
                    <td>${item.name}</td>
                    <td style="text-align:center;" class="nepali-number">${item.quantity}</td>
                    <td style="text-align:right;" class="nepali-number">${this.config.currencySymbol} ${item.price.toFixed(2)}</td>
                    <td style="text-align:right;" class="nepali-number">${this.config.currencySymbol} ${itemTotal.toFixed(2)}</td>
                </tr>
            `;
        });

        summaryHtml += `</tbody></table>
            <div class="payment-summary-row" style="margin-top: 10px;">
                <span class="summary-label">Subtotal</span>
                <span class="summary-value nepali-number">${this.config.currencySymbol} ${subtotal.toFixed(2)}</span>
            </div>`;

        if (discountAmount > 0) {
            summaryHtml += `<div class="payment-summary-row">
                <span class="summary-label" style="color: var(--danger-color);">Discount ${discountLabel}</span>
                <span class="summary-value nepali-number" style="color: var(--danger-color);">- ${this.config.currencySymbol} ${discountAmount.toFixed(2)}</span>
            </div>`;
        }

        if (taxAmount > 0) {
            summaryHtml += `<div class="payment-summary-row">
                <span class="summary-label" style="color: var(--secondary-color);">Tax (${toNepaliDigits(this.paymentSummary.config.defaultTaxRate)}%)</span>
                <span class="summary-value nepali-number" style="color: var(--secondary-color);">+ ${this.config.currencySymbol} ${taxAmount.toFixed(2)}</span>
            </div>`;
        }

        summaryHtml += `<div class="sale-total nepali-number">Grand Total: ${this.config.currencySymbol} ${grandTotal.toFixed(2)}</div>`;

        this.elements.summaryContainer.innerHTML = summaryHtml;
        this.elements.summaryContainer.querySelectorAll('.nepali-number').forEach(el => {
            el.textContent = toNepaliDigits(el.textContent);
        });
    }
}