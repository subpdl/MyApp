class PaymentSummary {
    constructor(options) {
        this.config = {
            currencySymbol: options.currencySymbol,
            defaultTaxRate: options.defaultTaxRate,
            maxDiscountPercentage: options.maxDiscountPercentage,
        };

        this.elements = {
            discountInput: document.getElementById('discount_amount'),
            discountTypeSelect: document.getElementById('discount_type'),
            subtotalSpan: document.getElementById('cart-subtotal'),
            discountTotalSpan: document.getElementById('cart-discount-total'),
            taxTotalSpan: document.getElementById('cart-tax-total'),
            totalSpan: document.getElementById('cart-total'),
            discountDisplayRow: document.getElementById('discount-display-row'),
            taxDisplayRow: document.getElementById('tax-display-row'),
        };

        this.onUpdate = options.onUpdate;
        this.cart = [];

        this.init();
    }

    init() {
        this.elements.discountInput.addEventListener('input', () => this.update(this.cart));
        this.elements.discountTypeSelect.addEventListener('change', () => this.update(this.cart));
    }

    update(cart) {
        this.cart = cart;
        const summary = this.calculate(cart);
        this.render(summary);
        if (this.onUpdate) {
            this.onUpdate(summary);
        }
    }

    calculate(cart) {
        const subtotal = cart.reduce((acc, item) => acc + (item.price * item.quantity), 0);

        const discountValue = parseFloat(this.elements.discountInput.value) || 0;
        const discountType = this.elements.discountTypeSelect.value;
        let discountAmount = 0;

        if (discountType === 'percentage') {
            discountAmount = (subtotal * discountValue) / 100;
        } else { // 'amount'
            discountAmount = discountValue;
        }

        // Validate and adjust discount
        const maxDiscountAmount = (subtotal * this.config.maxDiscountPercentage) / 100;
        if (discountAmount > maxDiscountAmount && maxDiscountAmount > 0) {
            showToast(`Discount adjusted to max ${this.config.maxDiscountPercentage}%.`, true);
            discountAmount = maxDiscountAmount;
            // Update the input field to reflect the change
            this.elements.discountInput.value = discountType === 'percentage' 
                ? this.config.maxDiscountPercentage 
                : maxDiscountAmount.toFixed(2);
        }

        const subtotalAfterDiscount = subtotal - discountAmount;
        const taxAmount = subtotalAfterDiscount * (this.config.defaultTaxRate / 100);
        const grandTotal = subtotalAfterDiscount + taxAmount;

        return {
            subtotal,
            discountAmount,
            taxAmount,
            grandTotal
        };
    }

    render(summary) {
        const { subtotal, discountAmount, taxAmount, grandTotal } = summary;

        // Show/hide optional rows
        this.elements.discountDisplayRow.style.display = discountAmount > 0 ? 'flex' : 'none';
        this.elements.taxDisplayRow.style.display = taxAmount > 0 ? 'flex' : 'none';

        // Update UI text content
        this.elements.subtotalSpan.textContent = toNepaliDigits(
            `${this.config.currencySymbol} ${subtotal.toFixed(2)}`
        );
        this.elements.discountTotalSpan.textContent = toNepaliDigits(
            `- ${this.config.currencySymbol} ${discountAmount.toFixed(2)}`
        );
        this.elements.taxTotalSpan.textContent = toNepaliDigits(
            `+ ${this.config.currencySymbol} ${taxAmount.toFixed(2)}`
        );
        this.elements.totalSpan.textContent = toNepaliDigits(
            `${this.config.currencySymbol} ${grandTotal.toFixed(2)}`
        );
    }
}