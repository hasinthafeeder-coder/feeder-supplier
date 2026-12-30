<style>
    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) {
        --orders-surface: var(--feeder-table-surface, #1b232d);
        --orders-raised: #26323e;
        --orders-border: #526170;
        --orders-text: #e2e8f0;
        --orders-muted: #b7c3d0;
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.card.bg-white, .modal-content, .bg-white:not(#packagingCompleteBarcodeSvgHost)) {
        background-color: var(--orders-surface) !important;
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.bg-light, .dispatch-note-callout, .dispatch-summary-preview-strip, .order-ui-scan-zone) {
        background-color: var(--orders-raised) !important;
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.border:not(.border-primary), .border-top, .border-bottom, .border-white, .advanced-filters, .dispatch-summary-modal-table-wrap, .order-ui-scan-zone) {
        border-color: var(--orders-border) !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .border.border-primary {
        border-color: var(--feeder-primary) !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.text-body, .text-muted, .text-body-secondary, .order-sub, .results-meta, .advanced-filters .label, .summary-label, .summary-supporting, .preview-label) {
        color: var(--orders-muted) !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.order-number, .summary-count, .preview-value) {
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.text-primary, .print-action-link, .bulk-count) {
        color: #ff9a82 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .print-action-link:is(:hover, :focus-visible) {
        color: #ffc0b1 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .print-action-link:is(.is-disabled, [aria-disabled="true"]) {
        color: #94a3b8 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui :is(.workspace-tab:not(.is-active), .dispatch-summary-card, .dispatch-return-damaged-check) {
        background: var(--orders-surface);
        border-color: var(--orders-border);
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .workspace-tab:not(.is-active):hover {
        background: var(--orders-raised);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .workspace-tab:not(.is-active) .tab-count {
        background: var(--orders-raised);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .dispatch-summary-card:not(.is-static):is(:hover, :focus-visible, .is-active) {
        border-color: var(--feeder-primary);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .dispatch-summary-card.is-static:hover {
        border-color: var(--orders-border);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .dispatch-return-damaged-check.is-checked {
        background: #4a302b;
        border-color: var(--feeder-primary);
        color: #ffc0b1;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .order-ui-scan-zone:focus-within {
        border-color: var(--feeder-primary) !important;
        background-color: #3a2a27 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.form-control, .form-select) {
        background-color: var(--orders-surface) !important;
        color: var(--orders-text) !important;
        border-color: var(--orders-border) !important;
        color-scheme: dark;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .form-select {
        --bs-form-select-bg-img: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23dee2e6' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.form-control, .form-select):focus {
        border-color: var(--feeder-primary) !important;
        box-shadow: 0 0 0 0.2rem rgba(var(--feeder-primary-rgb), 0.28);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.form-control, .form-select).is-invalid {
        border-color: #ffa9a2 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.form-control, .form-select):is(:disabled, [readonly]) {
        background-color: #313b46 !important;
        color: #cbd5e1 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .form-control::placeholder {
        color: #b0becb;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .form-check-input:not(:checked) {
        background-color: var(--orders-surface);
        border-color: #9aaabb;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .form-check-input:focus-visible {
        box-shadow: 0 0 0 0.2rem rgba(var(--feeder-primary-rgb), 0.35);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .btn-light {
        --bs-btn-color: #e2e8f0;
        --bs-btn-bg: #354451;
        --bs-btn-border-color: #718096;
        --bs-btn-hover-color: #fff;
        --bs-btn-hover-bg: #475b6d;
        --bs-btn-hover-border-color: #95a4b3;
        --bs-btn-active-color: #fff;
        --bs-btn-active-bg: #26323e;
        --bs-btn-active-border-color: #95a4b3;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .btn-outline-primary {
        --bs-btn-color: #ff9a82;
        --bs-btn-disabled-color: #ff9a82;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .btn-close {
        filter: invert(1) grayscale(100%) brightness(200%);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .alert-light {
        background-color: var(--orders-raised);
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .alert-success {
        background-color: #193c30;
        color: #b8f5d0;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .alert-info {
        background-color: #183c48;
        color: #b5eef6;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .alert-warning {
        background-color: #493624;
        color: #ffe0b0;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) .alert-danger {
        background-color: #4a2b2e;
        color: #ffc4bf;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) :is(.supplier-orders-ui, .supplier-orders-modal) :is(.text-danger:not(.badge), .invalid-feedback) {
        color: #ffa9a2 !important;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .custom-pagination .page-link {
        background-color: var(--orders-surface);
        border-color: var(--orders-border);
        color: var(--orders-text);
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .custom-pagination .page-item:not(.disabled):not(.active) .page-link:hover {
        background-color: var(--orders-raised);
        color: #fff;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .custom-pagination .page-item.active .page-link {
        background-color: var(--feeder-primary);
        border-color: var(--feeder-primary);
        color: #fff;
    }

    :is([data-theme="dark"], [data-bs-theme="dark"]) .supplier-orders-ui .custom-pagination .page-item.disabled .page-link {
        background-color: #313b46;
        color: #a0adba;
    }
</style>
