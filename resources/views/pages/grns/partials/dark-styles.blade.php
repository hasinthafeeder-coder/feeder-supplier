<style>
    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui {
        --inventory-surface: var(--feeder-table-surface, #1b232d);
        --inventory-raised: #26323e;
        --inventory-border: #526170;
        --inventory-text: #e2e8f0;
        --inventory-muted: #b7c3d0;
        color: var(--inventory-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .card.bg-white {
        background-color: var(--inventory-surface) !important;
        color: var(--inventory-text);
        border-color: var(--inventory-border) !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.text-body, .text-muted, .form-text) {
        color: var(--inventory-muted) !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .text-primary {
        color: #ff9a82 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.grn-item-card, hr) {
        border-color: var(--inventory-border);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .grn-item-header {
        background: var(--inventory-raised);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.form-control, .form-select) {
        background-color: var(--inventory-surface) !important;
        color: var(--inventory-text) !important;
        border-color: var(--inventory-border) !important;
        color-scheme: dark;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .form-select {
        --bs-form-select-bg-img: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23dee2e6' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.form-control, .form-select):focus {
        border-color: var(--feeder-primary) !important;
        box-shadow: 0 0 0 0.2rem rgba(var(--feeder-primary-rgb), 0.28);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.form-control, .form-select).is-invalid {
        border-color: #ffa9a2 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.form-control, .form-select):is(:disabled, [readonly]) {
        background-color: #313b46 !important;
        color: #cbd5e1 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .form-control::placeholder {
        color: #b0becb;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .form-control::file-selector-button {
        background-color: var(--inventory-raised);
        color: var(--inventory-text);
        border-color: var(--inventory-border);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .badge.bg-success-subtle {
        background-color: #193c30 !important;
        color: #6ee7a4 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .badge.bg-danger-subtle {
        background-color: #4a2b2e !important;
        color: #ffa9a2 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .alert-success {
        background-color: #193c30;
        color: #b8f5d0;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .alert-danger {
        background-color: #4a2b2e;
        color: #ffc4bf;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .alert-info {
        background-color: #183c48;
        color: #b5eef6;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui :is(.text-danger:not(.badge), .invalid-feedback) {
        color: #ffa9a2 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .btn-outline-primary {
        --bs-btn-color: #ff9a82;
        --bs-btn-disabled-color: #ff9a82;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .custom-pagination .page-item.active .page-link {
        background-color: var(--feeder-primary);
        border-color: var(--feeder-primary);
        color: #fff;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-inventory-ui .custom-pagination .page-item.disabled .page-link {
        background-color: #313b46;
        color: #a0adba;
    }
</style>
