(function () {
    function syncPermissionSummary(panel) {
        var summary = panel.querySelector('[data-permission-summary]');
        if (!summary) {
            return;
        }

        var boxes = Array.prototype.slice.call(
            panel.querySelectorAll('[data-permission-group]:not(:disabled)')
        );
        var selected = boxes.filter(function (box) {
            return box.checked;
        }).map(function (box) {
            return box.getAttribute('data-permission-label') || box.value;
        });

        if (selected.length === 0) {
            summary.textContent = 'No permissions selected. The employee will have no operational access until permissions are granted.';
            return;
        }

        var preview = selected.slice(0, 6).join(', ');
        if (selected.length > 6) {
            preview += '…';
        }

        summary.textContent = selected.length + ' selected: ' + preview;
    }

    document.querySelectorAll('[data-permission-panel]').forEach(function (panel) {
        function allBoxes() {
            return panel.querySelectorAll('[data-permission-group]:not(:disabled)');
        }

        function syncGroupToggle(groupToggle) {
            var group = groupToggle.getAttribute('data-permission-group-toggle');
            var boxes = Array.prototype.slice.call(
                panel.querySelectorAll('[data-permission-group="' + group + '"]:not(:disabled)')
            );
            groupToggle.checked = boxes.length > 0 && boxes.every(function (box) {
                return box.checked;
            });
            groupToggle.indeterminate = boxes.some(function (box) {
                return box.checked;
            }) && !groupToggle.checked;
        }

        panel.querySelectorAll('[data-permission-group-toggle]').forEach(function (groupToggle) {
            var group = groupToggle.getAttribute('data-permission-group-toggle');

            groupToggle.addEventListener('change', function () {
                panel.querySelectorAll('[data-permission-group="' + group + '"]:not(:disabled)').forEach(function (box) {
                    box.checked = groupToggle.checked;
                });
                groupToggle.indeterminate = false;
                syncPermissionSummary(panel);
            });

            panel.querySelectorAll('[data-permission-group="' + group + '"]').forEach(function (box) {
                box.addEventListener('change', function () {
                    syncGroupToggle(groupToggle);
                    syncPermissionSummary(panel);
                });
            });

            syncGroupToggle(groupToggle);
        });

        var selectAll = panel.querySelector('[data-permission-select-all]');
        if (selectAll) {
            selectAll.addEventListener('click', function () {
                allBoxes().forEach(function (box) {
                    box.checked = true;
                });
                panel.querySelectorAll('[data-permission-group-toggle]:not(:disabled)').forEach(function (toggle) {
                    toggle.checked = true;
                    toggle.indeterminate = false;
                });
                syncPermissionSummary(panel);
            });
        }

        var clearAll = panel.querySelector('[data-permission-clear-all]');
        if (clearAll) {
            clearAll.addEventListener('click', function () {
                allBoxes().forEach(function (box) {
                    box.checked = false;
                });
                panel.querySelectorAll('[data-permission-group-toggle]:not(:disabled)').forEach(function (toggle) {
                    toggle.checked = false;
                    toggle.indeterminate = false;
                });
                syncPermissionSummary(panel);
            });
        }

        syncPermissionSummary(panel);
    });

    document.querySelectorAll('[data-password-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            var container = toggle.closest('.password-container');
            var input = container ? container.querySelector('[data-password-input], .password') : null;

            if (!input) {
                return;
            }

            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            toggle.classList.toggle('ri-eye-off-line', !isHidden);
            toggle.classList.toggle('ri-eye-line', isHidden);
            toggle.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    });
})();
