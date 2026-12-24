/*
 * Permission editor form widget
 *
 * Clicking a permission row toggles its checkbox, the group "Allow" link toggles every
 * checkbox in that group, and unchecked rows are muted.
 *
 * Data attributes:
 * - data-toggle="permission" - on a row cell, toggles the row's checkbox
 * - data-toggle="permission-group" data-permission-group="group" - toggles the group's checkboxes
 */
;(function () {
    "use strict";

    if (window.ti && ti.permissionEditorLoaded) return

    class PermissionEditor {
        constructor() {
            this.init()
        }

        init() {
            ti.on(document, 'click', '[data-toggle="permission"]', (event, el) => this.onPermissionClick(event, el))
            ti.on(document, 'click', '[data-toggle="permission-group"]', (event, el) => this.onPermissionGroupClick(event, el))
            ti.on(document, 'change', 'input[data-permission-group]', (event, el) => this.onPermissionChanged(event, el))
        }

        // EVENT HANDLERS
        // ============================

        onPermissionClick(event, el) {
            const row = el.closest('tr'),
                checkboxes = row ? Array.from(row.querySelectorAll('input[type="checkbox"]')) : []

            this.toggleCheckboxes(checkboxes)
        }

        onPermissionGroupClick(event, el) {
            const permissionGroup = ti.utils.data(el, 'permission-group'),
                table = el.closest('table'),
                checkboxes = table ? Array.from(table.querySelectorAll('input[data-permission-group*="'+permissionGroup+'"]')) : []

            this.toggleCheckboxes(checkboxes)
        }

        onPermissionChanged(event, checkbox) {
            const row = checkbox.closest('tr')

            if (row) row.classList.toggle('text-muted', !checkbox.checked)
        }

        // Sets every checkbox to the opposite of the first one's state, then notifies listeners
        toggleCheckboxes(checkboxes) {
            if (!checkboxes.length) return

            const checked = !checkboxes[0].checked
            checkboxes.forEach((checkbox) => {
                checkbox.checked = checked
                checkbox.dispatchEvent(new Event('change', {bubbles: true}))
            })
        }
    }

    // INITIALIZATION
    // ============================

    // Delegated document listeners only need binding once, not on every ti:render
    ti.permissionEditorLoaded = true
    ti.ready(() => new PermissionEditor())
})();
