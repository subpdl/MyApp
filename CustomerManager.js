class CustomerManager {
    constructor(options) {
        this.config = {
            defaultCustomerId: options.defaultCustomerId,
        };

        this.elements = {
            select: document.getElementById('customer_id'),
            selectWrapper: document.querySelector('.customer-select-wrapper'),
            addNewBtn: document.getElementById('add-new-customer-btn'),
            modal: document.getElementById('add-customer-modal'),
            form: document.getElementById('add-customer-form'),
            errorContainer: document.getElementById('add-customer-error'),
            closeBtns: document.querySelectorAll('.close-modal-btn[data-modal-id="add-customer-modal"]'),
        };

        // Using jQuery for Select2 as it's already in the project
        this.jqSelect = $('.customer-select');

        this.init();
    }

    init() {
        // Initialize Select2
        this.jqSelect.select2({
            placeholder: "Select a customer",
            dropdownParent: $(this.elements.selectWrapper)
        }).val(this.config.defaultCustomerId).trigger('change');

        // Event Listeners
        this.elements.addNewBtn.addEventListener('click', () => this.openModal());
        this.elements.form.addEventListener('submit', (e) => this.handleFormSubmit(e));
        this.elements.closeBtns.forEach(btn => btn.addEventListener('click', () => this.closeModal()));
        
        // Close modal if clicking on the overlay
        this.elements.modal.addEventListener('click', (e) => {
            if (e.target === this.elements.modal) {
                this.closeModal();
            }
        });
    }

    openModal() {
        this.elements.modal.classList.add('active');
    }

    closeModal() {
        this.elements.modal.classList.remove('active');
        this.elements.form.reset();
        this.elements.errorContainer.style.display = 'none';
    }

    handleFormSubmit(event) {
        event.preventDefault();
        const formData = new FormData(this.elements.form);

        if (!formData.get('name').trim()) {
            this.showError('Customer name is required.');
            return;
        }

        fetch('ajax_add_customer.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const newOption = new Option(data.customer.name, data.customer.id, true, true);
                this.jqSelect.append(newOption).trigger('change');
                this.closeModal();
                showToast('Customer added successfully!');
            } else {
                this.showError(data.message || 'An unknown error occurred.');
            }
        })
        .catch(() => this.showError('A network error occurred. Please try again.'));
    }

    showError(message) {
        this.elements.errorContainer.textContent = message;
        this.elements.errorContainer.style.display = 'block';
    }
}