document.addEventListener('DOMContentLoaded', () => {
    setupReceiptModal();
    setupStudentIdGenerator();
    setupPhotoPreview();
    setupFormReset();
    setupInstallmentFilters();
    setupTableExport();
});

function generateStudentCode() {
    const year = new Date().getFullYear();
    const randomDigits = Math.floor(1000 + Math.random() * 9000);
    return `STU-${year}-${randomDigits}`;
}

function setupStudentIdGenerator() {
    const studentIdInput = document.querySelector('[data-student-id-input]');

    if (!studentIdInput) {
        return;
    }

    if (studentIdInput.dataset.regenerateOnLoad === 'true' || !studentIdInput.value.trim()) {
        studentIdInput.value = generateStudentCode();
    }
}

function setupPhotoPreview() {
    const fileInput = document.querySelector('[data-photo-input]');
    const previewContainer = document.querySelector('[data-photo-preview]');

    if (!fileInput || !previewContainer) {
        return;
    }

    const image = previewContainer.querySelector('img');
    const placeholder = previewContainer.querySelector('[data-photo-placeholder]');

    fileInput.addEventListener('change', () => {
        const file = fileInput.files && fileInput.files[0];

        if (!file) {
            resetPhotoPreview(image, placeholder);
            return;
        }

        const reader = new FileReader();
        reader.onload = event => {
            if (!image) {
                return;
            }

            image.src = String(event.target && event.target.result ? event.target.result : '');
            image.hidden = false;

            if (placeholder) {
                placeholder.hidden = true;
            }
        };
        reader.readAsDataURL(file);
    });
}

function resetPhotoPreview(image, placeholder) {
    if (image) {
        image.src = '';
        image.hidden = true;
    }

    if (placeholder) {
        placeholder.hidden = false;
    }
}

function setupFormReset() {
    const form = document.getElementById('enrollment-form');
    const resetButton = document.querySelector('[data-form-reset]');

    if (!form || !resetButton) {
        return;
    }

    const studentIdInput = form.querySelector('[data-student-id-input]');
    const previewContainer = form.querySelector('[data-photo-preview]');
    const image = previewContainer ? previewContainer.querySelector('img') : null;
    const placeholder = previewContainer ? previewContainer.querySelector('[data-photo-placeholder]') : null;

    resetButton.addEventListener('click', () => {
        window.setTimeout(() => {
            if (studentIdInput) {
                studentIdInput.value = generateStudentCode();
            }

            resetPhotoPreview(image, placeholder);
        }, 0);
    });
}

function setupReceiptModal() {
    const modal = document.getElementById('receipt-modal');
    const triggers = document.querySelectorAll('.receipt-trigger');

    if (!modal || !triggers.length) {
        return;
    }

    const closeButton = modal.querySelector('[data-close-receipt]');
    const fieldMap = {
        receiptNumber: modal.querySelector('#receipt-number'),
        receiptDate: modal.querySelector('#receipt-date'),
        receiptStudentName: modal.querySelector('#receipt-student-name'),
        receiptStudentId: modal.querySelector('#receipt-student-id'),
        receiptGradeLevel: modal.querySelector('#receipt-grade-level'),
        receiptDescription: modal.querySelector('#receipt-description'),
        receiptAmount: modal.querySelector('#receipt-amount'),
        receiptMethod: modal.querySelector('#receipt-payment-method-text'),
        receiptTransactionId: modal.querySelector('#receipt-transaction-id')
    };

    const openModal = trigger => {
        Object.entries(fieldMap).forEach(([key, element]) => {
            if (!element) {
                return;
            }

            const dataKey = key.replace(/^receipt/, '').replace(/^[A-Z]/, match => match.toLowerCase());
            const datasetKey = `receipt${dataKey.charAt(0).toUpperCase()}${dataKey.slice(1)}`;
            element.textContent = trigger.dataset[datasetKey] || '—';
        });

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    const closeModal = () => {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    triggers.forEach(trigger => {
        trigger.addEventListener('click', event => {
            event.preventDefault();
            openModal(trigger);
        });
    });

    if (closeButton) {
        closeButton.addEventListener('click', closeModal);
    }

    modal.addEventListener('click', event => {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) {
            closeModal();
        }
    });
}

function setupInstallmentFilters() {
    const filterButtons = document.querySelectorAll('[data-payment-filter]');
    const tableRows = document.querySelectorAll('#installment-table tbody tr');

    if (!filterButtons.length || !tableRows.length) {
        return;
    }

    filterButtons.forEach(button => {
        button.addEventListener('click', () => {
            const filter = button.getAttribute('data-payment-filter');

            filterButtons.forEach(item => item.classList.remove('is-active'));
            button.classList.add('is-active');

            tableRows.forEach(row => {
                const rowStatus = row.getAttribute('data-status');
                row.hidden = filter !== 'all' && rowStatus !== filter;
            });
        });
    });
}

function setupTableExport() {
    const exportButton = document.querySelector('[data-export-table]');
    const table = document.getElementById('installment-table');

    if (!exportButton || !table) {
        return;
    }

    exportButton.addEventListener('click', () => {
        const headerCells = Array.from(table.querySelectorAll('thead th')).map(cell => cell.textContent.trim());
        const visibleRows = Array.from(table.querySelectorAll('tbody tr')).filter(row => !row.hidden);

        const rowValues = visibleRows.map(row =>
            Array.from(row.querySelectorAll('td')).map(cell => cell.textContent.replace(/\s+/g, ' ').trim())
        );

        const csvContent = [headerCells, ...rowValues]
            .map(cells => cells.map(value => `"${value.replace(/"/g, '""')}"`).join(','))
            .join('\n');

        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `installment-schedule-${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);
    });
}
